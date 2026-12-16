<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Export;

use Nowo\HttpLogBundle\Enum\ExportFormat;
use Nowo\HttpLogBundle\Export\ExportStoreInterface;
use Nowo\HttpLogBundle\Tests\Support\InMemoryExportStore;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

final class InMemoryExportStoreTest extends ExportStoreContractTestCase
{
    protected function createStore(): ExportStoreInterface
    {
        return new InMemoryExportStore();
    }

    protected function age(ExportStoreInterface $store, string $name): void
    {
        $store->objects[$name]['createdAt'] -= 86401;
    }

    #[Test]
    public function writingAnUnknownNameFails(): void
    {
        $this->expectException(RuntimeException::class);
        (new InMemoryExportStore())->write(str_repeat('a', 32) . '.csv', static fn (): int => 0);
    }

    #[Test]
    public function theClockDecidesExpiry(): void
    {
        $store = new InMemoryExportStore(60, 1000);
        $name  = $this->finished($store, ExportFormat::Csv, null);
        $store->now += 61;

        self::assertNull($store->size($name));
        self::assertSame(1, $store->purgeExpired());
    }
}
