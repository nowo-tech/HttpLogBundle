<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Message;

use Nowo\HttpLogBundle\Export\ExportStoreInterface;

final readonly class ExportHttpLogMessage
{
    /**
     * @param array<string, mixed> $criteria
     * @param string|null $exportName name reserved in {@see ExportStoreInterface} (admin exports): the handler
     *                                writes through the store and ignores $outputPath (empty since 1.29: the store
     *                                decides where the bytes go)
     */
    public function __construct(
        public array $criteria,
        public string $format,
        public string $outputPath,
        public ?string $exportName = null,
    ) {
    }
}
