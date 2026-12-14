<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\IntegerMorphKey;

/**
 * The translation assignments table for "int" keys: the configured model's
 * table and connection.
 */
final class IntegerKeyTranslationAssignmentSchema extends TranslationAssignmentColumns
{
    use IntegerMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return WorkflowTables::assignments();
    }
}
