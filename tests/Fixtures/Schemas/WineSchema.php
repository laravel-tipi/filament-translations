<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Column;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

/**
 * Table storage: the translatable attributes live in wine_translations.
 */
#[Table('wines')]
#[Timestamps]
final class WineSchema extends Schema
{
    #[Id]
    public int $id;

    #[Column(length: 255)]
    public string $slug;
}
