<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Tipi\ContentDimensions\Models\DimensionalValue;

/**
 * A custom shared table model (tipi.content-dimensions.shared.model):
 * its own table, on the "secondary" connection.
 */
final class ContentTranslation extends DimensionalValue
{
    protected $table = 'content_translations';

    protected $connection = 'secondary';
}
