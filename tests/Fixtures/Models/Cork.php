<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Concerns\HasJsonTranslations;
use Tipi\Translations\Contracts\TranslatableModel;

/**
 * JSON storage without translation states: only single texts can be
 * translated, and every save publishes.
 */
#[Translatable(['name', 'description'])]
class Cork extends Model implements TranslatableModel
{
    use HasJsonTranslations;

    protected $guarded = [];
}
