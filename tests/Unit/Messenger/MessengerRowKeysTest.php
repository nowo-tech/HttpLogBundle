<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Messenger;

use Nowo\HttpLogBundle\Context\HttpLogContext;
use Nowo\HttpLogBundle\Context\HttpLogFrame;
use Nowo\HttpLogBundle\Context\HttpLogRowKeys;
use Nowo\HttpLogBundle\Messenger\HttpLogContextMiddleware;
use Nowo\HttpLogBundle\Messenger\HttpLogContextStamp;
use Nowo\HttpLogBundle\Messenger\HttpLogRowKeysStamp;
use Nowo\HttpLogBundle\Tests\Support\UsageTestRig;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

use function array_column;
use function serialize;
use function str_replace;
use function unserialize;

/**
 * 1.31 (`messenger.propagate_row_keys`): the feature, path template and (only with `outbound.actor`) actor in scope at
 * dispatch cross the transport in one {@see HttpLogRowKeysStamp} and are restored around the handler; nothing else is
 * serialized, and every value is re-validated on both sides.
 */
final class MessengerRowKeysTest extends TestCase
{
    private const URL = 'https://api.example.com/v2/items/42';

    #[Test]
    public function dispatchThenHandleWritesTheKeysOnTheHandlersOutboundRows(): void
    {
        $rig        = new UsageTestRig(rowKeys: true, actor: true);
        $middleware = new HttpLogContextMiddleware($rig->context, true, null, true, true);
        $client     = $rig->client(new MockHttpClient(static fn (): MockResponse => new MockResponse('ok')));

        $sent = $rig->context->run('org-1', fn (): Envelope => $rig->context->runWithRowKeys(
            new HttpLogRowKeys('tasks.sync', '/boards/{id}', 42),
            fn (): Envelope => $middleware->handle(new Envelope(new stdClass()), $this->stack()),
        ));

        $stamp = $sent->last(HttpLogRowKeysStamp::class);
        self::assertInstanceOf(HttpLogRowKeysStamp::class, $stamp);
        self::assertSame(['tasks.sync', '/boards/{id}', '42'], [$stamp->feature, $stamp->pathTemplate, $stamp->actor]);
        self::assertCount(1, $sent->all(HttpLogRowKeysStamp::class));

        // the worker: a new message after kernel.reset, decoded from the transport
        $rig->context->reset();
        $received = $this->transport($sent);
        $middleware->handle($received, $this->stack(static function () use ($client): void {
            $client->request('GET', self::URL)->getContent();
        }));
        $client->request('GET', self::URL)->getContent();
        $rig->persist();

        $rows = $rig->rows();
        self::assertSame(['tasks.sync', null], array_column($rows, 'feature'));
        self::assertSame(['/boards/{id}', null], array_column($rows, 'path_template'));
        self::assertSame(['42', null], array_column($rows, 'actor'));
        self::assertSame(['org-1', null], array_column($rows, 'tenant_key'));
        self::assertSame(0, $rig->context->depth());
    }

    #[Test]
    public function theActorStaysOutOfTheEnvelopeWithoutOutboundActor(): void
    {
        $context    = new HttpLogContext();
        $middleware = new HttpLogContextMiddleware($context, true, null, true, false);

        $sent  = $context->runWithRowKeys(new HttpLogRowKeys('tasks.sync', actor: 42), fn (): Envelope => $middleware->handle(new Envelope(new stdClass()), $this->stack()));
        $stamp = $sent->last(HttpLogRowKeysStamp::class);
        self::assertSame(['tasks.sync', null, null], [$stamp?->feature, $stamp?->pathTemplate, $stamp?->actor]);
        // the serialized envelope holds no actor value
        self::assertStringContainsString('actor";N;', serialize($sent));
        self::assertStringNotContainsString('s:2:"42"', serialize($sent));

        // an actor-only scope adds no stamp at all
        $none = $context->runWithRowKeys(new HttpLogRowKeys(actor: 42), fn (): Envelope => $middleware->handle(new Envelope(new stdClass()), $this->stack()));
        self::assertNull($none->last(HttpLogRowKeysStamp::class));
        self::assertInstanceOf(HttpLogContextStamp::class, $none->last(HttpLogContextStamp::class));

        // an actor that reached the envelope anyway (an older dispatcher, another configuration) is not restored
        $seen = null;
        $middleware->handle($this->received(new HttpLogRowKeysStamp('tasks.sync', null, '42')), $this->stack(static function () use ($context, &$seen): void {
            $seen = $context->current()->rowKeys;
        }));
        self::assertSame(['tasks.sync', null], [$seen?->feature, $seen?->actor]);
    }

