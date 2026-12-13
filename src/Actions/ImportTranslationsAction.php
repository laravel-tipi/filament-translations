<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Actions;

use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Tipi\Translations\Filament\Actions\Concerns\ExchangesTranslations;
use Tipi\Translations\Filament\Exchange\ImportPlan;
use Tipi\Translations\Filament\Exchange\InvalidExchangeFile;
use Tipi\Translations\Filament\Exchange\TranslationExchange;

/**
 * Imports translations from exchange files (XLIFF, CSV) exported by
 * ExportTranslationsBulkAction, into the table's records. A preview shows
 * what would change before anything is written. Texts are saved as the
 * editor saves them; a text whose source changed since the export, or
 * that was changed here since, is a conflict and isn't written.
 *
 *     ->headerActions([ImportTranslationsAction::make()])
 */
class ImportTranslationsAction extends Action
{
    use ExchangesTranslations;

    public static function getDefaultName(): ?string
    {
        return 'importTranslations';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('tipi-filament-translations::editor.exchange.import'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalHeading(__('tipi-filament-translations::editor.exchange.import_heading'))
            ->modalSubmitActionLabel(__('tipi-filament-translations::editor.exchange.import_submit'))
            ->modalWidth('2xl')
            ->steps(fn (ImportTranslationsAction $action): array => [
                Step::make('files')
                    ->label(__('tipi-filament-translations::editor.exchange.files_step'))
                    ->schema([
                        FileUpload::make('files')
                            ->label(__('tipi-filament-translations::editor.exchange.files'))
                            ->helperText(__('tipi-filament-translations::editor.exchange.files_help'))
                            ->multiple()
                            ->storeFiles(false)
                            ->required(),
                    ]),
                Step::make('review')
                    ->label(__('tipi-filament-translations::editor.exchange.review_step'))
                    ->schema([
                        View::make('tipi-filament-translations::exchange.import-preview')
                            ->viewData(fn (Get $get): array => $action->planFiles($get('files'))),
                    ]),
            ])
            ->action(function (ImportTranslationsAction $action, array $data): void {
                $action->import($data['files'] ?? []);
            });
    }

    /**
     * Read the uploaded files and plan the import.
     *
     * @return array{plan: ImportPlan, errors: list<string>}
     */
    public function planFiles(mixed $files): array
    {
        $units = [];
        $errors = [];

        foreach (is_array($files) ? $files : [$files] as $file) {
            if (! $file instanceof TemporaryUploadedFile) {
                continue;
            }

            try {
                $units = [...$units, ...TranslationExchange::read($file->getClientOriginalName(), (string) $file->get())];
            } catch (InvalidExchangeFile $exception) {
                $errors[] = $file->getClientOriginalName().': '.$exception->getMessage();
            }
        }

        return ['plan' => $this->getExchange()->plan($this->getTableQuery(), $units), 'errors' => $errors];
    }

    protected function import(mixed $files): void
    {
        ['plan' => $plan] = $this->planFiles($files);

        if ($plan->writes() === 0) {
            Notification::make()->warning()->title(__('tipi-filament-translations::editor.exchange.nothing_to_import'))->send();

            return;
        }

        ['written' => $written, 'failed' => $failed] = $this->getExchange()->apply($this->getTableQuery(), $plan);

        $notification = Notification::make()
            ->title(trans_choice('tipi-filament-translations::editor.exchange.imported', $written, ['count' => $written]));

        $failed === []
            ? $notification->success()
            : $notification->warning()->body(__('tipi-filament-translations::editor.exchange.import_failed', ['records' => implode(', ', array_unique($failed))]));

        $notification->send();
    }
}
