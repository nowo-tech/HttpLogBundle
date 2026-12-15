<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Support;

use Nowo\HttpLogBundle\Settings\HttpLogConfig;
use Nowo\HttpLogBundle\Settings\HttpLogConfigProviderInterface;

/**
 * Host-style provider whose value changes while the container stays alive (REQ-RUNTIME-004 worker tests).
 */
final class MutableHttpLogConfigProvider implements HttpLogConfigProviderInterface
{
    public function __construct(
        public HttpLogConfig $config = new HttpLogConfig(),
    ) {
    }

    public function current(): HttpLogConfig
    {
        return $this->config;
    }
}
