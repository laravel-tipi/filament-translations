<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Schemas;

use DateTimeInterface;
use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Index;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;
use Tipi\Translations\Support\MorphKeyType;

/**
 * The translation assignments table's columns: one row per record, locale
 * and assignee. translatable_id comes from one of Translations' MorphKeys
 * traits, for the configured key type.
 */
#[Timestamps]
#[Unique(columns: ['translatable_type', 'translatable_id', 'locale_code', 'assignee_id'], name: 'tipi_translation_assignments_unique')]
#[Index(columns: ['assignee_id', 'due_at'], name: 'tipi_translation_assignments_assignee_index')]
abstract class TranslationAssignmentColumns extends Schema
{
    #[Id]
    public int $id;

    #[Column(length: 255)]
    public string $translatable_type;

    #[Column(length: 16)]
    public string $locale_code;

    #[Column(length: MorphKeyType::STRING_LENGTH)]
    public string $assignee_id;

    #[Column(length: MorphKeyType::STRING_LENGTH)]
    public ?string $assigned_by_id;

    #[Column(type: 'date')]
    public ?DateTimeInterface $due_at;

    #[Column(type: 'text')]
    public ?string $comment;
}
