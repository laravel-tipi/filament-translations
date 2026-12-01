<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

/**
 * The Estate model's table, on the "secondary" connection.
 */
#[Table('estates', connection: 'secondary')]
#[Timestamps]
final class EstateSchema extends Schema
{
    #[Id]
    public int $id;
}
