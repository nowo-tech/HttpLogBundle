<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Privacy;

use InvalidArgumentException;

/**
 * 1.30 (Beacon spec 223 HL-2): count / delete of the usage rows stored for an actor (the user id a host gives a row with
 * `row_keys.columns: true` on a channel with `actor: true`), beside {@see HttpLogPersonalDataEraserInterface} (unchanged,
 * so its implementations keep working). The default eraser implements both; {@see HttpLogPersonalDataErasure} uses this
 * port for {@see HttpLogPersonalDataSubject::fromActor()} subjects.
 *
 * Matching is exact and byte-for-byte, deletes run in batches of `retention.purge_batch_size`, like the other
 * identifiers. While the row-key columns are not mapped nothing is stored, so both return 0.
 */
interface HttpLogActorEraserInterface
{
    /**
     * @param string $actor the user id as stored (an integer id as its decimal string)
     *
     * @throws InvalidArgumentException when the value is empty or contains a NUL byte
     */
    public function countByActor(string $actor): int;

    /**
     * @param string $actor the user id as stored (an integer id as its decimal string)
     *
     * @throws InvalidArgumentException when the value is empty or contains a NUL byte
     *
     * @return int Entries deleted
     */
    public function deleteByActor(string $actor): int;
}
