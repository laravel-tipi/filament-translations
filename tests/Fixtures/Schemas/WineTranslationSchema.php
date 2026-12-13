<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\ForeignId;
use Tipi\DbSchema\Attributes\ForeignKey;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Attributes\Unique;
use Tipi\DbSchema\Schema;

/**
 * One row per wine and coordinate ("locale:ka"; HasTableTranslations).
 */
#[Table('wine_translations')]
#[Timestamps]
#[Unique(columns: ['wine_id', 'coordinate'])]
final class WineTranslationSchema extends Schema
{
    #[Id]
    public int $id;

    #[ForeignId]
    #[ForeignKey(on: WineSchema::class, onDelete: 'cascade')]
    public int $wine_id;

    #[Column(length: 255)]
    public string $coordinate;

    #[Column(length: 255)]
    public ?string $name;

    #[Column(type: 'text')]
    public ?string $description;

    #[Column(type: 'text')]
    public ?string $tasting;

    #[Column(type: 'json')]
    public ?array $notes;

    #[Column(type: 'json')]
    public ?array $content;

    #[Column(length: 255)]
    public ?string $internal_code;
}
