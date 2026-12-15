<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Tests\Unit\Settings;

use DateTimeImmutable;
use Nowo\HttpLogBundle\Controller\HttpLogAdminController;
use Nowo\HttpLogBundle\DependencyInjection\Configuration;
use Nowo\HttpLogBundle\DependencyInjection\NowoHttpLogExtension;
use Nowo\HttpLogBundle\Repository\HttpLogEntryRepository;
use Nowo\HttpLogBundle\Service\PurgeHttpLogService;
use Nowo\HttpLogBundle\Settings\ConfiguredHttpLogConfigProvider;
use Nowo\HttpLogBundle\Settings\HttpLogConfig;
use Nowo\HttpLogBundle\Settings\HttpLogConfigProviderInterface;
use Nowo\HttpLogBundle\Settings\HttpLogRuntimeSettingsSection;
use Nowo\HttpLogBundle\Settings\HttpLogSettings;
use Nowo\HttpLogBundle\Settings\InstanceSettingsHttpLogConfigProvider;
use Nowo\HttpLogBundle\Tests\Support\MutableHttpLogConfigProvider;
use Nowo\HttpLogBundle\Tests\Support\RecordingInstanceSettings;
use Nowo\InstanceSettingsBundle\NowoInstanceSettingsBundle;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\Definition\PrototypedArrayNode;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Validator\Constraints\Range;

use function array_filter;
use function array_keys;
use function array_map;
use function array_pop;
use function array_values;
use function iterator_to_array;
use function json_encode;
use function sort;

use const JSON_THROW_ON_ERROR;

/**
 * REQ-RUNTIME-004 (1.28): the settings port, its value object, the declared settings, the Instance Settings provider and
 * section, and the two consumers (admin page size, web retention).
 */
#[CoversClass(HttpLogConfig::class)]
#[CoversClass(ConfiguredHttpLogConfigProvider::class)]
#[CoversClass(InstanceSettingsHttpLogConfigProvider::class)]
#[CoversClass(HttpLogRuntimeSettingsSection::class)]
#[CoversClass(HttpLogSettings::class)]
#[CoversClass(NowoHttpLogExtension::class)]
#[CoversClass(PurgeHttpLogService::class)]
final class RuntimeSettingsTest extends TestCase
{
    public function testNoOverrideByDefault(): void
    {
        $config = (new ConfiguredHttpLogConfigProvider())->current();
        self::assertNull($config->pageSize);
        self::assertNull($config->retentionDays);
        self::assertSame(50, $config->effectivePageSize(50));
        self::assertSame(30, $config->effectiveRetentionDays(30));
    }

    public function testEveryValueIsValidated(): void
    {
        self::assertSame(60, (new HttpLogConfig(60))->pageSize);
        self::assertSame(HttpLogConfig::MIN_PAGE_SIZE, (new HttpLogConfig(0))->pageSize);
        self::assertSame(HttpLogConfig::MAX_PAGE_SIZE, (new HttpLogConfig(10_000))->pageSize);
        self::assertSame(HttpLogConfig::MIN_RETENTION_DAYS, (new HttpLogConfig(null, -4))->retentionDays);
        self::assertSame(HttpLogConfig::MAX_RETENTION_DAYS, (new HttpLogConfig(null, 99_999))->retentionDays);
        foreach (['60', 60.5, true, [], null, ''] as $notAnInteger) {
            self::assertNull((new HttpLogConfig($notAnInteger, $notAnInteger))->pageSize);
            self::assertNull((new HttpLogConfig($notAnInteger, $notAnInteger))->retentionDays);
        }
    }

    public function testStoredRetentionIsOnlyAFloor(): void
    {
        // Longer than configured: applies. Shorter: the configured value stays (it never deletes sooner).
        self::assertSame(90, (new HttpLogConfig(null, 90))->effectiveRetentionDays(30));
        self::assertSame(30, (new HttpLogConfig(null, 7))->effectiveRetentionDays(30));
        // Null (keep forever) is never overridden: a stored value cannot switch a purge on.
        self::assertNull((new HttpLogConfig(null, 7))->effectiveRetentionDays(null));
        self::assertSame(20, (new HttpLogConfig(20))->effectivePageSize(50));
    }

    public function testInstanceSettingsProviderReadsTheStoreOnEveryCall(): void
    {
        $settings = new RecordingInstanceSettings();
        $provider = new InstanceSettingsHttpLogConfigProvider($settings);

        self::assertNull($provider->current()->pageSize, 'an empty field means no override');

        $settings->values = ['http_log.page_size' => 90, 'http_log.retention_days' => 120];
        self::assertSame(90, $provider->current()->pageSize);
        self::assertSame(120, $provider->current()->retentionDays);

        $settings->values = ['http_log.page_size' => 99_999_999, 'http_log.retention_days' => 'long'];
        self::assertSame(HttpLogConfig::MAX_PAGE_SIZE, $provider->current()->pageSize);
        self::assertNull($provider->current()->retentionDays);
    }

