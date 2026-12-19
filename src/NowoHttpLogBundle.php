<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle;

use Nowo\HttpLogBundle\DependencyInjection\Compiler\ActorEraserPass;
use Nowo\HttpLogBundle\DependencyInjection\Compiler\CsrfProtectionPass;
use Nowo\HttpLogBundle\DependencyInjection\Compiler\DeprecatedRequestContextResolverPass;
use Nowo\HttpLogBundle\DependencyInjection\Compiler\HttpLogCommitTrackingPass;
use Nowo\HttpLogBundle\DependencyInjection\Compiler\HttpLogEntityManagerPass;
use Nowo\HttpLogBundle\DependencyInjection\Compiler\OutboundHttpClientPass;
use Nowo\HttpLogBundle\DependencyInjection\Compiler\TwigPathsPass;
use Nowo\HttpLogBundle\DependencyInjection\NowoHttpLogExtension;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class NowoHttpLogBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new TwigPathsPass());
        $container->addCompilerPass(new CsrfProtectionPass());
        $container->addCompilerPass(new OutboundHttpClientPass());
        $container->addCompilerPass(new DeprecatedRequestContextResolverPass());
        // 1.22 (REQ-RUNTIME-003): scope the commit-tracking middleware before DoctrineBundle's MiddlewaresPass (priority 0).
        $container->addCompilerPass(new HttpLogCommitTrackingPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 5);
        // 1.24 (DDD host): doctrine.entity_manager must be the only manager that maps the entries.
        $container->addCompilerPass(new HttpLogEntityManagerPass());
        // 1.30: a host eraser must erase actors while the actor column is mapped (after decorators are resolved).
        $container->addCompilerPass(new ActorEraserPass(), PassConfig::TYPE_BEFORE_REMOVING);
    }

    public function getContainerExtension(): ExtensionInterface
    {
        if (!$this->extension instanceof ExtensionInterface) {
            // @igor-ignore - Symfony bundle extension lazy-init at boot; not request state
            $this->extension = new NowoHttpLogExtension();
        }

        return $this->extension;
    }
}
