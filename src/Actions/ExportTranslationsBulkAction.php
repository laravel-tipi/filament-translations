<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Actions;

use Closure;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tipi\Support\Locale;
use Tipi\Translations\Filament\Actions\Concerns\ExchangesTranslations;
use Tipi\Translations\Filament\Exchange\TranslationExchange;

/**
 * Exports the selected records' translations for translation agencies and
 * their tools: XLIFF 1.2 (one file per locale, zipped when there are
 * several) or CSV (one file). Only what needs work by default.
 *
 *     ->toolbarActions([ExportTranslationsBulkAction::make()])
 *
 * Exports run while the user waits, up to limit() records (500 by default).
 */
class ExportTranslationsBulkAction extends BulkAction
{
    use ExchangesTranslations;

    protected int|Closure $limit = 500;

    public static function getDefaultName(): ?string
    {
        return 'exportTranslations';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label(__('tipi-filament-translations::editor.exchange.export'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->modalHeading(__('tipi-filament-translations::editor.exchange.export_heading'))
            ->modalSubmitActionLabel(__('tipi-filament-translations::editor.exchange.export_submit'))
            ->modalWidth('md')
            ->fillForm(fn (ExportTranslationsBulkAction $action): array => [
                'locales' => $action->getModelEditor()->locales()->keys()->all(),
                'position' => $action->getModelEditor()->defaultPosition(),
                'format' => TranslationExchange::XLIFF,
                'only_needs_work' => true,
            ])
            ->schema(fn (ExportTranslationsBulkAction $action): array => $action->getExportSchema())
            ->action(fn (ExportTranslationsBulkAction $action, Collection $records, array $data): ?StreamedResponse => $action->export($records, $data));
    }

    /**
     * Export at most this many records at once.
     */
    public function limit(int|Closure $limit): static
    {
        $this->limit = $limit;

        return $this;
    }

    public function getLimit(): int
    {
        return (int) $this->evaluate($this->limit);
    }

    /**
     * @return array<Component>
     */
    protected function getExportSchema(): array
    {
        $editor = $this->getModelEditor();

        return [
            CheckboxList::make('locales')
                ->label(__('tipi-filament-translations::editor.exchange.locales'))
                ->options($editor->locales()->map(fn (Locale $locale): string => $locale->name)->all())
                ->columns(2)
                ->required(),
            ...array_map(
                fn (string $dimension, string $label): Select => Select::make('position.'.$dimension)
                    ->label($label)
                    ->options($editor->dimensionValues($dimension))
                    ->selectablePlaceholder(false)
                    ->required(),
                array_keys($editor->dimensions()),
                $editor->dimensions(),
            ),
            Radio::make('format')
                ->label(__('tipi-filament-translations::editor.exchange.format'))
                ->options([
                    TranslationExchange::XLIFF => __('tipi-filament-translations::editor.exchange.xliff'),
                    TranslationExchange::CSV => __('tipi-filament-translations::editor.exchange.csv'),
                ])
                ->required(),
            Toggle::make('only_needs_work')
                ->label(__('tipi-filament-translations::editor.exchange.only_needs_work')),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function export(Collection $records, array $data): ?StreamedResponse
    {
        if ($records->count() > $this->getLimit()) {
            Notification::make()->danger()->title(__('tipi-filament-translations::editor.exchange.too_many', ['limit' => $this->getLimit()]))->send();

            return null;
        }

        $editor = $this->getModelEditor();
        $locales = array_values(array_intersect($editor->locales()->keys()->all(), array_map(strval(...), (array) ($data['locales'] ?? []))));
        $format = ($data['format'] ?? null) === TranslationExchange::CSV ? TranslationExchange::CSV : TranslationExchange::XLIFF;

        if ($format === TranslationExchange::XLIFF && count($locales) > 1 && ! TranslationExchange::canZip()) {
            Notification::make()->danger()->title(__('tipi-filament-translations::editor.exchange.no_zip'))->send();

            return null;
        }

        $position = is_array($data['position'] ?? null) ? array_map(strval(...), $data['position']) : [];
        $units = $this->getExchange()->export($records, $locales, $position, (bool) ($data['only_needs_work'] ?? true));

        if ($units === []) {
            Notification::make()->warning()->title(__('tipi-filament-translations::editor.exchange.nothing_to_export'))->send();

            return null;
        }

        return TranslationExchange::download($units, $format, Str::kebab(class_basename($editor->record)).'-translations');
    }
}
