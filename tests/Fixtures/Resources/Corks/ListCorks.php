<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Resources\Corks;

use Filament\Resources\Pages\ListRecords;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\CorkResource;

final class ListCorks extends ListRecords
{
    protected static string $resource = CorkResource::class;
}
