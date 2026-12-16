<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\DependencyInjection;

use Nowo\HttpLogBundle\DependencyInjection\Configuration;
use Nowo\HttpLogBundle\DependencyInjection\NowoHttpLogExtension;
use Nowo\HttpLogBundle\Export\ExportStoreInterface;
use Nowo\HttpLogBundle\Service\ExportFileStore;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * 1.29: the export storage port defaults to the private directory; `export.store` or an alias of the host replaces it.
 */
final class ExportStoreExtensionTest extends TestCase
{
    #[Test]
    public function theDefaultIsTheFileStoreWithTheSameArguments(): void
    {
        $container = $this->load([]);

        self::assertSame(ExportFileStore::class, (string) $container->getAlias(ExportStoreInterface::class));
        self::assertSame('%nowo_http_log.export.directory%', $container->getDefinition(ExportFileStore::class)->getArgument('$directory'));
        self::assertSame('%kernel.project_dir%/var/http-log/exports', $container->getParameter('nowo_http_log.export.directory'));
    }

    #[Test]
    public function aConfiguredStoreReplacesTheFileStore(): void
    {
        $container = $this->load(['export' => ['store' => 'app.export_store']]);

        self::assertSame('app.export_store', (string) $container->getAlias(ExportStoreInterface::class));
    }

    #[Test]
    public function theStoreIdMustBeANonEmptyString(): void
    {
        self::assertNull((new Processor())->processConfiguration(new Configuration(), [[]])['export']['store']);

        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['export' => ['store' => '']]]);
    }

    /** @param array<string, mixed> $config */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.project_dir', '/app');
        (new NowoHttpLogExtension())->load([['security' => ['allow_unauthenticated' => true]] + $config], $container);

        return $container;
    }
}
