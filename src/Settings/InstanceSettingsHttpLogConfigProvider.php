<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Settings;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * {@see HttpLogConfigProviderInterface} over the `http_log` Instance Settings section
 * ({@see HttpLogRuntimeSettingsSection}); a field left empty, or holding a value {@see HttpLogConfig} cannot use, means
 * "no override": the bundle configuration applies. Selected with `runtime_settings.source: instance_settings`.
 *
 * Only the runtime keys of {@see HttpLogSettings::runtimeKeys()} are read: an env-only setting is never taken from the
 * database.
 *
 * Reads the store on every call and keeps nothing (Instance Settings memoizes per request and clears its memo when a
 * section is saved), so a saved value applies to the next call, in FPM and in worker mode. A store that cannot be read
 * never breaks a page or a purge: the bundle configuration applies and a warning without any value is logged.
 */
final readonly class InstanceSettingsHttpLogConfigProvider implements HttpLogConfigProviderInterface
{
    /**
     * @param InstanceSettingsInterface $settings Instance Settings (the `http_log` section)
     * @param LoggerInterface|null $logger warnings without any stored value
     */
    public function __construct(
        private InstanceSettingsInterface $settings,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Stored values over the bundle configuration.
     */
    public function current(): HttpLogConfig
    {
        try {
            return new HttpLogConfig(
                $this->settings->getInt(HttpLogSettings::SECTION . '.' . HttpLogSettings::PAGE_SIZE),
                $this->settings->getInt(HttpLogSettings::SECTION . '.' . HttpLogSettings::RETENTION_DAYS),
            );
        } catch (Throwable $e) {
            // The exception class only: a store error message is not needed and could quote a value.
            $this->logger?->warning('HTTP Log settings could not be read from the instance settings ({exception_class}); using the bundle configuration.', ['exception_class' => $e::class]);

            return new HttpLogConfig();
        }
    }
}
