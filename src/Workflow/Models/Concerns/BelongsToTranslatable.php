<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Tipi\Translations\Config\PolymorphicConfig;
use Tipi\Translations\Filament\Workflow\WorkflowConfig;
use Tipi\Translations\Support\MorphKeyType;

/**
 * A row about one locale of a translatable record, by a user.
 *
 * @mixin Model
 */
trait BelongsToTranslatable
{
    /**
     * @return MorphTo<Model, $this>
     */
    public function translatable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The rows of a record, or of one of its locales.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeForRecord(Builder $query, Model $record, ?string $locale = null): Builder
    {
        return $query
            ->where('translatable_type', $record->getMorphClass())
            ->where('translatable_id', self::translatableKey($record->getKey()))
            ->when($locale !== null, fn (Builder $query): Builder => $query->where('locale_code', $locale));
    }

    /**
     * A record key as the translatable_id column holds it.
     */
    public static function translatableKey(mixed $key): mixed
    {
        return resolve(PolymorphicConfig::class)->resolvedKeyType() === MorphKeyType::String ? (string) $key : $key;
    }

    /**
     * A user key as the user columns hold it.
     */
    public static function userKey(Model|int|string $user): string
    {
        return (string) ($user instanceof Model ? $user->getKey() : $user);
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    protected function belongsToUser(string $column): BelongsTo
    {
        return $this->belongsTo(WorkflowConfig::current()->userModel(), $column);
    }
}
