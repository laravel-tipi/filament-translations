<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Tipi\Translations\Models\TranslationState;

/**
 * A custom translation states model (tipi.translations.states.model):
 * its own table, on the "secondary" connection.
 */
final class ContentTranslationState extends TranslationState
{
    protected $table = 'content_translation_states';

    protected $connection = 'secondary';
}
