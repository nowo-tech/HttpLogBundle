<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\DependencyInjection;

use Nowo\HttpLogBundle\Context\HttpLogContext;
use Nowo\HttpLogBundle\Context\HttpLogRowKeysContextInterface;
use Nowo\HttpLogBundle\DependencyInjection\Configuration;
use Nowo\HttpLogBundle\DependencyInjection\NowoHttpLogExtension;
use Nowo\HttpLogBundle\Doctrine\RowKeysColumnsListener;
use Nowo\HttpLogBundle\HttpClient\OutboundCapturePolicy;
use Nowo\HttpLogBundle\Privacy\HttpLogActorEraserInterface;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraser;
use Nowo\HttpLogBundle\Privacy\UserIdentifierSubjectResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\BaseNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\EnvPlaceholderParameterBag;

use function array_slice;

/**
 * 1.30 (HL-2): the row-key columns are mapped only on demand, and the actor (personal data) only with an
 * explicit opt-in per channel that needs the columns.
 */
final class RowKeysExtensionTest extends TestCase
{
    #[Test]
    public function defaultsMapNothingAndStoreNoActor(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['channels' => ['api' => ['path_prefixes' => ['/api']]]]]);
        self::assertSame(['columns' => false], $config['row_keys']);
        self::assertFalse($config['outbound']['actor']);
        self::assertFalse($config['channels']['api']['actor']);

        $container = $this->load(['outbound' => ['enabled' => true]]);
        self::assertFalse($this->registered($container));
        self::assertFalse($container->hasParameter(NowoHttpLogExtension::ACTOR_CHANNELS_PARAMETER));
        self::assertFalse($container->getDefinition(OutboundCapturePolicy::class)->getArgument(7));
        self::assertSame(HttpLogContext::class, (string) $container->getAlias(HttpLogRowKeysContextInterface::class));
        self::assertTrue($container->getAlias(HttpLogRowKeysContextInterface::class)->isPublic());
        self::assertSame(HttpLogPersonalDataEraser::class, (string) $container->getAlias(HttpLogActorEraserInterface::class));
        self::assertSame([], $container->getDefinition(UserIdentifierSubjectResolver::class)->getArguments());
    }

    #[Test]
    public function columnsWithAUsageChannelRegisterTheListenerAndTheActorOptIns(): void
    {
        $container = $this->load([
            'row_keys' => ['columns' => true],
            'outbound' => ['enabled' => true, 'actor' => true],
            'channels' => ['api' => ['path_prefixes' => ['/api'], 'actor' => true]],
        ]);

        self::assertSame([['event' => 'loadClassMetadata', 'priority' => 100]], $container->getDefinition(RowKeysColumnsListener::class)->getTag('doctrine.event_listener'));
        self::assertTrue($container->getDefinition(OutboundCapturePolicy::class)->getArgument(7));
        self::assertTrue($container->getDefinition(UserIdentifierSubjectResolver::class)->getArgument('$actorSubjects'));
        self::assertSame(['row_keys.columns', 'outbound.actor', 'channels.api.actor'], $container->getParameter(NowoHttpLogExtension::ACTOR_CHANNELS_PARAMETER));
    }

    /** ZND-L2: actor rows written earlier stay erasable and exportable once the actor options are off. */
    #[Test]
    public function mappedColumnsKeepActorSubjectsWithoutAnActorChannel(): void
    {
        $container = $this->load(['row_keys' => ['columns' => true], 'outbound' => ['enabled' => true]]);

        self::assertTrue($container->getDefinition(UserIdentifierSubjectResolver::class)->getArgument('$actorSubjects'));
        // ZND-v-L1: the eraser check runs whenever the resolver adds actor subjects
        self::assertSame(['row_keys.columns'], $container->getParameter(NowoHttpLogExtension::ACTOR_CHANNELS_PARAMETER));
    }

    #[Test]
    public function columnsWithoutAUsageChannelMapNothing(): void
    {
        self::assertFalse($this->registered($this->load(['row_keys' => ['columns' => true]])));
    }

    #[Test]
    public function anActorWithoutTheColumnsFailsClosed(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('nowo_http_log.outbound.actor, nowo_http_log.channels.api.actor needs nowo_http_log.row_keys.columns: true');

        $this->load(['outbound' => ['enabled' => true, 'actor' => true], 'channels' => ['api' => ['path_prefixes' => ['/api'], 'actor' => true]]]);
    }

    #[Test]
    public function columnsMustBeALiteralBoolean(): void
    {
        $bag       = new EnvPlaceholderParameterBag();
        $container = new ContainerBuilder($bag);
        $container->setParameter('kernel.environment', 'test');
        $placeholder = $bag->get('env(bool:HTTP_LOG_ROW_KEYS)');
        BaseNode::setPlaceholderUniquePrefix($bag->getEnvPlaceholderUniquePrefix());

        try {
            $this->expectException(InvalidConfigurationException::class);
            $this->expectExceptionMessage('nowo_http_log.row_keys.columns must be a literal boolean');
            (new NowoHttpLogExtension())->load([['security' => ['allow_unauthenticated' => true], 'row_keys' => ['columns' => $placeholder]]], $container);
        } finally {
            BaseNode::resetPlaceholders();
        }
    }

    /** 1.31: the Messenger row-keys stamp is opt-in, needs the columns, and carries the actor only with outbound.actor. */
    #[Test]
    public function messengerRowKeysAreOptInAndCarryTheActorOnlyWhenTheOutboundChannelStoresIt(): void
    {
        $default = $this->load(['row_keys' => ['columns' => true], 'outbound' => ['enabled' => true, 'actor' => true]]);
        self::assertSame([false, false], array_slice($default->getDefinition(NowoHttpLogExtension::CONTEXT_MIDDLEWARE)->getArguments(), 3));

        $keys = $this->load(['row_keys' => ['columns' => true], 'outbound' => ['enabled' => true], 'messenger' => ['propagate_row_keys' => true]]);
        self::assertSame([true, false], array_slice($keys->getDefinition(NowoHttpLogExtension::CONTEXT_MIDDLEWARE)->getArguments(), 3));

        // a named channel's actor option does not count: only outbound rows are written from a handler's scope
        $named = $this->load(['row_keys' => ['columns' => true], 'channels' => ['api' => ['path_prefixes' => ['/api'], 'actor' => true]], 'messenger' => ['propagate_row_keys' => true]]);
        self::assertSame([true, false], array_slice($named->getDefinition(NowoHttpLogExtension::CONTEXT_MIDDLEWARE)->getArguments(), 3));

        $actor = $this->load(['row_keys' => ['columns' => true], 'outbound' => ['enabled' => true, 'actor' => true], 'messenger' => ['propagate_row_keys' => true]]);
        self::assertSame([true, true], array_slice($actor->getDefinition(NowoHttpLogExtension::CONTEXT_MIDDLEWARE)->getArguments(), 3));

        // without the middleware nothing is registered, and the option is still checked
        self::assertFalse($this->load(['row_keys' => ['columns' => true], 'outbound' => ['enabled' => true], 'messenger' => ['middleware' => false, 'propagate_row_keys' => true]])->hasDefinition(NowoHttpLogExtension::CONTEXT_MIDDLEWARE));
    }

    #[Test]
    public function messengerRowKeysWithoutTheColumnsFailClosed(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('nowo_http_log.messenger.propagate_row_keys needs nowo_http_log.row_keys.columns: true');

        $this->load(['outbound' => ['enabled' => true], 'messenger' => ['propagate_row_keys' => true]]);
    }

    #[Test]
    public function messengerRowKeysMustBeALiteralBoolean(): void
    {
        $bag       = new EnvPlaceholderParameterBag();
        $container = new ContainerBuilder($bag);
        $container->setParameter('kernel.environment', 'test');
        $placeholder = $bag->get('env(bool:HTTP_LOG_MESSENGER_ROW_KEYS)');
        BaseNode::setPlaceholderUniquePrefix($bag->getEnvPlaceholderUniquePrefix());

        try {
            $this->expectException(InvalidConfigurationException::class);
            $this->expectExceptionMessage('nowo_http_log.messenger.propagate_row_keys must be a literal boolean');
            (new NowoHttpLogExtension())->load([['security' => ['allow_unauthenticated' => true], 'row_keys' => ['columns' => true], 'outbound' => ['enabled' => true], 'messenger' => ['propagate_row_keys' => $placeholder]]], $container);
        } finally {
            BaseNode::resetPlaceholders();
        }
    }

    /** Only the resource loader's excluded hint does not count. */
    private function registered(ContainerBuilder $container): bool
    {
        return $container->hasDefinition(RowKeysColumnsListener::class) && !$container->getDefinition(RowKeysColumnsListener::class)->hasTag('container.excluded');
    }

    /** @param array<string, mixed> $config */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        (new NowoHttpLogExtension())->load([['security' => ['allow_unauthenticated' => true]] + $config], $container);

        return $container;
    }
}
