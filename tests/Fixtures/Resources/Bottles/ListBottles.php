<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Resources\Bottles;

use Filament\Resources\Pages\ListRecords;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\BottleResource;

final class ListBottles extends ListRecords
{
    protected static string $resource = BottleResource::class;
}
