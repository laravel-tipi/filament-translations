<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Schemas;

use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Schemas\MorphKeys\StringMorphKey;

/**
 * The translation reviews table for "string" keys: the configured model's
 * table and connection.
 */
final class StringKeyTranslationReviewSchema extends TranslationReviewColumns
{
    use StringMorphKey;

    public static function tableMetadata(): TableMetadata
    {
        return WorkflowTables::reviews();
    }
}
