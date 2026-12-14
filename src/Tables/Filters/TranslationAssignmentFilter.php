<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tables\Filters;

use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Filament\Workflow\TranslationWorkflow;
use Tipi\Translations\Filament\Workflow\WorkflowConfig;

/**
 * "Assigned to me": the records with a locale assigned to the current
 * user. Needs the workflow tables.
 *
 *     ->filters([TranslationAssignmentFilter::make()])
 */
class TranslationAssignmentFilter extends Filter
{
    public static function getDefaultName(): ?string
    {
        return 'translation_assignment';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('tipi-filament-translations::editor.assign.filter'))
            ->toggle()
            ->visible(fn (): bool => TranslationWorkflow::usesTables())
            ->query(fn (Builder $query): Builder => $this->assignedToMe($query));
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected function assignedToMe(Builder $query): Builder
    {
        $user = TranslationWorkflow::currentUser();

        if ($user === null || ! TranslationWorkflow::usesTables()) {
            return $query->whereRaw('1 = 0');
        }

        $model = WorkflowConfig::current()->assignmentModel;

        // The keys first: the table may be on another connection, and
        // string keys don't compare with integer ones on every engine.
        $keys = $model::query()
            ->where('translatable_type', $query->getModel()->getMorphClass())
            ->where('assignee_id', $model::userKey($user))
            ->distinct()
            ->pluck('translatable_id')
            ->all();

        return $query->whereKey($keys);
    }
}