    public function testOnlyRuntimeKeysAreRead(): void
    {
        $settings = new RecordingInstanceSettings(['http_log.retention.purge_batch_size' => 1, 'http_log.security.allow_unauthenticated' => true]);
        (new InstanceSettingsHttpLogConfigProvider($settings))->current();

        self::assertSame(array_map(static fn (string $key): string => 'http_log.' . $key, HttpLogSettings::runtimeKeys()), $settings->keys);
        self::assertSame([], $settings->secretKeys);
    }

    public function testAStoreThatCannotBeReadFallsBackAndLogsTheClassOnly(): void
    {
        $logger = new class extends AbstractLogger {
            /** @var list<array{mixed, string|Stringable, array<mixed>}> */
            public array $records = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, $message, $context];
            }
        };
        $settings = new RecordingInstanceSettings([], new RuntimeException('detail that must not leak'));

        self::assertNull((new InstanceSettingsHttpLogConfigProvider($settings, $logger))->current()->pageSize);
        self::assertSame(['exception_class' => RuntimeException::class], $logger->records[0][2]);
        self::assertStringNotContainsString('must not leak', json_encode($logger->records, JSON_THROW_ON_ERROR));

        // No logger: still falls back.
        self::assertNull((new InstanceSettingsHttpLogConfigProvider($settings))->current()->retentionDays);
    }

    public function testDeclaredSettingsAndRuntimeKeys(): void
    {
        self::assertSame(HttpLogSettings::SETTINGS, HttpLogSettings::settings());
        self::assertSame(['page_size', 'retention_days'], HttpLogSettings::runtimeKeys());
        self::assertSame([], $this->keysWhere('secret', true));
        self::assertSame(['page_size', 'retention_days'], $this->keysWhere('env_only', false));

        // Rule 6: security controls, limits and the retention of the other scopes stay env-only.
        $envOnly = $this->keysWhere('env_only', true);
        foreach (['security.allow_unauthenticated', 'security.access_roles', 'retention.purge_batch_size', 'capture.max_body_bytes', 'redaction.headers', 'outbound.retention_days', 'channels.*.retention_days', 'runtime_settings.source'] as $key) {
            self::assertContains($key, $envOnly);
        }
    }

    public function testDeclaredSettingsAreEveryConfigurationKey(): void
    {
        $tree     = (new Configuration())->getConfigTreeBuilder()->buildTree();
        $leaves   = $this->leaves($tree);
        $declared = array_map(static fn (array $setting): string => $setting['config'], array_values(HttpLogSettings::SETTINGS));

        sort($leaves);
        sort($declared);
        self::assertSame($leaves, $declared, 'docs/CONFIGURATION.md and HttpLogSettings::SETTINGS list every configuration key');
    }

    public function testSectionDeclaresTheRuntimeFieldsOnly(): void
    {
        $section = new HttpLogRuntimeSettingsSection();
        self::assertSame('http_log', $section->getName());
        self::assertSame('NowoHttpLogBundle', $section->getTranslationDomain());
        self::assertSame('settings.http_log.label', $section->getLabel());
        self::assertSame('settings.http_log.intro', $section->getIntro());
        self::assertSame('tabler:file-search', $section->getIcon());

        $fields = iterator_to_array($section->getFields(), false);
        self::assertSame(HttpLogSettings::runtimeKeys(), array_map(static fn (SettingField $field): string => $field->name, $fields));
        $ranges = array_map(static fn (SettingField $field): Range => array_values(array_filter($field->constraints, static fn (mixed $constraint): bool => $constraint instanceof Range))[0], $fields);
        self::assertSame([HttpLogConfig::MIN_PAGE_SIZE, HttpLogConfig::MAX_PAGE_SIZE], [$ranges[0]->min, $ranges[0]->max]);
        self::assertSame([HttpLogConfig::MIN_RETENTION_DAYS, HttpLogConfig::MAX_RETENTION_DAYS], [$ranges[1]->min, $ranges[1]->max]);
    }

    public function testExtensionDefaultsToTheConfiguredProvider(): void
    {
        $container = $this->loaded([]);

        self::assertSame(ConfiguredHttpLogConfigProvider::class, (string) $container->getAlias(HttpLogConfigProviderInterface::class));
        self::assertTrue($container->getAlias(HttpLogConfigProviderInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(HttpLogRuntimeSettingsSection::class));
        self::assertFalse($container->hasDefinition(InstanceSettingsHttpLogConfigProvider::class));

        foreach ([PurgeHttpLogService::class, HttpLogAdminController::class] as $consumer) {
            $argument = $container->getDefinition($consumer)->getArgument('$settings');
            self::assertInstanceOf(Reference::class, $argument);
            self::assertSame(HttpLogConfigProviderInterface::class, (string) $argument);
        }
    }

    public function testExtensionRegistersTheInstanceSettingsProviderAndSectionOnOptIn(): void
    {
        $container = $this->loaded(['runtime_settings' => ['source' => 'instance_settings']]);

        self::assertSame(InstanceSettingsHttpLogConfigProvider::class, (string) $container->getAlias(HttpLogConfigProviderInterface::class));
        self::assertTrue($container->getDefinition(HttpLogRuntimeSettingsSection::class)->hasTag(NowoInstanceSettingsBundle::SECTION_TAG));
        self::assertTrue($container->hasDefinition(ConfiguredHttpLogConfigProvider::class));
    }

    public function testOptInWithoutInstanceSettingsFailsTheBuild(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('nowo-tech/instance-settings-bundle is not installed');
        (new NowoHttpLogExtension(NowoHttpLogExtension::REQUIRED_SYMBOLS, 'App\\Missing\\InstanceSettingsInterface'))
            ->load([['security' => ['allow_unauthenticated' => true], 'runtime_settings' => ['source' => 'instance_settings']]], new ContainerBuilder());
    }

    public function testUnknownSourceIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['runtime_settings' => ['source' => 'database']]]);
    }

    public function testThePurgeAsksThePortOnEveryCallWithoutARebuild(): void
    {
        $cutoffs    = [];
        $repository = $this->createMock(HttpLogEntryRepository::class);
        $repository->method('deleteOlderThan')->willReturnCallback(static function (DateTimeImmutable $before) use (&$cutoffs): int {
            $cutoffs[] = $before->format('Y-m-d');

            return 0;
        });
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-15T12:00:00+00:00'));
        $provider = new MutableHttpLogConfigProvider();
        $service  = new PurgeHttpLogService($repository, $clock, ['days' => 30], [], null, $provider);

        $service->purgeByRetention();
        // A longer stored retention applies to the next purge of the same, still-alive service.
        $provider->config = new HttpLogConfig(null, 90);
        $service->purgeByRetention();
        // A shorter one never deletes sooner than the configuration.
        $provider->config = new HttpLogConfig(null, 7);
        $service->purgeByRetention();

        self::assertSame(['2026-11-15', '2026-09-16', '2026-11-15'], $cutoffs);
    }

    public function testStoredRetentionNeverSwitchesAPurgeOn(): void
    {
        $repository = $this->createMock(HttpLogEntryRepository::class);
        $repository->expects(self::never())->method('deleteOlderThan');
        $service = new PurgeHttpLogService($repository, $this->createMock(ClockInterface::class), ['days' => null], [], null, new MutableHttpLogConfigProvider(new HttpLogConfig(null, 30)));

        self::assertSame(0, $service->purgeByRetention());
    }

    public function testTheWebScopeOfAChannelRunUsesTheFloorAndOtherScopesDoNot(): void
    {
        $scopes     = [];
        $repository = $this->createMock(HttpLogEntryRepository::class);
        $repository->method('deleteOlderThan')->willReturnCallback(static function (DateTimeImmutable $before, int $batch, ?string $scope = null) use (&$scopes): int {
            $scopes[$scope ?? 'none'] = $before->format('Y-m-d');

            return 0;
        });
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new DateTimeImmutable('2026-12-15T12:00:00+00:00'));
        $service = new PurgeHttpLogService($repository, $clock, ['days' => 30], ['outbound' => 10], null, new MutableHttpLogConfigProvider(new HttpLogConfig(null, 100)));

        $service->purgeByRetention();

        self::assertSame('2026-09-06', $scopes['web']);
        self::assertSame('2026-12-05', $scopes['outbound'], 'a channel retention is env-only');
    }

    /**
     * @return list<string>
     */
    private function keysWhere(string $flag, bool $value): array
    {
        return array_keys(array_filter(HttpLogSettings::settings(), static fn (array $setting): bool => $setting[$flag] === $value));
    }

    /**
     * @return list<string>
     */
    private function leaves(NodeInterface $root): array
    {
        $leaves = [];
        $stack  = [[$root, '']];
        while ($stack !== []) {
            [$node, $path] = array_pop($stack);
            if ($node instanceof PrototypedArrayNode && $node->getPrototype() instanceof ArrayNode) {
                $stack[] = [$node->getPrototype(), $path . '.*'];
            } elseif ($node instanceof ArrayNode && !$node instanceof PrototypedArrayNode) {
                foreach ($node->getChildren() as $name => $child) {
                    $stack[] = [$child, $path === '' ? $name : $path . '.' . $name];
                }
            } else {
                $leaves[] = $path;
            }
        }

        return $leaves;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function loaded(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new NowoHttpLogExtension())->load([['security' => ['allow_unauthenticated' => true]] + $config], $container);

        return $container;
    }
}
