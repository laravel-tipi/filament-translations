<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Resources\Bottles;

use Tipi\Translations\Filament\Resources\Pages\TranslateRecord;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\BottleResource;

final class TranslateBottle extends TranslateRecord
{
    protected static string $resource = BottleResource::class;
}
