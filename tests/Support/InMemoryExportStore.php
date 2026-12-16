<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Support;

use DateTimeImmutable;
use Nowo\HttpLogBundle\Enum\ExportFormat;
use Nowo\HttpLogBundle\Export\ExportStoreInterface;
use RuntimeException;
use Throwable;

use function array_diff;
use function array_slice;
use function array_unique;
use function array_values;
use function bin2hex;
use function count;
use function fclose;
use function fopen;
use function fseek;
use function fwrite;
use function preg_match;
use function random_bytes;
use function rewind;
use function stream_get_contents;
use function strlen;
use function substr;
use function usort;

/**
 * Object-store stand-in: the bytes live in a map, as a host adapter would keep them in a bucket (upload on write,
 * a fresh stream on every read).
 */
class InMemoryExportStore implements ExportStoreInterface
{
    /** @var array<string, array{bytes: string, channels: list<string>|null, createdAt: int, done: bool}> */
    public array $objects = [];

    /** Test hook: what size() answers (false = null, an int = that value); null = the real size. */
    public int|false|null $sizeOverride = null;

    public int $deleteAllCalls = 0;

    public function __construct(private readonly int $ttl = 86400, public int $now = 1_000_000)
    {
    }

    public function reserve(ExportFormat $format, ?array $channels = null): string
    {
        $name                 = bin2hex(random_bytes(16)) . '.' . $format->value;
        $this->objects[$name] = ['bytes' => '', 'channels' => $channels === null ? null : array_values(array_unique($channels)), 'createdAt' => $this->now, 'done' => false];

        return $name;
    }

    public function write(string $name, callable $writer): int
    {
        if (!isset($this->objects[$name])) {
            throw new RuntimeException('Unknown export.');
        }
        $handle = fopen('php://temp', 'r+');
        try {
            $rows = $writer($handle);
        } catch (Throwable $e) {
            fclose($handle);

            throw $e;
        }
        rewind($handle);
        $this->objects[$name]['bytes']     = (string) stream_get_contents($handle);
        $this->objects[$name]['done']      = true;
        $this->objects[$name]['createdAt'] = $this->now;
        fclose($handle);

        return $rows;
    }

    public function openRead(string $name, ?array $viewerChannels = null)
    {
        if (!$this->visible($name, $viewerChannels)) {
            return null;
        }
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $this->objects[$name]['bytes']);
        fseek($handle, 0);

        return $handle;
    }

    public function size(string $name, ?array $viewerChannels = null): ?int
    {
        if (!$this->visible($name, $viewerChannels)) {
            return null;
        }

        return match ($this->sizeOverride) {
            null    => strlen($this->objects[$name]['bytes']),
            false   => null,
            default => $this->sizeOverride,
        };
    }

    public function ready(int $limit = 3, ?array $viewerChannels = null): array
    {
        $out = [];
        foreach ($this->objects as $name => $object) {
            if ($this->visible($name, $viewerChannels)) {
                $out[] = ['name' => $name, 'format' => ExportFormat::from(substr($name, 33)), 'size' => strlen($object['bytes']), 'createdAt' => new DateTimeImmutable('@' . $object['createdAt'])];
            }
        }
        usort($out, static fn (array $a, array $b): int => $b['createdAt'] <=> $a['createdAt']);

        return array_slice($out, 0, $limit);
    }

    public function delete(string $name): bool
    {
        $existed = isset($this->objects[$name]);
        unset($this->objects[$name]);

        return $existed;
    }

    public function deleteAll(): int
    {
        ++$this->deleteAllCalls;
        $count         = count($this->objects);
        $this->objects = [];

        return $count;
    }

    public function purgeExpired(): int
    {
        $deleted = 0;
        foreach ($this->objects as $name => $object) {
            if ($this->now > $object['createdAt'] + $this->ttl) {
                unset($this->objects[$name]);
                ++$deleted;
            }
        }

        return $deleted;
    }

    /** @param list<string>|null $viewerChannels */
    private function visible(string $name, ?array $viewerChannels): bool
    {
        if (preg_match(self::NAME_PATTERN, $name) !== 1 || !isset($this->objects[$name])) {
            return false;
        }
        $object = $this->objects[$name];
        if (!$object['done'] || $this->now > $object['createdAt'] + $this->ttl) {
            return false;
        }

        return $viewerChannels === null || ($object['channels'] !== null && array_diff($object['channels'], $viewerChannels) === []);
    }
}
