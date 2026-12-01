<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Resources\Estates;

use Tipi\Translations\Filament\Resources\Pages\TranslateRecord;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\EstateResource;

final class TranslateEstate extends TranslateRecord
{
    protected static string $resource = EstateResource::class;
}
