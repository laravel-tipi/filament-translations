<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures;

/**
 * An ordinary, non-Filament page.
 */
final class PlainController
{
    public function __invoke(): string
    {
        return 'plain '.app()->getLocale();
    }
}
