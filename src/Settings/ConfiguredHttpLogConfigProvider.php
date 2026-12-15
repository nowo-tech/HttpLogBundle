<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Settings;

/**
 * {@see HttpLogConfigProviderInterface} that overrides nothing: every setting comes from the bundle configuration (and
 * the `%env()%` values in it), the 1.27 behaviour. The default unless the host opts in to
 * `runtime_settings.source: instance_settings` or aliases the port to its own provider.
 *
 * Immutable and stateless: worker-safe.
 */
final readonly class ConfiguredHttpLogConfigProvider implements HttpLogConfigProviderInterface
{
    private HttpLogConfig $config;

    public function __construct()
    {
        $this->config = new HttpLogConfig();
    }

    /**
     * No override.
     */
    public function current(): HttpLogConfig
    {
        return $this->config;
    }
}
