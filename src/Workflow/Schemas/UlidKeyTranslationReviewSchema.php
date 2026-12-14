<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\UlidMorphKey;

/**
 * The translation reviews table for "ulid" keys: the configured model's
 * table and connection.
 */
final class UlidKeyTranslationReviewSchema extends TranslationReviewColumns
{
    use UlidMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return WorkflowTables::reviews();
    }
}
