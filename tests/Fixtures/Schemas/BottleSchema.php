<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

/**
 * JSON storage of attributes that vary by locale, and by locale and
 * market.
 */
#[Table('bottles')]
#[Timestamps]
final class BottleSchema extends Schema
{
    #[Id]
    public int $id;

    #[Column(type: 'json')]
    public ?array $name;

    #[Column(type: 'json')]
    public ?array $label;

    #[Column(type: 'json')]
    public ?array $story;
}
