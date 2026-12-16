<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Export;

use Nowo\HttpLogBundle\Enum\ExportFormat;
use Nowo\HttpLogBundle\Export\ExportStoreInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

use function array_column;
use function fclose;
use function fwrite;
use function is_resource;
use function str_repeat;
use function stream_get_contents;

/**
 * What every {@see ExportStoreInterface} implementation keeps: the file store and the in-memory stand-in of an object
 * store run the same cases.
 */
abstract class ExportStoreContractTestCase extends TestCase
{
    abstract protected function createStore(): ExportStoreInterface;

    /** Makes a finished export older than the store's lifetime. */
    abstract protected function age(ExportStoreInterface $store, string $name): void;

    #[Test]
    public function aWrittenExportIsReadBackAsAStreamWithItsSize(): void
    {
        $store = $this->createStore();
        $name  = $store->reserve(ExportFormat::Csv);

        self::assertMatchesRegularExpression(ExportStoreInterface::NAME_PATTERN, $name);
        self::assertNull($store->openRead($name), 'reserved but not written: nothing to download');
        self::assertNull($store->size($name));

        $rows = $store->write($name, static function ($handle): int {
            fwrite($handle, "id\n1\n");

            return 1;
        });

        self::assertSame(1, $rows);
        self::assertSame(5, $store->size($name));
        $stream = $store->openRead($name);
        self::assertTrue(is_resource($stream));
        self::assertSame("id\n1\n", stream_get_contents($stream));
        fclose($stream);
    }

    #[Test]
    public function aWriterThatFailsPublishesNothing(): void
    {
        $store = $this->createStore();
        $name  = $store->reserve(ExportFormat::Json);

        try {
            $store->write($name, static function ($handle): int {
                fwrite($handle, '[');

                throw new RuntimeException('database gone');
            });
            self::fail('The failure must propagate.');
        } catch (RuntimeException $e) {
            self::assertSame('database gone', $e->getMessage());
        }

        self::assertNull($store->openRead($name));
        self::assertSame([], $store->ready(10));
    }

    #[Test]
    public function exportsAreVisibleOnlyToViewersAllowedEveryChannel(): void
    {
        $store      = $this->createStore();
        $open       = $this->finished($store, ExportFormat::Csv, null);
        $restricted = $this->finished($store, ExportFormat::Json, ['web', 'outbound', 'web']);

        self::assertCount(2, $store->ready(10));
        self::assertCount(2, $store->ready(10, null));
        self::assertSame([$restricted], array_column($store->ready(10, ['outbound', 'web', 'mailer']), 'name'), 'unrestricted export hidden from restricted viewers');
        self::assertSame([], $store->ready(10, ['web']));
        self::assertNull($store->openRead($open, ['web', 'outbound']));
        self::assertNull($store->size($restricted, ['web']));
        self::assertNotNull($store->size($restricted, ['outbound', 'web']));
        self::assertNotNull($store->size($open));
    }

    #[Test]
    public function readyListsNewestFirstWithTheLimit(): void
    {
        $store = $this->createStore();
        $a     = $this->finished($store, ExportFormat::Csv, null);
        $b     = $this->finished($store, ExportFormat::Json, null);

        $all = $store->ready(10);
        self::assertCount(2, $all);
        self::assertCount(1, $store->ready(1));
        self::assertEqualsCanonicalizing([$a, $b], array_column($all, 'name'));
        foreach ($all as $row) {
            self::assertSame(2, $row['size']);
            self::assertSame($row['name'] === $a ? ExportFormat::Csv : ExportFormat::Json, $row['format']);
        }
    }

    #[Test]
    public function invalidAndUnknownNamesAreNeverFoundOrDeleted(): void
    {
        $store = $this->createStore();

        $real = $this->finished($store, ExportFormat::Csv, null);
        foreach (['../etc/passwd', 'x.csv', str_repeat('c', 32) . '.csv', $real . "\n"] as $name) {
            self::assertNull($store->openRead($name));
            self::assertNull($store->size($name));
            self::assertFalse($store->delete($name));
        }
    }

    #[Test]
    public function deleteRemovesOneExportAndDeleteAllRemovesEveryOne(): void
    {
        $store = $this->createStore();
        $a     = $this->finished($store, ExportFormat::Csv, ['web']);
        $b     = $this->finished($store, ExportFormat::Json, null);
        $c     = $this->finished($store, ExportFormat::Csv, null);

        self::assertTrue($store->delete($a));
        self::assertFalse($store->delete($a), 'already gone');
        self::assertNull($store->openRead($a, ['web']));
        self::assertNotNull($store->size($b));

        self::assertSame(2, $store->deleteAll());
        self::assertNull($store->size($c));
        self::assertSame([], $store->ready(10));
        self::assertSame(0, $store->deleteAll());
    }

    #[Test]
    public function expiredExportsAreNotOfferedAndArePurged(): void
    {
        $store = $this->createStore();
        $old   = $this->finished($store, ExportFormat::Csv, null);
        $fresh = $this->finished($store, ExportFormat::Json, null);
        $this->age($store, $old);

        self::assertNull($store->openRead($old));
        self::assertSame([$fresh], array_column($store->ready(10), 'name'));
        self::assertSame(1, $store->purgeExpired());
        self::assertSame(0, $store->purgeExpired());
        self::assertNotNull($store->size($fresh));
    }

    /** @param list<string>|null $channels */
    protected function finished(ExportStoreInterface $store, ExportFormat $format, ?array $channels): string
    {
        $name = $store->reserve($format, $channels);
        $store->write($name, static function ($handle): int {
            fwrite($handle, '[]');

            return 0;
        });

        return $name;
    }
}
