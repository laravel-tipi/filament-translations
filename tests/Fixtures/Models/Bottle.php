<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Tipi\ContentDimensions\Attributes\Dimensional;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Concerns\HasJsonTranslations;
use Tipi\Translations\Concerns\HasTranslationStates;
use Tipi\Translations\Contracts\TranslatableModel;

/**
 * JSON storage, with translation states. The name varies by locale; the
 * label and the story by locale and market (Dimensions\MarketDimension).
 */
#[Translatable(['name', 'label', 'story'])]
#[Dimensional('market', ['label', 'story'])]
class Bottle extends Model implements TranslatableModel
{
    use HasJsonTranslations;
    use HasTranslationStates;

    protected $guarded = [];
}
