<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Integration\Rollup;

use DateTimeImmutable;
use LogicException;
use Nowo\HttpLogBundle\Command\RollupBackfillCommand;
use Nowo\HttpLogBundle\Rollup\UsageRollupStore;
use Nowo\HttpLogBundle\Tests\Support\RollupTestPlatforms;
use Nowo\HttpLogBundle\Tests\Support\UsageTestDatabase;
use Nowo\HttpLogBundle\Usage\DailyUsage;
use Nowo\HttpLogBundle\Usage\HttpLogUsageReader;
use Nowo\HttpLogBundle\Usage\UsageCapture;
use Nowo\HttpLogBundle\Usage\UsageEntryWriter;
use Nowo\HttpLogBundle\Usage\UsageQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function array_map;
use function sort;
use function substr;

use const SORT_STRING;

/**
 * 1.32 `rollup.feature` on SQLite, MySQL / MariaDB and PostgreSQL: the feature of a call keys its daily bucket, so the
 * calls of one provider made by two features (ClickUp: board sync and complete import) are summed apart; the reader
 * groups and filters by it; the credential fold and the backfill keep it; without the key the reader refuses it.
 */
final class RollupFeatureTest extends TestCase
{
    private UsageTestDatabase $db;

    private UsageRollupStore $store;

