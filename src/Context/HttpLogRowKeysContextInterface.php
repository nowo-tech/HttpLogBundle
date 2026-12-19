<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Context;

/**
 * 1.30 (Beacon spec 223 HL-2): scopes {@see HttpLogRowKeys} (feature, path template, actor) over the outbound calls made
 * inside a callable, as a port beside {@see HttpLogContextInterface} (unchanged, so its implementations keep working).
 * The service `Nowo\HttpLogBundle\Context\HttpLogRowKeysContextInterface` is a public alias of {@see HttpLogContext}.
 *
 * Worker safe: the keys live on the context's frame stack, popped in `finally` and emptied by `kernel.reset`.
 *
 * ```php
 * $rowKeys->runWithRowKeys(new HttpLogRowKeys(feature: 'tasks.sync', actor: $user->getId()), fn () => $sync->pull($board));
 * ```
 */
interface HttpLogRowKeysContextInterface
{
    /**
     * Runs `$fn` with `$keys` over the enclosing scope's keys (a null key keeps the outer one); the frame is always
     * removed when `$fn` returns or throws.
     *
     * @template T
     *
     * @param callable(): T $fn
     *
     * @return T
     */
    public function runWithRowKeys(HttpLogRowKeys $keys, callable $fn): mixed;
}
