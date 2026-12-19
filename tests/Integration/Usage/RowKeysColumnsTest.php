<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Integration\Usage;

use DateTimeImmutable;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use InvalidArgumentException;
use LogicException;
use Nowo\HttpLogBundle\Doctrine\RowKeysColumnsListener;
use Nowo\HttpLogBundle\Entity\HttpLogEntry;
use Nowo\HttpLogBundle\Privacy\HttpLogActorEraserInterface;
use Nowo\HttpLogBundle\Privacy\HttpLogErasedSubjects;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraser;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataEraserInterface;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataErasure;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataExporter;
use Nowo\HttpLogBundle\Privacy\HttpLogPersonalDataSubject;
use Nowo\HttpLogBundle\Service\PurgeHttpLogService;
use Nowo\HttpLogBundle\Tests\Support\UsageTestDatabase;
use Nowo\HttpLogBundle\Usage\CallQuery;
use Nowo\HttpLogBundle\Usage\HttpLogUsageReader;
use Nowo\HttpLogBundle\Usage\UsageCall;
use Nowo\HttpLogBundle\Usage\UsageCapture;
use Nowo\HttpLogBundle\Usage\UsageEntryWriter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

use function array_column;
use function array_map;
use function count;
use function json_encode;

use const JSON_THROW_ON_ERROR;

/**
 * 1.30 (Beacon spec 223 HL-2): `feature`, `path_template` and `actor` exist only with `row_keys.columns`; every reader
 * and writer follows the mapping, the actor is erased, exported and purged with its rows, and the tenant scope of the
 * read API is unchanged.
 */
final class RowKeysColumnsTest extends TestCase
{
    private const NOW = '2026-12-19T10:00:00+00:00';

