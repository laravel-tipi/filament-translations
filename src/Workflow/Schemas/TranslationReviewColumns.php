<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Index;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;
use Tipi\Translations\Support\MorphKeyType;

/**
 * The translation reviews table's columns: the review history, one row
 * per submission, approval or request for changes. translatable_id comes
 * from one of Translations' MorphKeys traits, for the configured key type.
 */
#[Timestamps]
#[Index(columns: ['translatable_type', 'translatable_id', 'locale_code'], name: 'tipi_translation_reviews_owner_index')]
abstract class TranslationReviewColumns extends Schema
{
    #[Id]
    public int $id;

    #[Column(length: 255)]
    public string $translatable_type;

    #[Column(length: 16)]
    public string $locale_code;

    /** submitted, approved or changes_requested */
    #[Column(length: 32)]
    public string $event;

    #[Column(length: MorphKeyType::STRING_LENGTH)]
    public ?string $user_id;

    #[Column(type: 'text')]
    public ?string $comment;
}
