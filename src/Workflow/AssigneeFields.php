<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Workflow;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Filament\TranslationEditor;

/**
 * The fields of an assignment: assignees, due date, comment.
 *
 * @internal
 */
final class AssigneeFields
{
    /**
     * @return list<Select|DatePicker|Textarea>
     */
    public static function make(TranslationEditor $config, Model $record, ?string $locale): array
    {
        $users = fn (): Builder|iterable => $config->getAssignableUsers($record, $locale);
        $label = fn (Model $user): string => TranslationWorkflow::userName($user);
        $assignees = Select::make('assignees')
            ->label(__('tipi-filament-translations::editor.assign.assignees'))
            ->multiple()
            ->searchable();

        if ($users() instanceof Builder) {
            $assignees
                ->getSearchResultsUsing(function (string $search) use ($users, $label, $config): array {
                    $query = $users();
                    $columns = $config->getAssigneeSearchColumns();

                    if ($columns !== [] && trim($search) !== '') {
                        // Case-insensitive on every engine.
                        $operator = $query instanceof EloquentBuilder && $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

                        $query->where(function (Builder $query) use ($columns, $search, $operator): void {
                            foreach ($columns as $column) {
                                $query->orWhere($column, $operator, '%'.addcslashes(trim($search), '%_\\').'%');
                            }
                        });
                    }

                    return $query->limit(50)->get()->mapWithKeys(fn (Model $user): array => [(string) $user->getKey() => $label($user)])->all();
                })
                ->getOptionLabelsUsing(fn (array $values): array => $users()->whereKey($values)->get()->mapWithKeys(fn (Model $user): array => [(string) $user->getKey() => $label($user)])->all());
        } else {
            $assignees->options(fn (): array => collect([...$users()])
                ->filter(fn (mixed $user): bool => $user instanceof Model)
                ->mapWithKeys(fn (Model $user): array => [(string) $user->getKey() => $label($user)])
                ->all());
        }

        return [
            $assignees,
            DatePicker::make('due_at')
                ->label(__('tipi-filament-translations::editor.assign.due_at')),
            Textarea::make('comment')
                ->label(__('tipi-filament-translations::editor.assign.comment'))
                ->rows(3),
        ];
    }
}
