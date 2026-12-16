<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Privacy;

use Nowo\HttpLogBundle\Export\ExportStoreInterface;
use Nowo\HttpLogBundle\Repository\HttpLogEntryRepository;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Default {@see HttpLogPersonalDataErasureInterface}: deletes through {@see HttpLogPersonalDataEraserInterface}, in the
 * caller's transaction or in its own, and dispatches the event after its own commit only.
 *
 * 1.29: when rows were erased, the background exports in the {@see ExportStoreInterface} are deleted too (they are
 * copies of the log that may hold the erased subject's rows, and not tied to a subject). A store that cannot delete
 * makes the erasure fail (and roll back), so the data is never left behind silently.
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
        $this->events?->dispatch(new HttpLogPersonalDataErasedEvent($subject->type, $subject->value, $result->toArray()));

        return $result;
    }

    private function delete(HttpLogPersonalDataSubject $subject): int
    {
        $deleted = $subject->isClientIp()
            ? $this->eraser->deleteByClientIp($subject->value)
            : $this->eraser->deleteByUserIdentifier($subject->value);
        if ($deleted > 0) {
            $this->exports?->deleteAll();
        }

        return $deleted;
    }
}
