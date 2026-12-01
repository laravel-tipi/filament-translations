<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Resources\Estates;

use Filament\Resources\Pages\ListRecords;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\EstateResource;

final class ListEstates extends ListRecords
{
    protected static string $resource = EstateResource::class;
}
