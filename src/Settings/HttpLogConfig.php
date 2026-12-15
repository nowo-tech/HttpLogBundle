<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Settings;

use function is_int;
use function max;
use function min;

/**
 * Effective runtime settings of the bundle (1.28, REQ-RUNTIME-004). Immutable; validates every value it gets, so a
 * provider is never trusted.
 *
 * - `pageSize`: an override of `web_ui.page_size`, clamped to {@see self::MIN_PAGE_SIZE}..{@see self::MAX_PAGE_SIZE}.
 *   Null (also for a value that is not an integer) means "no override".
 * - `retentionDays`: a stored retention of the `web` scope (`retention.days`), clamped to
 *   {@see self::MIN_RETENTION_DAYS}..{@see self::MAX_RETENTION_DAYS}. It is only ever a floor, see
 *   {@see self::effectiveRetentionDays()}: it can keep rows longer than the configuration, never delete them sooner.
 */
final readonly class HttpLogConfig
{
    public const MIN_PAGE_SIZE = 1;

    /** An admin list longer than this is a scan, not a page. */
    public const MAX_PAGE_SIZE = 200;

    public const MIN_RETENTION_DAYS = 1;

    /** Ten years. */
    public const MAX_RETENTION_DAYS = 3650;

    /** Rows of the admin list page replacing `web_ui.page_size`; null = no override. */
    public ?int $pageSize;

    /** Days the `web` rows are kept at least; null = no override. */
    public ?int $retentionDays;

    /**
     * @param mixed $pageSize `page_size`
     * @param mixed $retentionDays `retention_days`
     */
    public function __construct(mixed $pageSize = null, mixed $retentionDays = null)
    {
        $this->pageSize      = is_int($pageSize) ? max(self::MIN_PAGE_SIZE, min(self::MAX_PAGE_SIZE, $pageSize)) : null;
        $this->retentionDays = is_int($retentionDays) ? max(self::MIN_RETENTION_DAYS, min(self::MAX_RETENTION_DAYS, $retentionDays)) : null;
    }

    /**
     * Page size to use: the stored one, else the configured one.
     */
    public function effectivePageSize(int $configured): int
    {
        return $this->pageSize ?? $configured;
    }

    /**
     * Retention of the `web` scope: `max(stored, configured)`. A stored value can only lengthen the retention. A
     * configuration of null keeps the rows forever (no purge), and no stored value can switch a purge on.
     */
    public function effectiveRetentionDays(?int $configured): ?int
    {
        if ($configured === null) {
            return null;
        }

        return $this->retentionDays === null ? $configured : max($configured, $this->retentionDays);
    }
}
