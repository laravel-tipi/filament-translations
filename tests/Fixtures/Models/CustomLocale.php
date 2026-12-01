<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Tipi\Localization\Models\Locale;

/**
 * A custom Localization locale model with its own table, on another
 * connection than the translated content.
 */
final class CustomLocale extends Locale
{
    protected $table = 'tipi_locales';

    protected $connection = 'secondary';
}
