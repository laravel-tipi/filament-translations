<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Tipi\Translations\Filament\Workflow\Models\Concerns\BelongsToTranslatable;

/**
 * Who translates one locale of a record, assigned by whom, until when.
 * One row per assignee. Extend it and set
 * [tipi.filament-translations.workflow.assignment_model] to use another
 * table or connection.
 *
 * @property string $translatable_type
 * @property int|string $translatable_id
 * @property string $locale_code
 * @property string $assignee_id
 * @property string|null $assigned_by_id
 * @property CarbonImmutable|null $due_at
 * @property string|null $comment
 */
class TranslationAssignment extends Model
{
    use BelongsToTranslatable;

    protected $table = 'translation_assignments';

    protected $guarded = [];

    /**
     * @return BelongsTo<Model, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsToUser('assignee_id');
    }

    /**
     * @return BelongsTo<Model, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsToUser('assigned_by_id');
    }

    public function isOverdue(): bool
    {
        return $this->due_at !== null && $this->due_at->endOfDay()->isPast();
    }

    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_date',
        ];
    }
}
