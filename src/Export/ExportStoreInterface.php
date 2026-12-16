<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Export;

use DateTimeImmutable;
use Nowo\HttpLogBundle\Enum\ExportFormat;
use Nowo\HttpLogBundle\Service\ExportFileStore;

/**
 * Port of the background (Messenger) export storage (1.29).
 *
 * The export job and the admin download run in different processes, and with several web pods or a worker on another
 * host they share no disk: the default {@see ExportFileStore} keeps files in a private
 * directory, a host that needs an object store (a bucket, a database blob store) aliases its own implementation of this
 * interface. The port has no framework types: names, byte streams and plain arrays.
 *
 * Contract every implementation keeps:
 *
 * - An export name is `<32 hex>.<csv|json>` ({@see self::NAME_PATTERN}); a name that does not match is never found and
 *   never deleted (no path or key built from user input).
 * - Exports hold request logs: the store is private (not readable without the application's access check) and an
 *   export is visible only to a viewer allowed every channel it was built for (`$viewerChannels`, null = unrestricted;
 *   an export reserved without channels is unrestricted and so hidden from a restricted viewer, as in 1.14).
 * - An export is visible only once {@see self::write()} returned: a job that fails midway leaves nothing to download.
 * - The controller sends at most {@see self::size()} bytes of the stream and no `Content-Length` when it is null: report the
 *   real size, and keep `size()` and `openRead()` consistent (an adapter's stream metadata is not trusted).
 * - Streams are never read into memory as a whole, and no state is kept on the service between calls (worker mode).
 */
interface ExportStoreInterface
{
    /** Shape of an export name. */
    public const NAME_PATTERN = '/^[a-f0-9]{32}\.(csv|json)$/D';

    /**
     * Reserves a new export name (`<32 hex>.<format>`) and records the channel set it is restricted to.
     *
     * @param list<string>|null $channels channels the export is restricted to (null = unrestricted)
     */
    public function reserve(ExportFormat $format, ?array $channels = null): string;

    /**
     * Gives the writer a writable stream, then publishes what it wrote under the reserved name. The writer returns
     * the number of rows it wrote, which this method returns. When the writer throws, nothing is published and the
     * exception is rethrown.
     *
     * @param callable(resource): int $writer
     */
    public function write(string $name, callable $writer): int;

    /**
     * A readable stream of a finished, not expired export the viewer may see, or null (unknown or invalid name, still
     * running, expired, deleted, restricted to channels the viewer is not allowed, object missing). The caller closes it.
     *
     * @param list<string>|null $viewerChannels channels the viewer may see (null = unrestricted)
     *
     * @return resource|null
     */
    public function openRead(string $name, ?array $viewerChannels = null);

    /**
     * Size in bytes of a finished, not expired export the viewer may see, or null when {@see self::openRead()} would
     * give nothing (so it also answers "does it exist").
     *
     * @param list<string>|null $viewerChannels
     */
    public function size(string $name, ?array $viewerChannels = null): ?int;

    /**
     * Finished, not expired exports the viewer may see, newest first.
     *
     * @param list<string>|null $viewerChannels
     *
     * @return list<array{name: string, format: ExportFormat, size: int, createdAt: DateTimeImmutable}>
     */
    public function ready(int $limit = 3, ?array $viewerChannels = null): array;

    /** Deletes one export (finished or not) and its metadata; true when something was deleted. */
    public function delete(string $name): bool;

    /** Deletes every export, finished or not; returns the number of exports deleted. An export already gone counts as
     * deleted by someone else (no error); an export that cannot be deleted throws. */
    public function deleteAll(): int;

    /**
     * Deletes the exports older than the store's lifetime (`export.ttl_hours`); returns how many. A store whose backend
     * expires objects by itself (a bucket lifecycle rule) may do nothing and return 0.
     */
    public function purgeExpired(): int;
}
