<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\MessageHandler;

use Nowo\HttpLogBundle\Enum\ExportFormat;
use Nowo\HttpLogBundle\Export\ExportStoreInterface;
use Nowo\HttpLogBundle\Message\ExportHttpLogMessage;
use Nowo\HttpLogBundle\Service\ExportHttpLogService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ExportHttpLogHandler
{
    public function __construct(
        private ExportHttpLogService $exportService,
        private LoggerInterface $logger,
        private ?ExportStoreInterface $exportStore = null,
    ) {
    }

    public function __invoke(ExportHttpLogMessage $message): void
    {
        $format = ExportFormat::tryFrom($message->format) ?? ExportFormat::Csv;
        $store  = $message->exportName !== null ? $this->exportStore : null;

        if ($store instanceof ExportStoreInterface) {
            // 1.29: the port gives the writer a stream and publishes it; the file store keeps its private directory.
            $name = (string) $message->exportName;
            $rows = $store->write($name, fn ($handle): int => $this->exportService->exportToResource($message->criteria, $format, $handle));
            $store->purgeExpired();
            $this->logger->info('HTTP log export completed.', [
                'rows'   => $rows,
                'format' => $format->value,
                'export' => $name,
            ]);

            return;
        }

        $rows = $this->exportService->exportToFile($message->criteria, $format, $message->outputPath);
        $this->logger->info('HTTP log export completed.', [
            'rows'       => $rows,
            'format'     => $format->value,
            'outputPath' => $message->outputPath,
        ]);
    }
}