    #[Test]
    public function withoutTheOptionNothingIsStampedAndAStampIsIgnored(): void
    {
        $context    = new HttpLogContext();
        $middleware = new HttpLogContextMiddleware($context, true, null, false, true);

        $sent = $context->runWithRowKeys(new HttpLogRowKeys('tasks.sync', actor: 42), fn (): Envelope => $middleware->handle(new Envelope(new stdClass()), $this->stack()));
        self::assertNull($sent->last(HttpLogRowKeysStamp::class));
        self::assertInstanceOf(HttpLogContextStamp::class, $sent->last(HttpLogContextStamp::class));

        $seen = false;
        $middleware->handle($this->received(new HttpLogRowKeysStamp('tasks.sync', null, '42')), $this->stack(static function () use ($context, &$seen): void {
            $seen = $context->current()->rowKeys;
        }));
        self::assertNull($seen);
    }

    #[Test]
    public function aRedispatchAddsNoKeysOfAnotherScope(): void
    {
        $context    = new HttpLogContext();
        $middleware = new HttpLogContextMiddleware($context, true, null, true, true);

        $first = $middleware->handle(new Envelope(new stdClass()), $this->stack());
        self::assertNull($first->last(HttpLogRowKeysStamp::class));

        $again = $context->runWithRowKeys(new HttpLogRowKeys('tasks.sync', actor: 42), fn (): Envelope => $middleware->handle($first, $this->stack()));
        self::assertNull($again->last(HttpLogRowKeysStamp::class));
    }

    #[Test]
    public function aStampWithoutKeysOrWithoutAContextStampStillGivesTheHandlerItsFrame(): void
    {
        $context    = new HttpLogContext();
        $middleware = new HttpLogContextMiddleware($context, true, null, true, true);
        $seen       = null;

        // no context stamp: the frame still carries the keys
        $envelope = (new Envelope(new stdClass(), [new HttpLogRowKeysStamp('tasks.sync')]))->with(new ReceivedStamp('async'));
        $middleware->handle($envelope, $this->stack(static function () use ($context, &$seen): void {
            $seen = $context->current();
        }));
        self::assertInstanceOf(HttpLogFrame::class, $seen);
        self::assertSame('tasks.sync', $seen->rowKeys?->feature);

        // no row-keys stamp: no keys
        $middleware->handle((new Envelope(new stdClass()))->with(new ReceivedStamp('async')), $this->stack(static function () use ($context, &$seen): void {
            $seen = $context->current();
        }));
        self::assertNull($seen->rowKeys);
    }

    /** The guard runs when the stamp is built and again when it is handled, so an edited transport payload is dropped. */
    #[Test]
    public function theStampIsGuardedOnBothSides(): void
    {
        $invalid = new HttpLogRowKeysStamp("tasks\r\nsync", '/boards/42', 'ana@example.com');
        self::assertSame([null, null, null], [$invalid->feature, $invalid->pathTemplate, $invalid->actor]);
        self::assertNull(HttpLogRowKeysStamp::fromRowKeys(null, true));
        self::assertNull(HttpLogRowKeysStamp::fromRowKeys(new HttpLogRowKeys(), true));
        self::assertNull(HttpLogRowKeysStamp::fromRowKeys(new HttpLogRowKeys(actor: 42), false));
        self::assertNull((new HttpLogRowKeysStamp(actor: '42'))->rowKeys(false));

        // unserialize sets the properties without the constructor: the handler re-validates them
        $edited = unserialize(str_replace(
            ['s:10:"tasks.sync"', 's:12:"/boards/{id}"', 's:2:"42"'],
            ['s:10:"/x?y=1&z=2"', 's:12:"/boards/4242"', 's:2:"a@"'],
            serialize(new HttpLogRowKeysStamp('tasks.sync', '/boards/{id}', '42')),
        ));
        self::assertInstanceOf(HttpLogRowKeysStamp::class, $edited);
        self::assertSame('/x?y=1&z=2', $edited->feature);
        self::assertNull($edited->rowKeys(true));
    }

    private function transport(Envelope $sent): Envelope
    {
        $serializer = new PhpSerializer();

        return $serializer->decode($serializer->encode($sent))->with(new ReceivedStamp('async'));
    }

    private function received(HttpLogRowKeysStamp $stamp): Envelope
    {
        return (new Envelope(new stdClass(), [new HttpLogContextStamp('0123456789abcdef0123456789abcdef', 'org-9'), $stamp]))->with(new ReceivedStamp('async'));
    }

    /** @param (callable(): void)|null $handler */
    private function stack(?callable $handler = null): StackInterface
    {
        $next = new class($handler) implements MiddlewareInterface {
            /** @param (callable(): void)|null $handler */
            public function __construct(private $handler)
            {
            }

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                if ($this->handler !== null) {
                    ($this->handler)();
                }

                return $envelope;
            }
        };

        return new StackMiddleware($next);
    }
}
