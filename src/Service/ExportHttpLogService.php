<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Service;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Nowo\HttpLogBundle\Entity\HttpLogEntry;
use Nowo\HttpLogBundle\Enum\ExportFormat;
use Nowo\HttpLogBundle\Repository\HttpLogEntryRepository;
use RuntimeException;

use function array_map;
use function array_values;
use function chmod;
use function fclose;
use function fputcsv;
use function fwrite;
use function is_resource;
use function is_string;
use function json_encode;
use function sprintf;
use function strpbrk;

use const JSON_THROW_ON_ERROR;

/**
 * Exports HTTP log entries to CSV or JSON.
 */
final readonly class ExportHttpLogService
{
    private const BATCH_SIZE = 500;

    /** HL-1 usage columns, appended (CSV and JSON) only while they are mapped: 1.14 exports keep their column set. */
    public const USAGE_FIELDS = [
        'channel', 'provider', 'credentialKind', 'credentialId', 'tenantKey', 'projectKey',
        'responseBytes', 'retryCount', 'errorKind', 'messengerMessageId', 'externalMessageId',
    ];

    /** 1.27: exported last while `correlation.columns` maps them. */
    public const CORRELATION_FIELDS = ['correlationId', 'upstreamId'];

    /** 1.30: exported last (after the correlation ids) while `row_keys.columns` maps them on the usage rows. */
    public const ROW_KEY_FIELDS = ['feature', 'pathTemplate', 'actor'];

    public function __construct(
        private HttpLogEntryRepository $repository,
        private ?Closure $tempStreamOpener = null,
        private ?Closure $streamReader = null,
    ) {
    }

    /**
     * @param array<string, mixed> $criteria
     */
    public function countForCriteria(array $criteria): int
    {
        return $this->repository->countFiltered($criteria);
    }

    /**
     * @param array<string, mixed> $criteria
     */
    public function exportToString(array $criteria, ExportFormat $format): string
    {
        $handle = ($this->tempStreamOpener ?? static fn () => fopen('php://temp', 'r+'))();
        if ($handle === false) {
            throw new RuntimeException('Unable to open temporary stream for export.');
        }

        try {
            $this->exportToResource($criteria, $format, $handle);
            rewind($handle);
            $content = ($this->streamReader ?? stream_get_contents(...))($handle);
            if ($content === false) {
                throw new RuntimeException('Unable to read export stream.');
            }

            return $content;
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /**
     * @param array<string, mixed> $criteria
     *
     * @return int Number of exported rows
     */
    public function exportToResource(array $criteria, ExportFormat $format, mixed $resource): int
    {
        if (!is_resource($resource)) {
            throw new InvalidArgumentException('Export resource must be a valid stream.');
        }

        return match ($format) {
            ExportFormat::Csv  => $this->exportCsv($criteria, $resource),
            ExportFormat::Json => $this->exportJson($criteria, $resource),
        };
    }

    /**
     * @param array<string, mixed> $criteria
     */
    public function exportToFile(array $criteria, ExportFormat $format, string $path): int
    {
        $handle = fopen($path, 'w');
        if ($handle === false) {
            throw new RuntimeException(sprintf('Unable to open export file: %s', $path));
        }
        // Request logs (headers, bodies, user identifiers): owner-only, whatever the process umask.
        chmod($path, 0o600);

        try {
            return $this->exportToResource($criteria, $format, $handle);
        } finally {
            fclose($handle);
        }
    }

    /** @param array<string, mixed> $criteria */
    private function exportCsv(array $criteria, mixed $resource): int
    {
        $headers = [
            'id', 'requestId', 'method', 'scheme', 'host', 'path', 'routeName',
            'statusCode', 'clientIp', 'contentType', 'bodyContentType', 'durationMs',
            'userIdentifier', 'createdAt',
        ];
        $usage     = $this->repository->hasUsageColumns();
        $errorCode = $usage && $this->repository->hasErrorCodeColumn();
        if ($usage) {
            $headers = [...$headers, ...self::USAGE_FIELDS, ...($errorCode ? ['errorCode'] : [])];
        }
        // 1.27: appended last, so the earlier columns keep their position
        $correlation = $this->repository->hasCorrelationColumns();
        if ($correlation) {
            $headers = [...$headers, ...self::CORRELATION_FIELDS];
        }
        $rowKeys = $usage && $this->repository->hasRowKeyColumns();
        if ($rowKeys) {
            $headers = [...$headers, ...self::ROW_KEY_FIELDS];
        }
        fputcsv($resource, $headers);

        $page  = 1;
        $total = 0;

        do {
            $result = $this->repository->findFiltered($criteria, $page, self::BATCH_SIZE, withTotal: false);
            foreach ($result['items'] as $entry) {
                $row = $usage ? [...$this->entryToCsvRow($entry), ...array_values($this->usageValues($entry, $errorCode))] : $this->entryToCsvRow($entry);
                $row = $correlation ? [...$row, ...array_values($this->correlationValues($entry))] : $row;
                // every cell, the correlation ids and row keys too, goes through the formula neutralisation
                fputcsv($resource, array_map($this->csvCell(...), $rowKeys ? [...$row, ...array_values($this->rowKeyValues($entry))] : $row));
                ++$total;
            }
            $this->repository->detachAll($result['items']);
            ++$page;
        } while ($result['items'] !== []);

        return $total;
    }

    /**
     * CSV formula neutralisation (OWASP): a text cell starting with `=`, `+`, `-`, `@`, TAB or CR is prefixed with `'`, so a
     * spreadsheet shows it as text instead of evaluating it (user identifiers, route names and paths are request data).
     */
    private function csvCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false ? "'" . $value : $value;
    }

    /** @param array<string, mixed> $criteria */
    private function exportJson(array $criteria, mixed $resource): int
    {
        fwrite($resource, '[');
        $usage       = $this->repository->hasUsageColumns();
        $errorCode   = $usage && $this->repository->hasErrorCodeColumn();
        $correlation = $this->repository->hasCorrelationColumns();
        $rowKeys     = $usage && $this->repository->hasRowKeyColumns();
        $page        = 1;
        $total       = 0;
        $first       = true;

        do {
            $result = $this->repository->findFiltered($criteria, $page, self::BATCH_SIZE, withTotal: false);
            foreach ($result['items'] as $entry) {
                if (!$first) {
                    fwrite($resource, ',');
                }
                $values = $usage ? $this->entryToArray($entry) + $this->usageValues($entry, $errorCode) : $this->entryToArray($entry);
                $values = $correlation ? $values + $this->correlationValues($entry) : $values;
                fwrite($resource, json_encode($rowKeys ? $values + $this->rowKeyValues($entry) : $values, JSON_THROW_ON_ERROR));
                $first = false;
                ++$total;
            }
            $this->repository->detachAll($result['items']);
            ++$page;
        } while ($result['items'] !== []);

        fwrite($resource, ']');

        return $total;
    }

    /** @return list<float|int|string|null> */
    private function entryToCsvRow(HttpLogEntry $entry): array
    {
        return [
            $entry->getId(),
            $entry->getRequestId(),
            $entry->getMethod(),
            $entry->getScheme(),
            $entry->getHost(),
            $entry->getPath(),
            $entry->getRouteName(),
            $entry->getStatusCode(),
            $entry->getClientIp(),
            $entry->getContentType(),
            $entry->getBodyContentType(),
            $entry->getDurationMs(),
            $entry->getUserIdentifier(),
            $entry->getCreatedAt()->format(DateTimeImmutable::ATOM),
        ];
    }

    /** @return array<string, mixed> */
    private function entryToArray(HttpLogEntry $entry): array
    {
        return [
            'id'                    => $entry->getId(),
            'requestId'             => $entry->getRequestId(),
            'method'                => $entry->getMethod(),
            'scheme'                => $entry->getScheme(),
            'host'                  => $entry->getHost(),
            'path'                  => $entry->getPath(),
            'routeName'             => $entry->getRouteName(),
            'queryParams'           => $entry->getQueryParams(),
            'statusCode'            => $entry->getStatusCode(),
            'clientIp'              => $entry->getClientIp(),
            'contentType'           => $entry->getContentType(),
            'bodyContentType'       => $entry->getBodyContentType(),
            'durationMs'            => $entry->getDurationMs(),
            'userIdentifier'        => $entry->getUserIdentifier(),
            'requestHeaders'        => $entry->getRequestHeaders(),
            'responseHeaders'       => $entry->getResponseHeaders(),
            'requestBody'           => $entry->getRequestBody(),
            'responseBody'          => $entry->getResponseBody(),
            'requestBodyTruncated'  => $entry->isRequestBodyTruncated(),
            'responseBodyTruncated' => $entry->isResponseBodyTruncated(),
            'responseBodyStored'    => $entry->isResponseBodyStored(),
            'createdAt'             => $entry->getCreatedAt()->format(DateTimeImmutable::ATOM),
        ];
    }

    /** @return array{correlationId: string|null, upstreamId: string|null} */
    private function correlationValues(HttpLogEntry $entry): array
    {
        return ['correlationId' => $entry->getCorrelationId(), 'upstreamId' => $entry->getUpstreamId()];
    }

    /** @return array{feature: string|null, pathTemplate: string|null, actor: string|null} */
    private function rowKeyValues(HttpLogEntry $entry): array
    {
        return ['feature' => $entry->getFeature(), 'pathTemplate' => $entry->getPathTemplate(), 'actor' => $entry->getActor()];
    }

    /** @return array<string, int|string|null> */
    private function usageValues(HttpLogEntry $entry, bool $errorCode): array
    {
        $values = [
            'channel'            => $entry->getChannel(),
            'provider'           => $entry->getProvider(),
            'credentialKind'     => $entry->getCredentialKind(),
            'credentialId'       => $entry->getCredentialId(),
            'tenantKey'          => $entry->getTenantKey(),
            'projectKey'         => $entry->getProjectKey(),
            'responseBytes'      => $entry->getResponseBytes(),
            'retryCount'         => $entry->getRetryCount(),
            'errorKind'          => $entry->getErrorKind(),
            'messengerMessageId' => $entry->getMessengerMessageId(),
            'externalMessageId'  => $entry->getExternalMessageId(),
        ];

        // appended last: the 1.25 usage columns keep their position
        return $errorCode ? $values + ['errorCode' => $entry->getErrorCode()] : $values;
    }
}
