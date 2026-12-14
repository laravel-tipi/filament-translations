<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\UuidMorphKey;

/**
 * The translation assignments table for "uuid" keys: the configured model's
 * table and connection.
 */
final class UuidKeyTranslationAssignmentSchema extends TranslationAssignmentColumns
{
    use UuidMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return WorkflowTables::assignments();
    }
}
