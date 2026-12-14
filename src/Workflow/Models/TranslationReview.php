<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tipi\Translations\Filament\Workflow\Models\Concerns\BelongsToTranslatable;

/**
 * One step of a locale's review: submitted, approved or changes
 * requested, by whom, with an optional comment. Extend it and set
 * [tipi.filament-translations.workflow.review_model] to use another table
 * or connection.
 *
 * @property string $translatable_type
 * @property int|string $translatable_id
 * @property string $locale_code
 * @property string $event
 * @property string|null $user_id
 * @property string|null $comment
 * @property CarbonImmutable $created_at
 */
class TranslationReview extends Model
{
    use BelongsToTranslatable;

    public const string SUBMITTED = 'submitted';

    public const string APPROVED = 'approved';

    public const string CHANGES_REQUESTED = 'changes_requested';

    protected $table = 'translation_reviews';

    protected $guarded = [];

    /**
     * @return BelongsTo<Model, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsToUser('user_id');
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
