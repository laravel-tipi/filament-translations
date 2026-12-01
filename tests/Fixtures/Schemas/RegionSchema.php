<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Schemas;

use Tipi\DbSchema\Attributes\ForeignId;
use Tipi\DbSchema\Attributes\Id;
use Tipi\DbSchema\Attributes\Table;
use Tipi\DbSchema\Attributes\Timestamps;
use Tipi\DbSchema\Schema;

/**
 * Shared storage: the translatable attributes live in the package's
 * shared translations table.
 */
#[Table('regions')]
#[Timestamps]
final class RegionSchema extends Schema
{
    #[Id]
    public int $id;

    #[ForeignId]
    public ?int $owner_id;
}
