<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Tipi\Translations\Models\Translation;

/**
 * A custom shared translations model (tipi.translations.shared.model):
 * its own table, on the "secondary" connection.
 */
final class ContentTranslation extends Translation
{
    protected $table = 'content_translations';

    protected $connection = 'secondary';
}
