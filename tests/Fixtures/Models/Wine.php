<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Concerns\HasTableTranslations;
use Tipi\Translations\Concerns\HasTranslationStates;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Concerns\InterceptsLocks;

/**
 * Table storage, with translation states.
 */
#[Translatable(['name', 'description', 'tasting', 'notes', 'content', 'internal_code'])]
class Wine extends Model implements TranslatableModel
{
    use HasTableTranslations, InterceptsLocks {
        InterceptsLocks::lockTranslationsForUpdate insteadof HasTableTranslations;
        HasTableTranslations::lockTranslationsForUpdate as private lockTranslationsInStorage;
    }
    use HasTranslationStates;

    protected $guarded = [];
}