    #[Test]
    public function theListenerMapsThreeNullableColumnsAndTwoIndexesOnce(): void
    {
        $db       = new UsageTestDatabase(tablePrefix: 'app_', createSchema: false, rowKeys: true);
        $metadata = $db->entityManager->getClassMetadata(HttpLogEntry::class);

        foreach (['feature' => ['feature', 64], 'pathTemplate' => ['path_template', 255], 'actor' => ['actor', 64]] as $field => [$column, $length]) {
            self::assertTrue($metadata->isNullable($field), $field);
            self::assertSame($column, $metadata->getColumnName($field));
            self::assertSame($length, $metadata->getFieldMapping($field)['length']);
        }
        self::assertSame(['columns' => ['feature', 'created_at']], $metadata->table['indexes']['app_' . RowKeysColumnsListener::FEATURE_INDEX] ?? null);
        self::assertSame(['columns' => ['actor', 'created_at']], $metadata->table['indexes']['app_' . RowKeysColumnsListener::ACTOR_INDEX] ?? null);

        $count = count($metadata->getFieldNames());
        (new RowKeysColumnsListener())->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $db->entityManager));
        self::assertCount($count, $metadata->getFieldNames(), 'a second event changes nothing');
    }

    #[Test]
    public function theWriterFillsTheColumnsAndTheAdminFiltersUseThem(): void
    {
        $db = $this->seeded();

        $rows = $db->rows();
        self::assertSame(['tasks.sync', 'tasks.sync', 'billing.charge', null], array_column($rows, 'feature'));
        self::assertSame(['/api/v1/boards/{id}', null, null, null], array_column($rows, 'path_template'));
        self::assertSame(['42', '7', '42', null], array_column($rows, 'actor'));

        $repository = $db->repository();
        self::assertTrue($repository->hasRowKeyColumns());
        self::assertSame(2, $repository->countFiltered(['feature' => 'tasks.sync']));
        self::assertSame(2, $repository->countFiltered(['actor' => '42']));
        self::assertSame(1, $repository->countFiltered(['feature' => 'tasks.sync', 'actor' => '7']));
        self::assertSame(4, $repository->countFiltered(['feature' => '', 'actor' => '']));

        $entry = $repository->findOneBy(['actor' => '42', 'feature' => 'tasks.sync']);
        self::assertInstanceOf(HttpLogEntry::class, $entry);
        self::assertSame('tasks.sync', $entry->getFeature());
        self::assertSame('/api/v1/boards/{id}', $entry->getPathTemplate());
        self::assertSame('42', $entry->getActor());
    }

    #[Test]
    public function withoutTheColumnsNothingIsStoredAndTheFiltersAreIgnored(): void
    {
        $db = new UsageTestDatabase();
        (new UsageEntryWriter($db))->write(new UsageCapture('outbound', new DateTimeImmutable(self::NOW), 'GET', '/boards', feature: 'tasks.sync', actor: '42'));
        $repository = $db->repository();

        self::assertFalse($repository->hasRowKeyColumns());
        self::assertArrayNotHasKey('feature', $db->rows()[0]);
        self::assertArrayNotHasKey('actor', $db->rows()[0]);
        self::assertSame(1, $repository->countFiltered(['feature' => 'other', 'actor' => '1']));

        $eraser = new HttpLogPersonalDataEraser($repository);
        self::assertSame(0, $eraser->countByActor('42'));
        self::assertSame(0, $eraser->deleteByActor('42'));
        self::assertCount(1, $db->rows());

        $export = (new HttpLogPersonalDataExporter($repository))->export(HttpLogPersonalDataSubject::fromActor(42));
        self::assertSame(0, $export['total']);

        $reader = new HttpLogUsageReader($db);
        self::assertNull($reader->calls(CallQuery::platform())->items[0]->feature);

        $this->expectException(LogicException::class);
        $reader->calls(CallQuery::platform()->withFeatures('tasks.sync'));
    }

    #[Test]
    public function theReadApiReturnsAndFiltersTheKeysWithinTheTenantScope(): void
    {
        $reader = new HttpLogUsageReader($this->seeded());

        $calls = $reader->calls(CallQuery::forTenant('org-a')->withFeatures('tasks.sync'))->items;
        self::assertSame([['tasks.sync', null, '7'], ['tasks.sync', '/api/v1/boards/{id}', '42']], array_map(static fn (UsageCall $c): array => [$c->feature, $c->pathTemplate, $c->actor], $calls));

        // the actor filter never crosses the tenant scope: actor 42 also has a call in org-b
        $mine = $reader->calls(CallQuery::forTenant('org-a')->withActor(42))->items;
        self::assertSame(['tasks.sync'], array_map(static fn (UsageCall $c): ?string => $c->feature, $mine));
        self::assertCount(2, $reader->calls(CallQuery::platform()->withActor('42'))->items);
        self::assertSame([], $reader->calls(CallQuery::forTenant('org-b')->withFeatures('tasks.sync'))->items);
        self::assertCount(3, $reader->calls(CallQuery::platform()->withFeatures('tasks.sync', 'billing.charge'))->items);
    }

    #[Test]
    public function callQueryRejectsValuesTheColumnsCannotHold(): void
    {
        foreach (['', '1tasks', "tasks\nsync", 'tasks sync'] as $feature) {
            try {
                CallQuery::platform()->withFeatures($feature);
                self::fail('Accepted feature ' . $feature);
            } catch (InvalidArgumentException) {
                // expected
            }
        }

        $this->expectException(InvalidArgumentException::class);
        CallQuery::platform()->withActor('ana@example.com');
    }

    #[Test]
    public function theActorIsErasedExactlyAndCapturesOfTheBoundaryAreDropped(): void
    {
        $db     = $this->seeded();
        $erased = new HttpLogErasedSubjects();
        $eraser = new HttpLogPersonalDataEraser($db->repository(), ['purge_batch_size' => 1], $erased);

        self::assertSame(2, $eraser->countByActor('42'));
        self::assertSame(0, $eraser->countByActor('4'));
        self::assertSame(2, $eraser->deleteByActor('42'));
        self::assertSame(['7', null], array_column($db->rows(), 'actor'));
        self::assertTrue($erased->matches(null, null, '42'));
        self::assertFalse($erased->matches(null, null, '7'));

        $result = (new HttpLogPersonalDataErasure($eraser, $db->repository()))->erase(HttpLogPersonalDataSubject::fromActor('7'));
        self::assertSame(1, $result->entries);
        self::assertSame([null], array_column($db->rows(), 'actor'));

        try {
            $eraser->deleteByActor("4\0");
            self::fail('NUL accepted');
        } catch (InvalidArgumentException) {
            // expected
        }
        $this->expectException(InvalidArgumentException::class);
        $eraser->countByActor('');
    }

    #[Test]
    public function anEraserWithoutTheActorPortFailsInsteadOfSkipping(): void
    {
        $db     = $this->seeded();
        $eraser = $this->createStub(HttpLogPersonalDataEraserInterface::class);
        self::assertNotInstanceOf(HttpLogActorEraserInterface::class, $eraser);

        try {
            (new HttpLogPersonalDataErasure($eraser, $db->repository()))->erase(HttpLogPersonalDataSubject::fromActor('42'));
            self::fail('An actor subject was skipped');
        } catch (LogicException $exception) {
            self::assertStringContainsString('actor subjects cannot be erased', $exception->getMessage());
        }
        self::assertSame(['42', '7', '42', null], array_column($db->rows(), 'actor'));
    }

    #[Test]
    public function theActorExportHoldsItsUsageRowsWithTheirKeys(): void
    {
        $export = (new HttpLogPersonalDataExporter($this->seeded()->repository(), 10, ['purge_batch_size' => 1]))->export(HttpLogPersonalDataSubject::fromActor(42));

        self::assertSame(['type' => 'actor', 'value' => '42'], $export['subject']);
        self::assertSame(2, $export['total']);
        self::assertEqualsCanonicalizing(['tasks.sync', 'billing.charge'], array_column($export['entries'], 'feature'));
        self::assertSame(['42', '42'], array_column($export['entries'], 'actor'));
        self::assertContains('/api/v1/boards/{id}', array_column($export['entries'], 'path_template'));

        // a user-identifier export carries the feature, never the actor
        $byUser = (new HttpLogPersonalDataExporter($this->seeded()->repository()))->export(HttpLogPersonalDataSubject::fromUserIdentifier('ana'));
        self::assertSame(1, $byUser['total']);
        self::assertSame('tasks.sync', $byUser['entries'][0]['feature'] ?? null);
        self::assertArrayNotHasKey('actor', $byUser['entries'][0]);
    }

    /** ZND-L1: two actors behind one address: neither export reveals the other, and no export joins actor and IP. */
    #[Test]
    public function exportsNeverJoinAnActorWithAnotherSubject(): void
    {
        $db     = new UsageTestDatabase(rowKeys: true);
        $writer = new UsageEntryWriter($db);
        $at     = new DateTimeImmutable(self::NOW);
        $writer->write(new UsageCapture('api', $at, 'GET', '/boards', clientIp: '203.0.113.7', userIdentifier: 'ana', feature: 'tasks.sync', actor: '42'));
        $writer->write(new UsageCapture('api', $at->modify('+1 second'), 'GET', '/boards', clientIp: '203.0.113.7', userIdentifier: 'bob', feature: 'tasks.sync', actor: '7'));
        $exporter = new HttpLogPersonalDataExporter($db->repository());

        $byIp = $exporter->export(HttpLogPersonalDataSubject::fromClientIp('203.0.113.7'));
        self::assertSame(2, $byIp['total']);
        foreach ($byIp['entries'] as $entry) {
            self::assertArrayNotHasKey('actor', $entry);
        }
        self::assertStringNotContainsString('"42"', json_encode($byIp, JSON_THROW_ON_ERROR));

        $byActor = $exporter->export(HttpLogPersonalDataSubject::fromActor('42'));
        self::assertSame(1, $byActor['total']);
        self::assertSame([], $byActor['client_ip_windows']);
        self::assertSame([['42', null]], array_map(static fn (array $e): array => [$e['actor'] ?? '', $e['client_ip']], $byActor['entries']));
        self::assertStringNotContainsString('203.0.113.7', json_encode($byActor, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('"7"', json_encode($byActor, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function theRetentionPurgeRemovesRowsWithAnActor(): void
    {
        $db      = $this->seeded(new DateTimeImmutable('2026-11-01T10:00:00+00:00'));
        $service = new PurgeHttpLogService($db->repository(), new MockClock(new DateTimeImmutable(self::NOW)), ['days' => 30, 'purge_batch_size' => 1], ['outbound' => 5, 'api' => 5]);

        self::assertSame(4, $service->purgeByRetention());
        self::assertSame([], $db->rows());
        self::assertSame(0, (new HttpLogPersonalDataEraser($db->repository()))->countByActor('42'));
    }

    private function seeded(?DateTimeImmutable $at = null): UsageTestDatabase
    {
        $db     = new UsageTestDatabase(rowKeys: true);
        $writer = new UsageEntryWriter($db);
        $at ??= new DateTimeImmutable(self::NOW);
        $writer->write(new UsageCapture('outbound', $at, 'GET', '/boards/{id}', provider: 'tasks', tenantKey: 'org-a', feature: 'tasks.sync', pathTemplate: '/api/v1/boards/{id}', actor: '42'));
        $writer->write(new UsageCapture('api', $at->modify('+1 second'), 'GET', '/boards', tenantKey: 'org-a', userIdentifier: 'ana', feature: 'tasks.sync', actor: '7'));
        $writer->write(new UsageCapture('outbound', $at->modify('+2 seconds'), 'POST', '/charges', provider: 'billing', tenantKey: 'org-b', feature: 'billing.charge', actor: '42'));
        $writer->write(new UsageCapture('outbound', $at->modify('+3 seconds'), 'GET', '/health', provider: 'tasks', tenantKey: 'org-a'));

        return $db;
    }
}
