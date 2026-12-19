<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Inbound;

use Nowo\HttpLogBundle\Context\HttpLogContext;
use Nowo\HttpLogBundle\Inbound\HttpLogRequestContext;
use Nowo\HttpLogBundle\Inbound\HttpLogRequestContextResolution;
use Nowo\HttpLogBundle\Inbound\HttpLogRequestContextResolverInterface;
use Nowo\HttpLogBundle\Inbound\InboundChannel;
use Nowo\HttpLogBundle\Inbound\InboundChannelMatcher;
use Nowo\HttpLogBundle\Inbound\InboundRequestRecorder;
use Nowo\HttpLogBundle\Inbound\InboundRequestSubscriber;
use Nowo\HttpLogBundle\Inbound\RouteTemplateMap;
use Nowo\HttpLogBundle\Tests\Support\CollectingLogger;
use Nowo\HttpLogBundle\Tests\Support\UsageTestRig;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\ConfigCacheFactory;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

use function array_column;
use function bin2hex;
use function json_encode;
use function random_bytes;
use function sys_get_temp_dir;

use const JSON_THROW_ON_ERROR;

/**
 * 1.30 (Beacon spec 223 HL-2): a named channel's row takes the feature and path template its resolver returns, and the
 * actor only with the channel's `actor: true`; the guard drops invalid or credential-like values; the request frame
 * carries the feature and actor to the outbound calls of the request.
 */
final class InboundRowKeysTest extends TestCase
{
    private UsageTestRig $rig;

    private CollectingLogger $logger;

    protected function setUp(): void
    {
        $this->rig    = new UsageTestRig();
        $this->logger = new CollectingLogger();
    }

    #[Test]
    public function theActorIsStoredOnlyByAChannelThatOptsIn(): void
    {
        $context  = new HttpLogRequestContext(null, null, 'org-a', null, 'tasks.sync', '/api/v1/tasks/{id}', '42');
        $recorder = $this->recorder($context, ['api' => ['path_prefixes' => ['/api'], 'actor' => true], 'hooks' => ['path_prefixes' => ['/hooks']]]);

        foreach (['/api/tasks/9', '/hooks/tasks/9'] as $path) {
            $request = $this->request($path);
            $channel = $recorder->match($request);
            self::assertInstanceOf(InboundChannel::class, $channel);
            $recorder->record($channel, $request, new Response('', 200), 1.0);
        }
        $this->rig->buffer->flush();
        $payloads = array_column($this->rig->messages, 'payload');

        self::assertSame(['tasks.sync', 'tasks.sync'], array_column($payloads, 'feature'));
        self::assertSame(['/api/v1/tasks/{id}', '/api/v1/tasks/{id}'], array_column($payloads, 'pathTemplate'));
        self::assertSame(['42'], array_column($payloads, 'actor'), 'hooks keeps actor: false');
        self::assertSame('/api/tasks/{id}', $payloads[0]['path'], 'the route template stays in path');
        self::assertFalse(InboundChannel::fromConfig('x', ['path_prefixes' => ['/x']])->actor);
    }

    #[Test]
    public function theGuardDropsInvalidAndCredentialLikeValues(): void
    {
        $request    = Request::create('/api/x?token=SEED15placeholder', 'GET', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer SEED14placeholder']);
        $resolution = new HttpLogRequestContextResolution([$this->resolver(new HttpLogRequestContext(null, null, 'org-a', null, "tasks\nsync", '/api/tasks/42', 'SEED14placeholder'))], ['Authorization'], ['token'], $this->logger);

        self::assertEquals(new HttpLogRequestContext(null, null, 'org-a'), $resolution->resolve($request, 'api'));
        self::assertSame(['invalid', 'invalid', 'credential'], array_column(array_column($this->logger->warnings(), 'context'), 'reason'));
        self::assertSame(['feature', 'path_template', 'actor'], array_column(array_column($this->logger->warnings(), 'context'), 'field'));
        self::assertStringNotContainsString('SEED14', json_encode($this->logger->records, JSON_THROW_ON_ERROR));

        // an actor equal to a redacted query value is dropped like a credential id
        $logger     = new CollectingLogger();
        $resolution = new HttpLogRequestContextResolution([$this->resolver(new HttpLogRequestContext(actor: 'SEED15placeholder'))], ['Authorization'], ['token'], $logger);
        self::assertNull($resolution->resolve($request, 'api')->actor);
        self::assertSame(['credential'], array_column(array_column($logger->warnings(), 'context'), 'reason'));
    }

    #[Test]
    public function theRequestFrameCarriesTheFeatureAndActorToOutboundCalls(): void
    {
        $context    = new HttpLogContext();
        $resolution = new HttpLogRequestContextResolution([$this->resolver(new HttpLogRequestContext(feature: 'tasks.sync', pathTemplate: '/api/v1/tasks', actor: '42'))]);
        $matcher    = InboundChannelMatcher::fromConfig(['api' => ['path_prefixes' => ['/api']]]);
        $map        = new RouteTemplateMap($this->createStub(RouterInterface::class), $matcher, new ConfigCacheFactory(false), sys_get_temp_dir());
        $subscriber = new InboundRequestSubscriber(new InboundRequestRecorder($matcher, $map, $resolution, $this->rig->buffer, $this->rig->clock), $resolution, $context, $this->logger);

        $subscriber->onControllerArguments(new ControllerArgumentsEvent($this->createStub(HttpKernelInterface::class), static fn (): Response => new Response(), [], Request::create('/api/sync'), HttpKernelInterface::MAIN_REQUEST));

        self::assertSame(1, $context->depth(), 'no tenant, but row keys: a frame');
        $keys = $context->current()->rowKeys;
        self::assertSame(['tasks.sync', null, '42'], [$keys?->feature, $keys?->pathTemplate, $keys?->actor], 'the request path template is not the outbound one');
    }

    /**
     * @param array<string, array<string, mixed>> $channels
     */
    private function recorder(HttpLogRequestContext $context, array $channels): InboundRequestRecorder
    {
        $matcher = InboundChannelMatcher::fromConfig($channels);
        $router  = $this->createStub(RouterInterface::class);
        $routes  = new RouteCollection();
        $routes->add('api_task', new Route('/api/tasks/{id}'));
        $routes->add('hook_task', new Route('/hooks/tasks/{id}'));
        $router->method('getRouteCollection')->willReturn($routes);
        $map = new RouteTemplateMap($router, $matcher, new ConfigCacheFactory(false), sys_get_temp_dir() . '/http-log-row-keys-' . bin2hex(random_bytes(6)));

        return new InboundRequestRecorder($matcher, $map, new HttpLogRequestContextResolution([$this->resolver($context)]), $this->rig->buffer, $this->rig->clock, $this->rig->logger);
    }

    private function request(string $path): Request
    {
        $request = Request::create($path);
        $request->attributes->set('_route', $path === '/api/tasks/9' ? 'api_task' : 'hook_task');

        return $request;
    }

    private function resolver(HttpLogRequestContext $context): HttpLogRequestContextResolverInterface
    {
        return new class($context) implements HttpLogRequestContextResolverInterface {
            public function __construct(private readonly HttpLogRequestContext $context)
            {
            }

            public function resolve(Request $request, ?TokenInterface $token, string $channel): HttpLogRequestContext
            {
                return $this->context;
            }
        };
    }
}