    private HttpLogUsageReader $reader;

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            $this->db->connection()->close();
        }
    }

    /** @return iterable<string, array{0: string}> */
    public static function platforms(): iterable
    {
        return RollupTestPlatforms::platforms();
    }

    private function open(string $source, bool $rowKeys = true, bool $feature = true): void
    {
        $this->db     = RollupTestPlatforms::open($source, rowKeys: $rowKeys, rollupFeature: $feature);
        $this->store  = new UsageRollupStore($this->db, $this->db->rollupTables, new MockClock(new DateTimeImmutable('2026-11-08T12:00:00+00:00')));
        $this->reader = new HttpLogUsageReader($this->db, $this->store);
    }

    private function capture(?string $feature, string $at = '2026-11-08T09:00:00+00:00', bool $row = true, ?string $credential = null, bool $rollup = true): UsageCapture
    {
        return new UsageCapture(
            channel: 'outbound',
            createdAt: new DateTimeImmutable($at),
            method: 'GET',
            path: '/api/v2/team/{seg}',
            provider: 'clickup',
            host: 'api.clickup.test',
            statusCode: 200,
            durationMs: 80.0,
            tenantKey: 'org-a',
            credentialKind: $credential === null ? null : 'personal_token',
            credentialId: $credential,
            row: $row,
            rollup: $rollup,
            feature: $feature,
        );
    }

    private function write(UsageCapture $capture): bool
    {
        return (new UsageEntryWriter($this->db, $this->store))->write($capture);
    }

    /** @return list<string> "day credential feature calls" ('-' for an empty key) */
    private function buckets(): array
    {
        $rows = $this->db->connection()->fetchAllAssociative('SELECT day, credential_id, feature, calls FROM ' . $this->db->rollupTables->daily);

        $text = static fn (mixed $value): string => (string) $value === '' ? '-' : (string) $value;

        $buckets = array_map(static fn (array $r): string => substr((string) $r['day'], 0, 10) . ' ' . $text($r['credential_id']) . ' ' . $text($r['feature']) . ' ' . $r['calls'], $rows);
        // byte order, whatever the server's collation
        sort($buckets, SORT_STRING);

        return $buckets;
    }

    /**
     * @param list<DailyUsage> $rows
     *
     * @return list<string> "provider feature calls"
     */
    private function sums(array $rows): array
    {
        return array_map(static fn (DailyUsage $u): string => $u->provider . ' ' . ($u->feature ?? '-') . ' ' . $u->calls, $rows);
    }

    #[Test]
    #[DataProvider('platforms')]
    public function theFeatureKeysTheBucketAndTheReaderGroupsAndFiltersByIt(string $source): void
    {
        $this->open($source);
        $import = $this->capture('clickup_import');
        self::assertTrue($this->write($import));
        self::assertTrue($this->write($this->capture('clickup_import', '2026-11-08T09:05:00+00:00', row: false)));
        self::assertTrue($this->write($this->capture('task_sync', '2026-11-08T09:10:00+00:00')));
        self::assertTrue($this->write($this->capture(null, '2026-11-08T09:20:00+00:00')));
        // a redelivery is still counted once
        self::assertFalse($this->write(UsageCapture::fromArray($import->toArray())));

        self::assertSame(['2026-11-08 - - 1', '2026-11-08 - clickup_import 2', '2026-11-08 - task_sync 1'], $this->buckets());

        $byFeature = $this->reader->daily(UsageQuery::platform()->withProviders('clickup')->groupBy('provider', 'feature'));
        self::assertSame(['clickup - 1', 'clickup clickup_import 2', 'clickup task_sync 1'], $this->sums($byFeature), 'a call without a feature is its own group, feature null');

        $import = $this->reader->daily(UsageQuery::forTenant('org-a')->withFeatures('clickup_import')->groupBy('day'));
        self::assertCount(1, $import);
        self::assertSame([2, null], [$import[0]->calls, $import[0]->feature], 'not grouped by feature: the key is null');
        self::assertSame(3, $this->reader->daily(UsageQuery::platform()->withFeatures('clickup_import', 'task_sync')->groupBy())[0]->calls);
        self::assertSame(4, $this->reader->daily(UsageQuery::platform()->groupBy())[0]->calls, 'without a feature filter every bucket counts');
        self::assertSame(0, $this->reader->daily(UsageQuery::platform()->withFeatures('CLICKUP_IMPORT')->groupBy())[0]->calls, 'byte-exact');
        self::assertSame(0, $this->reader->daily(UsageQuery::forTenant('org-b')->withFeatures('clickup_import')->groupBy())[0]->calls, 'the tenant scope still applies');
    }

    #[Test]
    #[DataProvider('platforms')]
    public function theCredentialFoldKeepsTheFeatureOfEachBucket(string $source): void
    {
        $this->open($source);
        $this->write($this->capture('clickup_import', credential: 'tok-1'));
        $this->write($this->capture('task_sync', credential: 'tok-1'));
        $this->write($this->capture('task_sync', credential: 'tok-2'));

        self::assertSame(2, $this->store->foldCredential('personal_token', 'tok-1'));

        self::assertSame(['2026-11-08 tok-2 task_sync 1', '2026-11-08 ~erased clickup_import 1', '2026-11-08 ~erased task_sync 1'], $this->buckets());
    }

    #[Test]
    #[DataProvider('platforms')]
    public function theBackfillKeysTheBucketsByTheFeatureOfTheRows(string $source): void
    {
        $this->open($source);
        // rows logged before the rollup was enabled
        $this->write($this->capture('clickup_import', '2026-11-06T09:00:00+00:00', rollup: false));
        $this->write($this->capture('clickup_import', '2026-11-06T09:01:00+00:00', rollup: false));
        $this->write($this->capture('task_sync', '2026-11-06T09:02:00+00:00', rollup: false));
        $this->write($this->capture(null, '2026-11-06T09:03:00+00:00', rollup: false));

        $tester = new CommandTester(new RollupBackfillCommand($this->store, $this->db, ['outbound' => false]));
        self::assertSame(Command::SUCCESS, $tester->execute(['--from' => '2026-11-06', '--to' => '2026-11-06']));
        self::assertStringContainsString('2026-11-06 outbound: 4 rows, 3 buckets', $tester->getDisplay());

        self::assertSame(['2026-11-06 - - 1', '2026-11-06 - clickup_import 2', '2026-11-06 - task_sync 1'], $this->buckets());
    }

    #[Test]
    public function theBackfillGuardsTheFeatureItCopiesFromTheRows(): void
    {
        $this->open('sqlite');
        $this->write($this->capture('clickup_import', '2026-11-06T09:00:00+00:00', rollup: false));
        $this->write($this->capture('task_sync', '2026-11-06T09:01:00+00:00', rollup: false));
        // a value edited in the table, that the row-key guard would never have stored
        $this->db->connection()->executeStatement('UPDATE ' . $this->db->table() . " SET feature = 'sk_live_abcdefghijklmnopqrstuv' WHERE feature = 'task_sync'");

        (new CommandTester(new RollupBackfillCommand($this->store, $this->db, ['outbound' => false])))->execute(['--from' => '2026-11-06', '--to' => '2026-11-06']);

        self::assertSame(['2026-11-06 - - 1', '2026-11-06 - clickup_import 1'], $this->buckets());
    }

    #[Test]
    public function withoutTheFeatureColumnOfTheRowsTheBackfillStoresNone(): void
    {
        $this->open('sqlite', rowKeys: false);
        $this->write($this->capture('clickup_import', '2026-11-06T09:00:00+00:00', rollup: false));
        $this->write($this->capture('task_sync', '2026-11-06T09:01:00+00:00', rollup: false));

        (new CommandTester(new RollupBackfillCommand($this->store, $this->db, ['outbound' => false])))->execute(['--from' => '2026-11-06', '--to' => '2026-11-06']);

        self::assertSame(['2026-11-06 - - 2'], $this->buckets());
    }

    #[Test]
    public function withoutTheFeatureKeyTheReaderRefusesFeatureQueries(): void
    {
        $this->open('sqlite', feature: false);
        $this->write($this->capture('clickup_import'));
        self::assertSame(1, $this->reader->daily(UsageQuery::platform()->groupBy('provider'))[0]->calls, 'other queries are unchanged');

        foreach ([UsageQuery::platform()->groupBy('day', 'feature'), UsageQuery::platform()->withFeatures('clickup_import')] as $query) {
            try {
                $this->reader->daily($query);
                self::fail('refused');
            } catch (LogicException $exception) {
                self::assertStringContainsString('rollup.feature: true', $exception->getMessage());
            }
        }
    }
}
