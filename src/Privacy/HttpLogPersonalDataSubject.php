<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Privacy;

use InvalidArgumentException;

use function mb_strlen;
use function sprintf;
use function str_contains;

/**
 * Whose HTTP log entries are erased or exported: an authenticated user identifier, a client IP address or (1.30) an
 * actor (the user id a host stores on usage rows with `row_keys.columns` and an opted-in channel), compared exactly as
 * logged (no trimming, no case folding, no IP normalisation).
 *
 * A client IP may be shared (NAT, carrier-grade NAT, offices): erasing or exporting by IP reaches every person behind
 * it. The UserKit bridge only uses user identifiers.
 */
final readonly class HttpLogPersonalDataSubject
{
    /** Entries whose `user_identifier` column holds the value. */
    public const TYPE_USER_IDENTIFIER = 'user_identifier';

    /** Entries whose `client_ip` column holds the value. */
    public const TYPE_CLIENT_IP = 'client_ip';

    /** 1.30: usage rows whose `actor` column holds the value (the user id). */
    public const TYPE_ACTOR = 'actor';

    /** Length of the `user_identifier` column. */
    public const MAX_USER_IDENTIFIER_LENGTH = 255;

    /** Length of the `client_ip` column. */
    public const MAX_CLIENT_IP_LENGTH = 45;

    /** Length of the `actor` column. */
    public const MAX_ACTOR_LENGTH = 64;

    /**
     * @param self::TYPE_* $type
     * @param non-empty-string $value
     */
    private function __construct(
        public string $type,
        public string $value,
    ) {
    }

    /**
     * @param string $userIdentifier Value of `UserInterface::getUserIdentifier()` when the request was logged
     *
     * @throws InvalidArgumentException when the value is empty, contains a NUL byte or is longer than 255 characters
     */
    public static function fromUserIdentifier(string $userIdentifier): self
    {
        return new self(self::TYPE_USER_IDENTIFIER, self::checked('user identifier', $userIdentifier, self::MAX_USER_IDENTIFIER_LENGTH));
    }

    /**
     * @param string $clientIp IPv4 or IPv6 address as logged (after any trusted-proxy resolution or truncation)
     *
     * @throws InvalidArgumentException when the value is empty, contains a NUL byte or is longer than 45 characters
     */
    public static function fromClientIp(string $clientIp): self
    {
        return new self(self::TYPE_CLIENT_IP, self::checked('client IP', $clientIp, self::MAX_CLIENT_IP_LENGTH));
    }

    /**
     * 1.30: the usage rows stored for a user id (`actor`). With the row-key columns unmapped nothing matches.
     *
     * @param int|string $actor the user's id as the host gave it (an int is compared as its decimal string)
     *
     * @throws InvalidArgumentException when the value is empty, contains a NUL byte or is longer than 64 characters
     */
    public static function fromActor(int|string $actor): self
    {
        return new self(self::TYPE_ACTOR, self::checked('actor', (string) $actor, self::MAX_ACTOR_LENGTH));
    }

    public function isActor(): bool
    {
        return $this->type === self::TYPE_ACTOR;
    }

    public function isClientIp(): bool
    {
        return $this->type === self::TYPE_CLIENT_IP;
    }

    /**
     * Entity field holding the subject's value.
     *
     * @return 'actor'|'clientIp'|'userIdentifier'
     */
    public function field(): string
    {
        return match ($this->type) {
            self::TYPE_CLIENT_IP => 'clientIp',
            self::TYPE_ACTOR     => 'actor',
            default              => 'userIdentifier',
        };
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->value === $other->value;
    }

    /** @return array{type: self::TYPE_*, value: non-empty-string} */
    public function toArray(): array
    {
        return ['type' => $this->type, 'value' => $this->value];
    }

    /**
     * Rejects values the database could not match exactly: empty, with a NUL byte (PDO cuts bound values at NUL) or
     * longer than the column.
     *
     * @return non-empty-string
     */
    private static function checked(string $what, string $value, int $max): string
    {
        if ($value === '') {
            throw new InvalidArgumentException(sprintf('The %s must not be empty.', $what));
        }
        if (str_contains($value, "\0")) {
            throw new InvalidArgumentException(sprintf('The %s must not contain a NUL byte.', $what));
        }
        if (mb_strlen($value, 'UTF-8') > $max) {
            throw new InvalidArgumentException(sprintf('The %s must not be longer than %d characters.', $what, $max));
        }

        return $value;
    }
}
