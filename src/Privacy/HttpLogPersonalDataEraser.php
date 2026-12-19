<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Privacy;

use Generator;
use InvalidArgumentException;
use Nowo\HttpLogBundle\DependencyInjection\Configuration;
use Nowo\HttpLogBundle\Repository\HttpLogEntryRepository;

use function count;
use function is_int;
use function sprintf;
use function str_contains;

/**
 * Default {@see HttpLogPersonalDataEraserInterface}: DQL through the entity, so the configured table name always applies.
 */
final readonly class HttpLogPersonalDataEraser implements HttpLogPersonalDataEraserInterface, HttpLogActorEraserInterface
{
    /**
     * @param HttpLogEntryRepository $repository Entry repository
     * @param array<string, mixed> $retentionConfig `nowo_http_log.retention` (its `purge_batch_size` sizes each delete)
     * @param HttpLogErasedSubjects|null $erased Skip list of the boundary: captures of an erased value written later in the same request are dropped (LY-L2)
     */
    public function __construct(
        private HttpLogEntryRepository $repository,
        private array $retentionConfig = [],
        private ?HttpLogErasedSubjects $erased = null,
    ) {
    }

    public function countByUserIdentifier(string $userIdentifier): int
    {
        return $this->count('userIdentifier', $userIdentifier);
    }

    public function deleteByUserIdentifier(string $userIdentifier): int
    {
        return $this->delete('userIdentifier', $userIdentifier);
    }

    public function countByClientIp(string $clientIp): int
    {
        return $this->count('clientIp', $clientIp);
    }

    public function deleteByClientIp(string $clientIp): int
    {
        return $this->delete('clientIp', $clientIp);
    }

    public function countByActor(string $actor): int
    {
        $this->checked('actor', $actor);

        return $this->repository->hasRowKeyColumns() ? $this->count('actor', $actor) : 0;
    }

    public function deleteByActor(string $actor): int
    {
        $this->checked('actor', $actor);
        if (!$this->repository->hasRowKeyColumns()) {
            return 0;
        }

        return $this->delete('actor', $actor);
    }

    /**
     * @param 'actor'|'clientIp'|'userIdentifier' $field Entity field holding the identifier
     */
    private function count(string $field, string $value): int
    {
        $count = 0;
        foreach ($this->exactIdBatches($field, $value) as $ids) {
            $count += count($ids);
        }

        return $count;
    }

    /**
     * @param 'actor'|'clientIp'|'userIdentifier' $field Entity field holding the identifier
     */
    private function delete(string $field, string $value): int
    {
        $this->remember($field, $this->checked($field, $value));
        $total = 0;
        foreach ($this->exactIdBatches($field, $value) as $ids) {
            $total += $this->repository->deleteByIds($ids);
        }

        return $total;
    }

    /**
     * Ids of the entries whose stored value is byte-identical to `$value`, in keyset batches of `purge_batch_size`.
     *
     * The database `=` only pre-filters: a case- or accent-insensitive collation (MySQL utf8mb4 `*_ci`) also returns
     * `ANA` / `Ana` / `ána` for `ana`, or `ß` for `ss`, so every candidate is compared with `===` in PHP and only exact
     * matches are counted or deleted. The keyset cursor advances over every candidate, matching or not.
     *
     * @param 'actor'|'clientIp'|'userIdentifier' $field Entity field holding the identifier
     *
     * @return Generator<int, non-empty-list<int>>
     */
    private function exactIdBatches(string $field, string $value): Generator
    {
        $value   = $this->checked($field, $value);
        $size    = $this->retentionConfig['purge_batch_size'] ?? Configuration::DEFAULT_PURGE_BATCH_SIZE;
        $size    = is_int($size) && $size > 0 ? $size : Configuration::DEFAULT_PURGE_BATCH_SIZE;
        $afterId = 0;

        do {
            /** @var list<array{id: int|string, value: string|null}> $rows */
            $rows = $this->repository->createQueryBuilder('e')
                ->select('e.id AS id', sprintf('e.%s AS value', $field))
                ->where(sprintf('e.%s = :value', $field))
                ->andWhere('e.id > :afterId')
                ->setParameter('value', $value)
                ->setParameter('afterId', $afterId)
                ->orderBy('e.id', 'ASC')
                ->setMaxResults($size)
                ->getQuery()
                ->getArrayResult();
            if ($rows === []) {
                return;
            }

            $ids = [];
            foreach ($rows as $row) {
                if ($row['value'] === $value) {
                    $ids[] = (int) $row['id'];
                }
            }
            $afterId = (int) $rows[count($rows) - 1]['id'];
            if ($ids !== []) {
                yield $ids;
            }
        } while (count($rows) === $size);
    }

    /**
     * Captures of this value still to be written in the current request / command / message (the erasing request
     * itself at `kernel.terminate`, buffered outbound and mailer captures) are dropped. A value the columns cannot hold
     * was never logged.
     *
     * @param 'actor'|'clientIp'|'userIdentifier' $field
     */
    private function remember(string $field, string $value): void
    {
        if (!$this->erased instanceof HttpLogErasedSubjects) {
            return;
        }

        try {
            $this->erased->remember(match ($field) {
                'clientIp' => HttpLogPersonalDataSubject::fromClientIp($value),
                'actor'    => HttpLogPersonalDataSubject::fromActor($value),
                default    => HttpLogPersonalDataSubject::fromUserIdentifier($value),
            });
        } catch (InvalidArgumentException) {
            // longer than the column: never stored
        }
    }

    /**
     * Rejects values the database could not match exactly: empty, or with a NUL byte (PDO cuts bound values at NUL).
     */
    private function checked(string $field, string $value): string
    {
        if ($value === '') {
            throw new InvalidArgumentException(sprintf('The %s to erase must not be empty.', $field));
        }
        if (str_contains($value, "\0")) {
            throw new InvalidArgumentException(sprintf('The %s to erase must not contain a NUL byte.', $field));
        }

        return $value;
    }
}
