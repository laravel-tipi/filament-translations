<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

/**
 * JSON storage: one JSON column per translatable attribute.
 */
#[Table('grapes')]
#[Timestamps]
final class GrapeSchema extends Schema
{
    #[Id]
    public int $id;

    #[Column(type: 'json')]
    public ?array $name;

    #[Column(type: 'json')]
    public ?array $description;

    #[Column(type: 'json')]
    public ?array $notes;
}
