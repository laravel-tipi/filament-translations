<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Schemas;

use Illuminate\Database\Eloquent\Model;
use Tipi\DbSchema\TableMetadata;
use Tipi\Translations\Filament\Workflow\WorkflowConfig;
use Tipi\Translations\Support\MorphKeyType;

/**
 * The workflow tables' schemas for the configured key type, and the table
 * and connection of their configured models.
 *
 * @internal
 */
final class WorkflowTables
{
    /**
     * @return list<class-string<TranslationAssignmentColumns|TranslationReviewColumns>>
     */
    public static function schemas(MorphKeyType $keyType): array
    {
        return match ($keyType) {
            MorphKeyType::Int => [IntegerKeyTranslationAssignmentSchema::class, IntegerKeyTranslationReviewSchema::class],
            MorphKeyType::Uuid => [UuidKeyTranslationAssignmentSchema::class, UuidKeyTranslationReviewSchema::class],
            MorphKeyType::Ulid => [UlidKeyTranslationAssignmentSchema::class, UlidKeyTranslationReviewSchema::class],
            MorphKeyType::String => [StringKeyTranslationAssignmentSchema::class, StringKeyTranslationReviewSchema::class],
        };
    }

    public static function assignments(): TableMetadata
    {
        return self::of(WorkflowConfig::current()->assignmentModel);
    }

    public static function reviews(): TableMetadata
    {
        return self::of(WorkflowConfig::current()->reviewModel);
    }

    /**
     * @param  class-string<Model>  $model
     */
    private static function of(string $model): TableMetadata
    {
        $instance = new $model;

        return new TableMetadata(table: $instance->getTable(), connection: $instance->getConnectionName(), model: $model);
    }
}
