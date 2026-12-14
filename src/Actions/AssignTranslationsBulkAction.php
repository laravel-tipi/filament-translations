<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Actions;

use Carbon\CarbonImmutable;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Tipi\Support\Locale;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Filament\Actions\Concerns\ExchangesTranslations;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Workflow\AssigneeFields;
use Tipi\Translations\Filament\Workflow\TranslationWorkflow;

/**
 * Assigns users locales of the selected records: adds them as assignees,
 * keeping the others. Needs the workflow tables
 * ([tipi.filament-translations.workflow.tables]); records and locales the
 * user may not assign are skipped.
 *
 *     ->toolbarActions([AssignTranslationsBulkAction::make()])
 */
class AssignTranslationsBulkAction extends BulkAction
{
    use ExchangesTranslations;

    public static function getDefaultName(): ?string
    {
        return 'assignTranslations';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('tipi-filament-translations::editor.assign.bulk'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->modalHeading(__('tipi-filament-translations::editor.assign.bulk'))
            ->modalSubmitActionLabel(__('tipi-filament-translations::editor.assign.save'))
            ->modalWidth('md')
            ->visible(fn (): bool => TranslationWorkflow::usesTables())
            ->deselectRecordsAfterCompletion()
            ->schema(fn (AssignTranslationsBulkAction $action): array => [
                CheckboxList::make('locales')
                    ->label(__('tipi-filament-translations::editor.assign.locales'))
                    ->options($action->getModelEditor()->locales()->except($action->getModelEditor()->sourceLocale()->code)->map(fn (Locale $locale): string => $locale->name)->all())
                    ->columns(2)
                    ->required(),
                ...AssigneeFields::make($action->getTranslationEditorConfig(), $action->getModelEditor()->record, null),
            ])
            ->action(fn (AssignTranslationsBulkAction $action, Collection $records, array $data) => $action->assign($records, $data));
    }

    /**
     * @param  Collection<int, Model>  $records
     * @param  array<string, mixed>  $data
     */
    protected function assign(Collection $records, array $data): void
    {
        $config = $this->getTranslationEditorConfig();
        $locales = array_map(strval(...), (array) ($data['locales'] ?? []));
        $users = array_values((array) ($data['assignees'] ?? []));
        $due = filled($data['due_at'] ?? null) ? CarbonImmutable::parse($data['due_at']) : null;
        $saved = 0;

        foreach ($records as $record) {
            if (! $record instanceof TranslatableModel) {
                continue;
            }

            $editor = new RecordEditor($config, $record);

            foreach ($locales as $locale) {
                if ($editor->canAssign($locale)) {
                    TranslationWorkflow::assign($editor, $locale, $users, $due, $data['comment'] ?? null);
                    $saved++;
                }
            }
        }

        Notification::make()
            ->status($saved === 0 ? 'warning' : 'success')
            ->title(trans_choice('tipi-filament-translations::editor.assign.bulk_saved', $saved, ['count' => $saved]))
            ->send();
    }
}
