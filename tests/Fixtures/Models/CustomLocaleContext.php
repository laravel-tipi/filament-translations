<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Tipi\Localization\Models\LocaleContext;

/**
 * A custom Localization context model with its own tables, on the
 * connection of CustomLocale.
 */
final class CustomLocaleContext extends LocaleContext
{
    protected $table = 'tipi_locale_contexts';

    protected $connection = 'secondary';

    public function membershipTable(): string
    {
        return 'tipi_locale_context_locales';
    }
}
