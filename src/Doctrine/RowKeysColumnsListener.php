<?php

declare(strict_types=1);

namespace Nowo\HttpLogBundle\Doctrine;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Nowo\HttpLogBundle\Entity\HttpLogEntry;
use Nowo\HttpLogBundle\Usage\UsageFieldGuard;

/**
 * Maps `feature`, `path_template` and `actor` (1.30, Beacon spec 223 HL-2) and their indexes on usage rows. Registered
 * only with `nowo_http_log.row_keys.columns: true` while a usage channel (outbound, mailer or a named channel) is enabled:
 * a host that does not enable it keeps its schema (no migration), like the correlation columns. Every reader and writer
 * of the columns checks `hasField(self::FEATURE_FIELD)`. Runs before {@see TablePrefixListener}, which then prefixes the
 * index names.
 */
final readonly class RowKeysColumnsListener
{
    public const FEATURE_FIELD = 'feature';

    public const FEATURE_COLUMN = 'feature';

    public const PATH_TEMPLATE_FIELD = 'pathTemplate';

    public const PATH_TEMPLATE_COLUMN = 'path_template';

    public const ACTOR_FIELD = 'actor';

    public const ACTOR_COLUMN = 'actor';

    /** At most 24 characters: TablePrefixListener's longest fixed index name. */
    public const FEATURE_INDEX = 'idx_http_log_feature';

    /** The GDPR erasure and export look rows up by actor. */
    public const ACTOR_INDEX = 'idx_http_log_actor';

    public function loadClassMetadata(LoadClassMetadataEventArgs $event): void
    {
        $metadata = $event->getClassMetadata();
        if ($metadata->getName() !== HttpLogEntry::class || $metadata->hasField(self::FEATURE_FIELD)) {
            return;
        }

        foreach ([
            self::FEATURE_FIELD       => [self::FEATURE_COLUMN, UsageFieldGuard::MAX_FEATURE_LENGTH],
            self::PATH_TEMPLATE_FIELD => [self::PATH_TEMPLATE_COLUMN, UsageFieldGuard::MAX_PATH_TEMPLATE_LENGTH],
            self::ACTOR_FIELD         => [self::ACTOR_COLUMN, UsageFieldGuard::MAX_ACTOR_LENGTH],
        ] as $field => [$column, $length]) {
            $metadata->mapField([
                'fieldName'  => $field,
                'columnName' => $column,
                'type'       => Types::STRING,
                'length'     => $length,
                'nullable'   => true,
            ]);
        }
        $metadata->setPrimaryTable(['indexes' => ($metadata->table['indexes'] ?? []) + [
            self::FEATURE_INDEX => ['columns' => [self::FEATURE_COLUMN, 'created_at']],
            self::ACTOR_INDEX   => ['columns' => [self::ACTOR_COLUMN, 'created_at']],
        ]]);
    }
}
