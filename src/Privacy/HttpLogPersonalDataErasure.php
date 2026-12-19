<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Privacy;

use LogicException;
use Nowo\HttpLogBundle\Export\ExportStoreInterface;
use Nowo\HttpLogBundle\Repository\HttpLogEntryRepository;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

use function sprintf;

/**
 * Default {@see HttpLogPersonalDataErasureInterface}: deletes through {@see HttpLogPersonalDataEraserInterface}, in the
 * caller's transaction or in its own, and dispatches the event after its own commit only.
 *
 * 1.29: when rows were erased, the background exports in the {@see ExportStoreInterface} are deleted too (they are
 * copies of the log that may hold the erased subject's rows, and not tied to a subject). A store that cannot delete
 * makes the erasure fail (and roll back), so the data is never left behind silently. Because an export job can open a
 * draft between that sweep and the commit, a second best-effort sweep runs after the erasure's own commit. A host that
 * wraps the erasure in its own transaction should call {@see ExportStoreInterface::deleteAll()} after its commit.
 */
final readonly class HttpLogPersonalDataErasure implements HttpLogPersonalDataErasureInterface
{
    public function __construct(
        private HttpLogPersonalDataEraserInterface $eraser,
        private HttpLogEntryRepository $repository,
        private ?EventDispatcherInterface $events = null,
        private ?ExportStoreInterface $exports = null,
    ) {
    }

    public function erase(HttpLogPersonalDataSubject $subject): HttpLogErasureResult
    {
        $connection = $this->repository->connection();
        if ($connection->isTransactionActive()) {
            return new HttpLogErasureResult($this->delete($subject));
        }

        $result = new HttpLogErasureResult($connection->transactional(fn (): int => $this->delete($subject)));
        if ($result->entries > 0) {
            // an export job may have opened its draft between the first sweep and the commit: sweep again, best effort
            try {
                $this->exports?->deleteAll();
            } catch (Throwable) {
                // the erasure is committed; the first sweep succeeded, so only a racing draft can be left (until its TTL)
            }
        }
        $this->events?->dispatch(new HttpLogPersonalDataErasedEvent($subject->type, $subject->value, $result->toArray()));

        return $result;
    }

    private function delete(HttpLogPersonalDataSubject $subject): int
    {
        $deleted = match (true) {
            $subject->isClientIp() => $this->eraser->deleteByClientIp($subject->value),
            $subject->isActor()    => $this->deleteByActor($subject->value),
            default                => $this->eraser->deleteByUserIdentifier($subject->value),
        };
        if ($deleted > 0) {
            $this->exports?->deleteAll();
        }

        return $deleted;
    }

    /** 1.30: an eraser that does not implement {@see HttpLogActorEraserInterface} cannot erase an actor: fail, never skip. */
    private function deleteByActor(string $actor): int
    {
        if (!$this->eraser instanceof HttpLogActorEraserInterface) {
            throw new LogicException(sprintf('%s does not implement %s: actor subjects cannot be erased.', $this->eraser::class, HttpLogActorEraserInterface::class));
        }

        return $this->eraser->deleteByActor($actor);
    }
}
