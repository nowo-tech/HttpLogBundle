<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Support;

use LogicException;
use Nowo\InstanceSettingsBundle\Event\SettingsChangedEvent;
use Nowo\InstanceSettingsBundle\File\StoredSettingFile;
use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Throwable;

use function is_float;
use function is_int;
use function is_string;

/**
 * {@see InstanceSettingsInterface} that records every key read and can fail every read (REQ-RUNTIME-004 tests).
 */
final class RecordingInstanceSettings implements InstanceSettingsInterface
{
    /** @var list<string> */
    public array $keys = [];

    /** @var list<string> */
    public array $secretKeys = [];

    /**
     * @param array<string, bool|float|int|string|null> $values
     */
    public function __construct(
        public array $values = [],
        private readonly ?Throwable $failWith = null,
    ) {
    }

    public function get(string $key): bool|float|int|string|null
    {
        if ($this->failWith instanceof Throwable) {
            throw $this->failWith;
        }
        $this->keys[] = $key;

        return $this->values[$key] ?? null;
    }

    public function getString(string $key): ?string
    {
        $value = $this->get($key);

        return is_string($value) ? $value : null;
    }

    public function getInt(string $key): ?int
    {
        $value = $this->get($key);

        return is_int($value) ? $value : null;
    }

    public function getFloat(string $key): ?float
    {
        $value = $this->get($key);

        return is_int($value) || is_float($value) ? (float) $value : null;
    }

    public function getBool(string $key): bool
    {
        return $this->get($key) === true;
    }

    public function getSecret(string $key): ?string
    {
        $this->secretKeys[] = $key;

        return null;
    }

    public function hasSecret(string $key): bool
    {
        return false;
    }

    public function getFile(string $key): ?StoredSettingFile
    {
        return null;
    }

    public function isOverridden(string $key): bool
    {
        return false;
    }

    public function getSection(string $section): array
    {
        throw new LogicException('Not used.');
    }

    public function save(string $section, array $values, string $origin = SettingsChangedEvent::ORIGIN_API): array
    {
        throw new LogicException('Not used.');
    }
}
