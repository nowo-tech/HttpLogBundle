<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Integration\Doctrine;

use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Tools\SchemaTool;
use InvalidArgumentException;
use Nowo\HttpLogBundle\Doctrine\ErrorCodeColumnListener;
use Nowo\HttpLogBundle\Doctrine\ExactCollation;
use Nowo\HttpLogBundle\Doctrine\TablePrefixListener;
use Nowo\HttpLogBundle\Doctrine\UsageColumnsListener;
use Nowo\HttpLogBundle\Entity\HttpLogEntry;
use Nowo\HttpLogBundle\Tests\Support\RollupTestPlatforms;
use Nowo\HttpLogBundle\Tests\Support\UsageTestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
use function bin2hex;
use function dirname;
use function explode;
use function file_get_contents;
use function getenv;
use function implode;
use function is_string;
use function preg_match;
use function preg_quote;
use function random_bytes;
use function sort;
use function str_pad;
use function str_replace;
use function sys_get_temp_dir;
use function trim;
use function unlink;

/**
 * HL-1 §8 / Q-O1: the usage columns exist only while a feature maps them, and the documented DDL (docs/UPGRADING.md,
 * read by this test) brings a 1.14 table to exactly the mapped schema: the schema diff is empty afterwards, with the
 * default and with prefixed names. SQLite always; MySQL / MariaDB and PostgreSQL when HTTPLOG_TEST_MYSQL_URL /
 * HTTPLOG_TEST_PGSQL_URL point at an empty database.
 */
final class UsageSchemaTest extends TestCase
{
    /** Mapped fields of 1.14.0 (golden): the default mapping must not change. */
    private const FIELDS_1_14 = [
        'bodyContentType', 'clientIp', 'contentType', 'createdAt', 'durationMs', 'host', 'id', 'method', 'path',
        'queryParams', 'requestBody', 'requestBodyTruncated', 'requestHeaders', 'requestId', 'responseBody',
        'responseBodyStored', 'responseBodyTruncated', 'responseHeaders', 'routeName', 'scheme', 'statusCode',
        'userIdentifier',
    ];

    #[Test]
    public function withoutTheFeatureTheMappingIs114(): void
    {
        $db       = new UsageTestDatabase(usageColumns: false, createSchema: false);
        $metadata = $db->entityManager->getClassMetadata(HttpLogEntry::class);
        $fields   = $metadata->getFieldNames();
        sort($fields);

        self::assertSame(self::FIELDS_1_14, $fields);
        self::assertSame(['idx_http_log_created_at', 'idx_http_log_route_name', 'idx_http_log_status_code', 'idx_http_log_client_ip'], array_keys($metadata->table['indexes'] ?? []));
        $sql = implode("\n", (new SchemaTool($db->entityManager))->getCreateSchemaSql([$metadata]));
        foreach (UsageColumnsListener::COLUMNS as $definition) {
            self::assertStringNotContainsString($definition['column'], $sql);
        }
    }

