<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Export;

use Nowo\HttpLogBundle\Export\ExportStoreInterface;
use Nowo\HttpLogBundle\Service\ExportFileStore;

use function bin2hex;
use function chmod;
use function clearstatcache;
use function glob;
use function is_dir;
use function is_file;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function time;
use function touch;
use function unlink;

final class ExportFileStoreContractTest extends ExportStoreContractTestCase
{
    private string $dir = '';

    protected function tearDown(): void
    {
        if ($this->dir !== '' && is_dir($this->dir)) {
            chmod($this->dir, 0o700);
            foreach (glob($this->dir . '/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->dir);
        }
    }

    protected function createStore(): ExportStoreInterface
    {
        $this->dir = sys_get_temp_dir() . '/http-log-contract-' . bin2hex(random_bytes(6));

        return new ExportFileStore($this->dir, 3600);
    }

    protected function age(ExportStoreInterface $store, string $name): void
    {
        foreach ([$name, $name . ExportFileStore::CHANNELS_SUFFIX] as $file) {
            if (is_file($this->dir . '/' . $file)) {
                touch($this->dir . '/' . $file, time() - 7200);
            }
        }
        clearstatcache(true);
    }
}
