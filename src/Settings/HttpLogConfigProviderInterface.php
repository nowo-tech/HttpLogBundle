<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Settings;

use Nowo\HttpLogBundle\Controller\HttpLogAdminController;
use Nowo\HttpLogBundle\Service\PurgeHttpLogService;

/**
 * Source of the runtime settings of the bundle (1.28, REQ-RUNTIME-004): the admin list page size and the retention of
 * the web scope. The full list, env-only settings included, is {@see HttpLogSettings::SETTINGS}.
 *
 * {@see HttpLogAdminController} and {@see PurgeHttpLogService} ask the port on every use, never once when the
 * container is built, so a value changed in the database applies to the next request or purge without a cache clear
 * or a worker restart. The returned {@see HttpLogConfig} validates every value itself: an implementation is never
 * trusted.
 *
 * Default implementations: {@see ConfiguredHttpLogConfigProvider} (no override: the bundle configuration, the 1.27
 * behaviour) and, when the host sets `runtime_settings.source: instance_settings`,
 * {@see InstanceSettingsHttpLogConfigProvider} (the `http_log` Instance Settings section). A host serves the settings
 * from its own store by aliasing this interface to its service. An implementation must be worker-safe: do not memoize
 * across requests, or reset the memo with `kernel.reset`.
 */
interface HttpLogConfigProviderInterface
{
    /**
     * Effective settings for a use happening now.
     */
    public function current(): HttpLogConfig;
}
