<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Usage;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

use function array_values;
use function sprintf;

/**
 * A query on the per-call rows of the usage channels (HL-1 §11.1): named inbound channels, outbound, mailer; never
 * web rows. Immutable.
 */
final readonly class CallQuery
{
    /**
     * @param list<string> $channels
     * @param list<string> $providers
     * @param list<string> $credentialIds
     * @param list<string> $features
     */
    private function __construct(
        public UsageScope $scope,
        public array $channels = [],
        public array $providers = [],
        public ?string $credentialKind = null,
        public array $credentialIds = [],
        public ?DateTimeImmutable $from = null,
        public ?DateTimeImmutable $to = null,
        public ?int $statusClass = null,
        public ?string $errorKind = null,
        public ?string $errorCode = null,
        // 1.30 (row_keys.columns)
        public array $features = [],
        public ?string $actor = null,
    ) {
    }

    /** @throws InvalidArgumentException on an empty or invalid tenant key */
    public static function forTenant(string $tenantKey): self
    {
        return new self(UsageScope::forTenant($tenantKey));
    }

    public static function platform(): self
    {
        return new self(UsageScope::platform());
    }

    public function withChannels(string ...$channels): self
    {
        return new self($this->scope, array_values($channels), $this->providers, $this->credentialKind, $this->credentialIds, $this->from, $this->to, $this->statusClass, $this->errorKind, $this->errorCode, $this->features, $this->actor);
    }

    public function withProviders(string ...$providers): self
    {
        return new self($this->scope, $this->channels, array_values($providers), $this->credentialKind, $this->credentialIds, $this->from, $this->to, $this->statusClass, $this->errorKind, $this->errorCode, $this->features, $this->actor);
    }

    public function withCredential(string $kind, string ...$ids): self
    {
        return new self($this->scope, $this->channels, $this->providers, $kind, array_values($ids), $this->from, $this->to, $this->statusClass, $this->errorKind, $this->errorCode, $this->features, $this->actor);
    }

    /** Rows created at or after `$from` and before or at `$to` (stored wall-clock time, as the admin filters). */
    public function between(?DateTimeInterface $from, ?DateTimeInterface $to): self
    {
        return new self($this->scope, $this->channels, $this->providers, $this->credentialKind, $this->credentialIds, $from instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($from) : null, $to instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($to) : null, $this->statusClass, $this->errorKind, $this->errorCode, $this->features, $this->actor);
    }

    /**
     * @param int $class 1..5 (2 = 2xx…)
     *
     * @throws InvalidArgumentException outside 1..5
     */
    public function withStatusClass(int $class): self
    {
        if ($class < 1 || $class > 5) {
            throw new InvalidArgumentException(sprintf('Status class must be 1..5, got %d.', $class));
        }

        return new self($this->scope, $this->channels, $this->providers, $this->credentialKind, $this->credentialIds, $this->from, $this->to, $class, $this->errorKind, $this->errorCode, $this->features, $this->actor);
    }

    public function withErrorKind(string $errorKind): self
    {
        return new self($this->scope, $this->channels, $this->providers, $this->credentialKind, $this->credentialIds, $this->from, $this->to, $this->statusClass, $errorKind, $this->errorCode, $this->features, $this->actor);
    }

    /**
     * Only calls whose provider error code is exactly `$errorCode` (the value stored by `outbound.providers.<name>.error_code`).
     *
     * @throws InvalidArgumentException on a value the column cannot hold
     */
    public function withErrorCode(string $errorCode): self
    {
        if (UsageFieldGuard::errorCode($errorCode) !== $errorCode) {
            throw new InvalidArgumentException('Invalid error code.');
        }

        return new self($this->scope, $this->channels, $this->providers, $this->credentialKind, $this->credentialIds, $this->from, $this->to, $this->statusClass, $this->errorKind, $errorCode, $this->features, $this->actor);
    }

    /**
     * 1.30: only calls whose `feature` is one of `$features` (exact match).
     *
     * @throws InvalidArgumentException on a value the column cannot hold
     */
    public function withFeatures(string ...$features): self
    {
        foreach ($features as $feature) {
            if (UsageFieldGuard::feature($feature) !== $feature) {
                throw new InvalidArgumentException('Invalid feature.');
            }
        }

        return new self($this->scope, $this->channels, $this->providers, $this->credentialKind, $this->credentialIds, $this->from, $this->to, $this->statusClass, $this->errorKind, $this->errorCode, array_values($features), $this->actor);
    }

    /**
     * 1.30: only calls stored for this actor (user id, exact match). The tenant scope still applies.
     *
     * @throws InvalidArgumentException on a value the column cannot hold
     */
    public function withActor(int|string $actor): self
    {
        $value = UsageFieldGuard::actor($actor);
        if ($value === null) {
            throw new InvalidArgumentException('Invalid actor.');
        }

        return new self($this->scope, $this->channels, $this->providers, $this->credentialKind, $this->credentialIds, $this->from, $this->to, $this->statusClass, $this->errorKind, $this->errorCode, $this->features, $value);
    }
}
