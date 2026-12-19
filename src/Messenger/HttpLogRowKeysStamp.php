<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Messenger;

use Nowo\HttpLogBundle\Context\HttpLogRowKeys;
use Nowo\HttpLogBundle\Usage\UsageFieldGuard;
use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * 1.31 (opt-in, `messenger.propagate_row_keys`): the row keys in scope when a message was dispatched, added once by
 * {@see HttpLogContextMiddleware} and restored around the handler. It holds only the three guarded keys: `feature`,
 * `path_template` and, only while `outbound.actor` is on, `actor` (a user id, personal data, at rest in the transport
 * until the message is handled). Every value goes through {@see UsageFieldGuard} here and again when the message is
 * handled, so a stamp edited in the transport, or unserialized without its constructor, never widens what is stored.
 */
final readonly class HttpLogRowKeysStamp implements StampInterface
{
    public ?string $feature;

    public ?string $pathTemplate;

    public ?string $actor;

    public function __construct(?string $feature = null, ?string $pathTemplate = null, ?string $actor = null)
    {
        $this->feature      = UsageFieldGuard::feature($feature);
        $this->pathTemplate = UsageFieldGuard::pathTemplate($pathTemplate);
        $this->actor        = UsageFieldGuard::actor($actor);
    }

    /** The stamp of `$keys` (without the actor unless `$withActor`), or null when no key is left. */
    public static function fromRowKeys(?HttpLogRowKeys $keys, bool $withActor): ?self
    {
        if (!$keys instanceof HttpLogRowKeys) {
            return null;
        }

        $stamp = new self($keys->feature, $keys->pathTemplate, $withActor ? $keys->actor : null);

        return $stamp->feature === null && $stamp->pathTemplate === null && $stamp->actor === null ? null : $stamp;
    }

    /** The keys for the handler's frame, re-validated (without the actor unless `$withActor`), or null when none is left. */
    public function rowKeys(bool $withActor): ?HttpLogRowKeys
    {
        $keys = new HttpLogRowKeys($this->feature, $this->pathTemplate, $withActor ? $this->actor : null);

        return $keys->isEmpty() ? null : $keys;
    }
}
