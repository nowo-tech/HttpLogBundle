<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\HttpClient;

use Nowo\HttpLogBundle\Context\HttpLogRowKeys;
use Nowo\HttpLogBundle\HttpClient\OutboundCapturePolicy;
use Nowo\HttpLogBundle\HttpClient\OutboundClientFactory;
use Nowo\HttpLogBundle\Tests\Support\UsageTestRig;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

use function array_column;
use function str_repeat;

/**
 * 1.30 (Beacon spec 223 HL-2): the feature, path template and actor of an outbound call come from its own
 * `extra.nowo_http_log` option over the scope of {@see HttpLogRowKeys}; the actor is kept only with `outbound.actor`
 * and only on per-call rows; invalid values (control characters, raw paths, query strings, long values) are dropped.
 */
final class OutboundRowKeysTest extends TestCase
{
    private const URL = 'https://api.example.com/v2/items/42?token=test-token-placeholder';

    #[Test]
    public function perCallOptionsWinOverTheScopeAndAreRemovedFromTheRequest(): void
    {
        $rig    = new UsageTestRig(rowKeys: true, actor: true);
        $seen   = [];
        $client = $rig->client(new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): MockResponse {
            $seen[] = $options['extra'] ?? [];

            return new MockResponse('ok');
        }));

        $rig->context->runWithRowKeys(new HttpLogRowKeys('tasks.sync', '/boards', 42), static function () use ($client): void {
            $client->request('GET', self::URL)->getContent();
            $client->request('GET', self::URL, ['extra' => ['nowo_http_log' => ['feature' => 'tasks.pull', 'path_template' => '/api/v2/items/{id}', 'actor' => 'u-7']]])->getContent();
        });
        $client->request('GET', self::URL)->getContent();
        $rig->persist();

        self::assertSame([[], [], []], $seen);
        $rows = $rig->rows();
        self::assertSame(['tasks.sync', 'tasks.pull', null], array_column($rows, 'feature'));
        self::assertSame(['/boards', '/api/v2/items/{id}', null], array_column($rows, 'path_template'));
        self::assertSame(['42', 'u-7', null], array_column($rows, 'actor'));
        // the bundle's own template is unchanged
        self::assertSame(['/v2/items/{…}', '/v2/items/{…}', '/v2/items/{…}'], array_column($rows, 'path'));
    }

    #[Test]
    public function theActorIsKeptOnlyWithOutboundActor(): void
    {
        $rig    = new UsageTestRig(rowKeys: true);
        $client = $rig->client(new MockHttpClient(new MockResponse('ok')));
        $client->request('GET', self::URL, ['extra' => ['nowo_http_log' => ['feature' => 'tasks.sync', 'actor' => 42]]])->getContent();
        $rig->persist();

        self::assertSame('tasks.sync', $rig->rows()[0]['feature']);
        self::assertNull($rig->rows()[0]['actor']);
        self::assertFalse((new OutboundCapturePolicy())->storesActor());
    }

    #[Test]
    public function aCountOnlyEventCarriesNoActor(): void
    {
        $rig     = new UsageTestRig(rowKeys: true, actor: true);
        $factory = new OutboundClientFactory(new OutboundCapturePolicy([], 0.0, true, 2, [], [], true, true), $rig->buffer, $rig->context, $rig->clock);
        $factory->create(new MockHttpClient(new MockResponse('ok')))->request('GET', self::URL, ['extra' => ['nowo_http_log' => ['feature' => 'tasks.sync', 'actor' => 42]]])->getContent();
        $rig->buffer->flush();

        self::assertCount(1, $rig->messages);
        self::assertFalse($rig->messages[0]->payload['row']);
        self::assertSame('tasks.sync', $rig->messages[0]->payload['feature']);
        self::assertArrayNotHasKey('actor', $rig->messages[0]->payload);
    }

    #[Test]
    public function invalidValuesAreDroppedNeverTruncated(): void
    {
        $rig    = new UsageTestRig(rowKeys: true, actor: true);
        $client = $rig->client(new MockHttpClient(static fn (): MockResponse => new MockResponse('ok')));
        foreach ([
            ['feature' => "tasks\r\nsync", 'path_template' => '/boards/42', 'actor' => 'ana@example.com'],
            ['feature' => str_repeat('a', 65), 'path_template' => '/boards/{id}?token=x', 'actor' => str_repeat('1', 65)],
            ['feature' => ['tasks'], 'path_template' => '/files/%2e%2e', 'actor' => "42\0"],
            ['feature' => '<script>', 'path_template' => '/boards/d41d8cd98f00b204e9800998ecf8427e', 'actor' => -1],
            'not an array',
        ] as $own) {
            $client->request('GET', self::URL, ['extra' => ['nowo_http_log' => $own]])->getContent();
        }
        $rig->persist();

        $rows = $rig->rows();
        self::assertCount(5, $rows);
        self::assertSame([null, null, null, null, null], array_column($rows, 'feature'));
        self::assertSame([null, null, null, null, null], array_column($rows, 'path_template'));
        self::assertSame([null, null, null, null, null], array_column($rows, 'actor'));
    }

    #[Test]
    public function theScopeIsSnapshotAtRequestTimeAndPoppedAfterwards(): void
    {
        $rig      = new UsageTestRig(rowKeys: true, actor: true);
        $client   = $rig->client(new MockHttpClient(new MockResponse('ok')));
        $response = $rig->context->runWithRowKeys(new HttpLogRowKeys(feature: 'tasks.sync', actor: 42), static fn (): ResponseInterface => $client->request('GET', self::URL));

        self::assertNull($rig->context->current()->rowKeys);
        $rig->context->runWithRowKeys(new HttpLogRowKeys(feature: 'other', actor: 7), static fn (): string => $response->getContent());
        $rig->persist();

        self::assertSame('tasks.sync', $rig->rows()[0]['feature']);
        self::assertSame('42', $rig->rows()[0]['actor']);
    }

    #[Test]
    public function withoutTheColumnsTheKeysTravelButAreNotWritten(): void
    {
        $rig    = new UsageTestRig();
        $client = $rig->client(new MockHttpClient(new MockResponse('ok')));
        $client->request('GET', self::URL, ['extra' => ['nowo_http_log' => ['feature' => 'tasks.sync']]])->getContent();
        $rig->persist();

        self::assertCount(1, $rig->rows());
        self::assertArrayNotHasKey('feature', $rig->rows()[0]);
    }
}
