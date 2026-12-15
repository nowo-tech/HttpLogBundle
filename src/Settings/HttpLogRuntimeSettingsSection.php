<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Settings;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Symfony\Component\Validator\Constraints\Range;

/**
 * The `http_log` Instance Settings section (1.28, REQ-RUNTIME-004): the runtime settings of {@see HttpLogSettings}
 * that may come from the database. Registered only with `runtime_settings.source: instance_settings`. A field left
 * empty keeps the bundle configuration ({@see InstanceSettingsHttpLogConfigProvider}). The constraints match the clamp
 * of {@see HttpLogConfig}.
 */
final class HttpLogRuntimeSettingsSection extends AbstractSettingsSection
{
    /**
     * `http_log`.
     */
    public function getName(): string
    {
        return HttpLogSettings::SECTION;
    }

    /**
     * Title key.
     */
    public function getLabel(): string
    {
        return 'settings.http_log.label';
    }

    /**
     * `NowoHttpLogBundle`.
     */
    public function getTranslationDomain(): string
    {
        return 'NowoHttpLogBundle';
    }

    /**
     * Intro key.
     */
    public function getIntro(): string
    {
        return 'settings.http_log.intro';
    }

    /**
     * UiKit icon.
     */
    public function getIcon(): string
    {
        return 'tabler:file-search';
    }

    /**
     * Fields in form order.
     *
     * @return iterable<SettingField>
     */
    public function getFields(): iterable
    {
        yield SettingField::int(HttpLogSettings::PAGE_SIZE, null, 'settings.http_log.page_size', constraints: [new Range(min: HttpLogConfig::MIN_PAGE_SIZE, max: HttpLogConfig::MAX_PAGE_SIZE)]);
        yield SettingField::int(HttpLogSettings::RETENTION_DAYS, null, 'settings.http_log.retention_days', constraints: [new Range(min: HttpLogConfig::MIN_RETENTION_DAYS, max: HttpLogConfig::MAX_RETENTION_DAYS)]);
    }
}