    #[Test]
    public function theListenerMapsElevenNullableColumnsAndFiveIndexesOnce(): void
    {
        $db       = new UsageTestDatabase(createSchema: false);
        $metadata = $db->entityManager->getClassMetadata(HttpLogEntry::class);

        foreach (UsageColumnsListener::COLUMNS as $field => $definition) {
            self::assertTrue($metadata->isNullable($field), $field);
            self::assertSame($definition['column'], $metadata->getColumnName($field));
        }
        foreach (UsageColumnsListener::INDEXES as $name => $index) {
            self::assertSame($index, $metadata->table['indexes'][$name] ?? null);
        }

        // a second event on the same metadata (or another class) changes nothing
        $listener = new UsageColumnsListener();
        $listener->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $db->entityManager));
        self::assertCount(22 + 11, $metadata->getFieldNames());
    }

    #[Test]
    public function errorCodeIsMappedOnlyWhenAProviderConfiguresIt(): void
    {
        $without = (new UsageTestDatabase(createSchema: false))->entityManager->getClassMetadata(HttpLogEntry::class);
        self::assertFalse($without->hasField(ErrorCodeColumnListener::FIELD));
        self::assertArrayNotHasKey(ErrorCodeColumnListener::INDEX, $without->table['indexes'] ?? []);
        $db = new UsageTestDatabase(createSchema: false);
        self::assertStringNotContainsString('error_code', implode("\n", (new SchemaTool($db->entityManager))->getCreateSchemaSql([$db->entityManager->getClassMetadata(HttpLogEntry::class)])));

        $db       = new UsageTestDatabase(tablePrefix: 'app_', createSchema: false, errorCode: true);
        $metadata = $db->entityManager->getClassMetadata(HttpLogEntry::class);
        self::assertTrue($metadata->isNullable(ErrorCodeColumnListener::FIELD));
        self::assertSame('error_code', $metadata->getColumnName(ErrorCodeColumnListener::FIELD));
        self::assertSame(['columns' => ['error_code', 'created_at']], $metadata->table['indexes']['app_' . ErrorCodeColumnListener::INDEX] ?? null);

        // a second event on the same metadata changes nothing
        (new ErrorCodeColumnListener())->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $db->entityManager));
        self::assertCount(22 + 11 + 1, $metadata->getFieldNames());
    }

    #[Test]
    public function tablePrefixAlsoPrefixesTheUsageIndexes(): void
    {
        $metadata = (new UsageTestDatabase(tablePrefix: 'app_', createSchema: false))->entityManager->getClassMetadata(HttpLogEntry::class);

        self::assertArrayHasKey('app_idx_http_log_provider_created', $metadata->table['indexes'] ?? []);
        self::assertSame('app_nowo_http_log_entry', $metadata->getTableName());
    }

    #[Test]
    public function aTablePrefixTooLongForTheUsageIndexesIsRejected(): void
    {
        $prefix = 'p' . str_replace(' ', '', str_pad('', 34, 'x')) . '_';
        TablePrefixListener::validate($prefix, 'nowo_http_log_');

        $this->expectException(InvalidArgumentException::class);
        TablePrefixListener::validate($prefix, 'nowo_http_log_', true);
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function platforms(): iterable
    {
        foreach (['sqlite' => 'sqlite', 'mysql' => 'HTTPLOG_TEST_MYSQL_URL', 'postgresql' => 'HTTPLOG_TEST_PGSQL_URL'] as $platform => $source) {
            foreach (['default' => ['', 'nowo_http_log_'], 'table_name_prefix' => ['', 'http_log_'], 'table_prefix' => ['app_', 'nowo_http_log_']] as $variant => [$tablePrefix, $tableNamePrefix]) {
                yield $platform . ' ' . $variant => [$platform, $source, $tablePrefix . '|' . $tableNamePrefix];
            }
        }
    }

    #[Test]
    #[DataProvider('platforms')]
    public function documentedDdlLeavesNoSchemaDiff(string $platform, string $source, string $prefixes): void
    {
        [$tablePrefix, $tableNamePrefix] = explode('|', $prefixes);
        $file                            = sys_get_temp_dir() . '/http-log-usage-schema-' . bin2hex(random_bytes(6)) . '.sqlite';
        $params                          = ['driver' => 'pdo_sqlite', 'path' => $file];
        if ($platform !== 'sqlite') {
            $url = getenv($source);
            if (!is_string($url) || $url === '') {
                self::markTestSkipped($source . ' is not set.');
            }
            $params = (new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql']))->parse($url);
            // the rollup tests on the same database may have left their tables (JA-I8), and PostgreSQL its sequences
            RollupTestPlatforms::dropTables($params);
        }

        // 1.14 table first
        $old = new UsageTestDatabase(false, $tablePrefix, $tableNamePrefix, $params);
        // MySQL / MariaDB: the exact collation of the server (utf8mb4_0900_bin in the doc, utf8mb4_nopad_bin on MariaDB)
        $collation = ExactCollation::forConnection($old->connection());
        foreach ($this->ddl($platform, $old->table(), $tablePrefix) as $statement) {
            $old->connection()->executeStatement($collation === null ? $statement : str_replace(ExactCollation::MYSQL_NOPAD, $collation, $statement));
        }

        $old->connection()->close();

        $new  = new UsageTestDatabase(true, $tablePrefix, $tableNamePrefix, $params, false);
        $diff = (new SchemaTool($new->entityManager))->getUpdateSchemaSql([$new->entityManager->getClassMetadata(HttpLogEntry::class)]);
        $new->connection()->close();

        if ($platform === 'sqlite') {
            @unlink($file);
        } else {
            RollupTestPlatforms::dropTables($params);
        }

        self::assertSame([], $diff);
    }

    #[Test]
    #[DataProvider('platforms')]
    public function documentedErrorCodeDdlLeavesNoSchemaDiff(string $platform, string $source, string $prefixes): void
    {
        [$tablePrefix, $tableNamePrefix] = explode('|', $prefixes);
        $file                            = sys_get_temp_dir() . '/http-log-error-code-schema-' . bin2hex(random_bytes(6)) . '.sqlite';
        $params                          = ['driver' => 'pdo_sqlite', 'path' => $file];
        if ($platform !== 'sqlite') {
            $url = getenv($source);
            if (!is_string($url) || $url === '') {
                self::markTestSkipped($source . ' is not set.');
            }
            $params = (new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql']))->parse($url);
            RollupTestPlatforms::dropTables($params);
        }

        // a 1.25 table with the usage columns (no error_code), then the documented error_code DDL
        $old       = new UsageTestDatabase(true, $tablePrefix, $tableNamePrefix, $params);
        $collation = ExactCollation::forConnection($old->connection());
        foreach ($this->ddl($platform, $old->table(), $tablePrefix, 'error-code-ddl') as $statement) {
            $old->connection()->executeStatement($collation === null ? $statement : str_replace(ExactCollation::MYSQL_NOPAD, $collation, $statement));
        }
        $old->connection()->close();

        $new  = new UsageTestDatabase(true, $tablePrefix, $tableNamePrefix, $params, false, errorCode: true);
        $diff = (new SchemaTool($new->entityManager))->getUpdateSchemaSql([$new->entityManager->getClassMetadata(HttpLogEntry::class)]);
        $new->connection()->close();

        if ($platform === 'sqlite') {
            @unlink($file);
        } else {
            RollupTestPlatforms::dropTables($params);
        }

        self::assertSame([], $diff);
    }

    /**
     * 1.27: the documented `correlation_id` / `upstream_id` DDL (docs/UPGRADING.md, `correlation-ddl`) on a 1.26 table
     * leaves no schema diff once `correlation.columns` maps them.
     */
    #[Test]
    #[DataProvider('platforms')]
    public function documentedCorrelationDdlLeavesNoSchemaDiff(string $platform, string $source, string $prefixes): void
    {
        [$tablePrefix, $tableNamePrefix] = explode('|', $prefixes);
        $file                            = sys_get_temp_dir() . '/http-log-correlation-schema-' . bin2hex(random_bytes(6)) . '.sqlite';
        $params                          = ['driver' => 'pdo_sqlite', 'path' => $file];
        if ($platform !== 'sqlite') {
            $url = getenv($source);
            if (!is_string($url) || $url === '') {
                self::markTestSkipped($source . ' is not set.');
            }
            $params = (new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql']))->parse($url);
            RollupTestPlatforms::dropTables($params);
        }

        $old       = new UsageTestDatabase(true, $tablePrefix, $tableNamePrefix, $params);
        $collation = ExactCollation::forConnection($old->connection());
        foreach ($this->ddl($platform, $old->table(), $tablePrefix, 'correlation-ddl') as $statement) {
            $old->connection()->executeStatement($collation === null ? $statement : str_replace(ExactCollation::MYSQL_NOPAD, $collation, $statement));
        }
        $old->connection()->close();

        $new  = new UsageTestDatabase(true, $tablePrefix, $tableNamePrefix, $params, false, correlation: true);
        $diff = (new SchemaTool($new->entityManager))->getUpdateSchemaSql([$new->entityManager->getClassMetadata(HttpLogEntry::class)]);
        $new->connection()->close();

        if ($platform === 'sqlite') {
            @unlink($file);
        } else {
            RollupTestPlatforms::dropTables($params);
        }

        self::assertSame([], $diff);
    }

    /**
     * 1.30: the documented `feature` / `path_template` / `actor` DDL (docs/UPGRADING.md, `row-keys-ddl`) on a 1.29 table
     * leaves no schema diff once `row_keys.columns` maps them.
     */
    #[Test]
    #[DataProvider('platforms')]
    public function documentedRowKeysDdlLeavesNoSchemaDiff(string $platform, string $source, string $prefixes): void
    {
        [$tablePrefix, $tableNamePrefix] = explode('|', $prefixes);
        $file                            = sys_get_temp_dir() . '/http-log-row-keys-schema-' . bin2hex(random_bytes(6)) . '.sqlite';
        $params                          = ['driver' => 'pdo_sqlite', 'path' => $file];
        if ($platform !== 'sqlite') {
            $url = getenv($source);
            if (!is_string($url) || $url === '') {
                self::markTestSkipped($source . ' is not set.');
            }
            $params = (new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'pgsql' => 'pdo_pgsql']))->parse($url);
            RollupTestPlatforms::dropTables($params);
        }

        $old       = new UsageTestDatabase(true, $tablePrefix, $tableNamePrefix, $params);
        $collation = ExactCollation::forConnection($old->connection());
        foreach ($this->ddl($platform, $old->table(), $tablePrefix, 'row-keys-ddl') as $statement) {
            $old->connection()->executeStatement($collation === null ? $statement : str_replace(ExactCollation::MYSQL_NOPAD, $collation, $statement));
        }
        $old->connection()->close();

        $new  = new UsageTestDatabase(true, $tablePrefix, $tableNamePrefix, $params, false, rowKeys: true);
        $diff = (new SchemaTool($new->entityManager))->getUpdateSchemaSql([$new->entityManager->getClassMetadata(HttpLogEntry::class)]);
        $new->connection()->close();

        if ($platform === 'sqlite') {
            @unlink($file);
        } else {
            RollupTestPlatforms::dropTables($params);
        }

        self::assertSame([], $diff);
    }

    /**
     * Statements of the `<block>:<platform>` block (`hl1-ddl`, `error-code-ddl`) of docs/UPGRADING.md, renamed for the variant.
     *
     * @return list<string>
     */
    private function ddl(string $platform, string $table, string $tablePrefix, string $block = 'hl1-ddl'): array
    {
        $doc = (string) file_get_contents(dirname(__DIR__, 3) . '/docs/UPGRADING.md');
        if (preg_match('/<!-- ' . preg_quote($block, '/') . ':' . preg_quote($platform, '/') . ' -->\s*```sql\n(.*?)```/s', $doc, $match) !== 1) {
            throw new RuntimeException('No DDL block for ' . $platform);
        }
        $sql = str_replace('nowo_http_log_entry', $table, $match[1]);
        $sql = str_replace('INDEX idx_http_log_', 'INDEX ' . $tablePrefix . 'idx_http_log_', $sql);

        return array_values(array_filter(array_map(trim(...), explode(';', $sql)), static fn (string $s): bool => $s !== ''));
    }
}
