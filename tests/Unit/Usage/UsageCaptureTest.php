<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Usage;

use DateTimeImmutable;
use InvalidArgumentException;
use Nowo\HttpLogBundle\Usage\UsageCapture;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_keys;
use function str_repeat;

final class UsageCaptureTest extends TestCase
{
    #[Test]
    public function payloadCarriesOnlyTheAllowlistedFields(): void
    {
        $capture = new UsageCapture(
            channel: 'outbound',
            createdAt: new DateTimeImmutable('2026-11-08T10:00:00+00:00'),
            method: 'post',
            path: '/v2/{x}',
            provider: 'clickup',
            scheme: 'https',
            host: 'api.clickup.com',
            statusCode: 201,
            durationMs: 12.5,
            responseBytes: 10,
            retryCount: 1,
            contentType: 'application/json; charset=utf-8',
            tenantKey: 'org-1',
            projectKey: 'project-1',
            messengerMessageId: '0123456789abcdef0123456789abcdef',
            eventId: 'fedcba9876543210fedcba9876543210',
        );

        $payload = $capture->toArray();
        self::assertSame([
            'channel', 'eventId', 'provider', 'method', 'scheme', 'host', 'path', 'statusCode', 'errorKind', 'durationMs',
            'responseBytes', 'retryCount', 'contentType', 'tenantKey', 'projectKey', 'messengerMessageId',
            'externalMessageId', 'createdAt',
        ], array_keys($payload));
        self::assertSame('POST', $payload['method']);
        self::assertSame('application/json', $payload['contentType']);
        self::assertFalse($capture->isError());

        $copy = UsageCapture::fromArray($payload);
        self::assertSame($payload, $copy->toArray());
    }

    #[Test]
    public function theErrorCodeTravelsInThePayloadOnlyWhenPresentAndIsValidatedAgain(): void
    {
        $now     = new DateTimeImmutable('2026-11-08T10:00:00+00:00');
        $capture = new UsageCapture('outbound', $now, 'POST', statusCode: 401, errorCode: 'invalid_client,ERR7000215');
        self::assertSame('invalid_client,ERR7000215', $capture->toArray()['errorCode']);
        self::assertSame('invalid_client,ERR7000215', UsageCapture::fromArray($capture->toArray())->errorCode);

        self::assertArrayNotHasKey('errorCode', (new UsageCapture('outbound', $now, 'GET'))->toArray());
        self::assertNull((new UsageCapture('outbound', $now, 'GET', errorCode: 'ERR7000215: wrong secret for jane@example.com'))->errorCode);

        $payload              = $capture->toArray();
        $payload['errorCode'] = 'free text with spaces';
        self::assertNull(UsageCapture::fromArray($payload)->errorCode);
    }

    #[Test]
    public function correlationIdsTravelInThePayloadOnlyWhenPresentAndAreValidatedAgain(): void
    {
        $now     = new DateTimeImmutable('2026-11-28T10:00:00+00:00');
        $capture = new UsageCapture('outbound', $now, 'GET', correlationId: 'req-1', upstreamId: '4bf92f3577b34da6a3ce929d0e0e4736');
        self::assertSame('req-1', $capture->toArray()['correlationId']);
        $copy = UsageCapture::fromArray($capture->toArray());
        self::assertSame('req-1', $copy->correlationId);
        self::assertSame('4bf92f3577b34da6a3ce929d0e0e4736', $copy->upstreamId);

        $plain = (new UsageCapture('outbound', $now, 'GET'))->toArray();
        self::assertArrayNotHasKey('correlationId', $plain, 'a 1.26 capture keeps its 1.26 payload');
        self::assertArrayNotHasKey('upstreamId', $plain);
        self::assertNull((new UsageCapture('outbound', $now, 'GET', correlationId: 'has space', upstreamId: str_repeat('a', 65)))->correlationId);

        $payload                  = $capture->toArray();
        $payload['correlationId'] = "req-1\nX-Injected: 1";
        $payload['upstreamId']    = 42;
        $tampered                 = UsageCapture::fromArray($payload);
        self::assertNull($tampered->correlationId);
        self::assertNull($tampered->upstreamId);
    }

    #[Test]
    public function rowKeysTravelInThePayloadOnlyWhenPresentAndAreValidatedAgain(): void
    {
        $now     = new DateTimeImmutable('2026-12-19T10:00:00+00:00');
        $capture = new UsageCapture('outbound', $now, 'GET', feature: 'tasks.sync', pathTemplate: '/api/v1/boards/{id}', actor: '42');
        $copy    = UsageCapture::fromArray($capture->toArray());
        self::assertSame(['tasks.sync', '/api/v1/boards/{id}', '42'], [$copy->feature, $copy->pathTemplate, $copy->actor]);

        $plain = (new UsageCapture('outbound', $now, 'GET'))->toArray();
        self::assertArrayNotHasKey('feature', $plain, 'a 1.29 capture keeps its 1.29 payload');
        self::assertArrayNotHasKey('pathTemplate', $plain);
        self::assertArrayNotHasKey('actor', $plain);

        $payload                 = $capture->toArray();
        $payload['feature']      = "tasks\nX-Injected: 1";
        $payload['pathTemplate'] = '/api/v1/boards/42?token=x';
        $payload['actor']        = 'ana@example.com';
        $tampered                = UsageCapture::fromArray($payload);
        self::assertSame([null, null, null], [$tampered->feature, $tampered->pathTemplate, $tampered->actor]);
    }

    #[Test]
    public function invalidValuesBecomeNullAndAnInvalidEventIdIsReplaced(): void
    {
        $capture = new UsageCapture(
            channel: 'mailer',
            createdAt: new DateTimeImmutable(),
            method: 'SEND',
            tenantKey: 'Bearer test-token-placeholder',
            eventId: 'client-chosen',
        );

        self::assertNull($capture->tenantKey);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $capture->eventId);
        self::assertSame('/', $capture->path);
    }

    #[Test]
    public function errorIsAKindOrAStatusOfAtLeast400(): void
    {
        $now = new DateTimeImmutable();

        self::assertTrue((new UsageCapture('outbound', $now, 'GET', statusCode: 404))->isError());
        self::assertTrue((new UsageCapture('outbound', $now, 'GET', errorKind: 'timeout'))->isError());
        self::assertFalse((new UsageCapture('outbound', $now, 'GET', statusCode: 302))->isError());
    }

    #[Test]
    public function channelMustBeAUsageChannel(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new UsageCapture('web', new DateTimeImmutable(), 'GET');
    }

    #[Test]
    public function invalidChannelNameIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new UsageCapture('Not A Channel', new DateTimeImmutable(), 'GET');
    }

    #[Test]
    public function fromArrayNeedsChannelAndTime(): void
    {
        $this->expectException(InvalidArgumentException::class);

        UsageCapture::fromArray(['channel' => 'outbound']);
    }

    #[Test]
    public function fromArrayRejectsAnInvalidTime(): void
    {
        $this->expectException(InvalidArgumentException::class);

        UsageCapture::fromArray(['channel' => 'outbound', 'createdAt' => 'not a date']);
    }

    #[Test]
    public function fromArrayDefaultsMissingFields(): void
    {
        $capture = UsageCapture::fromArray(['channel' => 'outbound', 'createdAt' => '2026-11-08T10:00:00+00:00', 'host' => 7]);

        self::assertSame('OTHER', $capture->method);
        self::assertSame('/{…}', $capture->path);
        self::assertNull($capture->host);
    }
}
