<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Context;

use Nowo\HttpLogBundle\Usage\UsageFieldGuard;
use Stringable;

use function is_array;

/**
 * 1.30 (HL-2): the optional keys a host gives a usage row, stored with `row_keys.columns: true`.
 *
 * - `feature`: a short label of the host feature that made or served the call (`tasks.sync`), for grouping;
 * - `pathTemplate`: the host's own template of the path (`/api/v1/boards/{id}`), never the raw path (ids, UUIDs,
 *   hashes, a query string or a fragment fail the rule);
 * - `actor`: the id of the user the call was made for or by (row id or UUID). Personal data: stored only on a channel
 *   that opts in (`outbound.actor`, `channels.<name>.actor`), erased and exported with the GDPR ports.
 *
 * Every value goes through {@see UsageFieldGuard} here: an invalid one is dropped (null), never truncated.
 *
 * ```php
 * $rowKeys->runWithRowKeys(new HttpLogRowKeys(feature: 'tasks.sync', actor: $user->getId()), fn () => $sync->pull($board));
 * $client->request('GET', $url, ['extra' => ['nowo_http_log' => ['feature' => 'tasks.sync', 'path_template' => '/boards/{id}']]]);
 * ```
 */
final readonly class HttpLogRowKeys
{
    public ?string $feature;

    public ?string $pathTemplate;

    public ?string $actor;

    public function __construct(
        ?string $feature = null,
        ?string $pathTemplate = null,
        int|string|Stringable|null $actor = null,
    ) {
        $this->feature      = UsageFieldGuard::feature($feature);
        $this->pathTemplate = UsageFieldGuard::pathTemplate($pathTemplate);
        $this->actor        = UsageFieldGuard::actor($actor);
    }

    /**
     * The keys of a per-call option (`extra.nowo_http_log` of an outbound request): `feature`, `path_template`,
     * `actor`. Any other type or value is dropped.
     */
    public static function fromOption(mixed $option): self
    {
        if (!is_array($option)) {
            return new self();
        }

        return new self(
            UsageFieldGuard::feature($option['feature'] ?? null),
            UsageFieldGuard::pathTemplate($option['path_template'] ?? null),
            UsageFieldGuard::actor($option['actor'] ?? null),
        );
    }

    /** These keys, each falling back to `$base`'s when null (an inner scope or a per-call option wins). */
    public function over(?self $base): self
    {
        if (!$base instanceof self) {
            return $this;
        }

        return new self($this->feature ?? $base->feature, $this->pathTemplate ?? $base->pathTemplate, $this->actor ?? $base->actor);
    }

    /** 1.31: these keys without the actor; null when nothing is left. */
    public function withoutActor(): ?self
    {
        if ($this->feature === null && $this->pathTemplate === null) {
            return null;
        }

        return new self($this->feature, $this->pathTemplate);
    }

    public function isEmpty(): bool
    {
        return $this->feature === null && $this->pathTemplate === null && $this->actor === null;
    }
}
