<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Concerns\HasSharedTableTranslations;
use Tipi\Translations\Concerns\HasTranslationStates;
use Tipi\Translations\Contracts\TranslatableModel;

/**
 * Shared storage with translation states, on the "secondary" connection:
 * used with ContentTranslation and ContentTranslationState, which live
 * there too (a model and its translation rows share a connection).
 */
#[Translatable(['name', 'description'])]
class Estate extends Model implements TranslatableModel
{
    use HasSharedTableTranslations;
    use HasTranslationStates;

    protected $connection = 'secondary';

    protected $guarded = [];
}
