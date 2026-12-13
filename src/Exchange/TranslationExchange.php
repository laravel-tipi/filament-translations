<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Exchange;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Filament\Content\InvalidTranslation;
use Tipi\Translations\Filament\Content\SegmentText;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Exceptions\TranslationConflictException;
use Tipi\Translations\Filament\TranslationEditor;
use ZipArchive;

/**
 * Exports translations to exchange files (XLIFF, CSV) and imports them
 * back, through the editor: what is exported is what the editor shows,
 * and what is imported is validated and saved as the editor saves.
 *
 * An import compares each text with the fingerprints it was exported
 * with: a source text that changed since, or a translation changed here
 * since, is a conflict and isn't written. Imports are planned first (what
 * would change), then applied.
 *
 * @internal
 */
final class TranslationExchange
{
    public const string XLIFF = 'xliff';

    public const string CSV = 'csv';

    public function __construct(
        private readonly TranslationEditor $config,
    ) {}

    /**
     * The units of the records' target locales at a position: every
     * segment, or only those that need work.
     *
     * @param  iterable<Model&TranslatableModel>  $records
     * @param  list<string>  $locales
     * @param  array<string, string>  $position
     * @return list<ExchangeUnit>
     */
    public function export(iterable $records, array $locales, array $position = [], bool $onlyNeedsWork = true): array
    {
        $units = [];

        foreach ($records as $record) {
            $editor = new RecordEditor($this->config, $record, $position);
            $at = $editor->dimensions() === [] ? [] : $editor->position();

            foreach ($locales as $locale) {
                if (! $editor->canTranslate($locale)) {
                    continue;
                }

                $stored = $editor->storedTexts($locale);

                foreach ($editor->segments($locale) as $key => $segment) {
                    $status = $editor->segmentStatus($locale, $segment);

                    if ($onlyNeedsWork && ! RecordEditor::needsWork($status)) {
                        continue;
                    }

                    $units[] = new ExchangeUnit(
                        model: $record->getMorphClass(),
                        record: (string) $record->getKey(),
                        locale: $locale,
                        position: $at,
                        segment: $key,
                        source: $segment->text,
                        target: $stored[$key] ?? null,
                        sourceHash: $segment->hash(),
                        targetHash: ExchangeUnit::hashOf($stored[$key] ?? null),
                        sourceLocale: $editor->sourceLocale()->code,
                        field: $segment->id(),
                        context: $editor->segmentLabel($segment),
                        status: $status,
                        recordTitle: $editor->recordTitle(),
                    );
                }
            }
        }

        return $units;
    }

    /**
     * A download of the units: one CSV; one XLIFF file per locale, zipped
     * when there are several.
     *
     * @param  list<ExchangeUnit>  $units
     */
    public static function download(array $units, string $format, string $name): StreamedResponse
    {
        $name .= '-'.now()->format('Y-m-d-His');

        if ($format === self::CSV) {
            return self::stream(Csv::write($units), "{$name}.csv", 'text/csv; charset=UTF-8');
        }

        $byLocale = [];

        foreach ($units as $unit) {
            $byLocale[$unit->locale][] = $unit;
        }

        if (count($byLocale) <= 1) {
            $locale = (string) array_key_first($byLocale);

            return self::stream(Xliff::write($units), "{$name}-{$locale}.xlf", 'application/x-xliff+xml');
        }

        $path = tempnam(sys_get_temp_dir(), 'tipi-xliff');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($byLocale as $locale => $localeUnits) {
            $zip->addFromString("{$name}-{$locale}.xlf", Xliff::write($localeUnits));
        }

        $zip->close();
        $content = (string) file_get_contents($path);
        unlink($path);

        return self::stream($content, "{$name}.zip", 'application/zip');
    }

    /**
     * Whether several locales can be downloaded as XLIFF (zipped).
     */
    public static function canZip(): bool
    {
        return class_exists(ZipArchive::class);
    }

    private static function stream(string $content, string $filename, string $type): StreamedResponse
    {
        return response()->streamDownload(function () use ($content): void {
            echo $content;
        }, $filename, ['Content-Type' => $type]);
    }

    /**
     * The units of an exchange file: by its extension, else by its
     * content (XML is XLIFF; anything else is read as CSV).
     *
     * @return list<ExchangeUnit>
     *
     * @throws InvalidExchangeFile
     */
    public static function read(string $filename, string $content): array
    {
        return match (strtolower(pathinfo($filename, PATHINFO_EXTENSION))) {
            'csv' => Csv::read($content),
            'xlf', 'xliff', 'xml' => Xliff::read($content),
            default => str_starts_with(ltrim(preg_replace('/^\x{FEFF}/u', '', $content) ?? $content), '<')
                ? Xliff::read($content)
                : Csv::read($content),
        };
    }

    /**
     * What importing the units into the query's records would do, per
     * record, locale and position: texts to write, and what is left alone
     * and why. Nothing is written.
     *
     * @param  Builder<Model>  $query  the records that may be imported into
     * @param  list<ExchangeUnit>  $units
     */
    public function plan(Builder $query, array $units): ImportPlan
    {
        $plan = new ImportPlan;
        $model = $query->getModel();
        $groups = [];

        foreach ($units as $unit) {
            if ($unit->model !== $model->getMorphClass() && $unit->model !== $model::class) {
                $plan->skip('model', $unit);

                continue;
            }

            $groups[$unit->record."\0".$unit->locale."\0".ExchangeUnit::positionKey($unit->position)][] = $unit;
        }

        $keys = array_values(array_unique(array_map(fn (array $group): string => $group[0]->record, $groups)));
        $records = $keys === [] ? collect() : (clone $query)->whereKey($keys)->get()->keyBy(fn (Model $record): string => (string) $record->getKey());

        foreach ($groups as $group) {
            $first = $group[0];
            $record = $records->get($first->record);

            if (! $record instanceof TranslatableModel) {
                $plan->skip('record', ...$group);

                continue;
            }

            $editor = new RecordEditor($this->config, $record, $first->position);

            // A position that isn't offered, or that the user can't edit at.
            if ($editor->dimensions() !== [] && $editor->position() !== array_intersect_key($first->position, $editor->position()) + $editor->position()) {
                $plan->skip('position', ...$group);

                continue;
            }

            if (! $editor->canTranslate($first->locale)) {
                $plan->skip('locale', ...$group);

                continue;
            }

            $entry = $plan->entry($first->record, $editor->recordTitle(), $first->locale, $editor->dimensions() === [] ? [] : $editor->position(), $editor->dimensions() === [] ? '' : $editor->positionLabel($editor->position()));
            $segments = $editor->segments($first->locale);
            $stored = $editor->storedTexts($first->locale);

            foreach ($group as $unit) {
                $segment = $segments[$unit->segment] ?? null;

                if ($segment === null) {
                    $entry->conflict($unit->field, 'segment');

                    continue;
                }

                $label = $editor->segmentLabel($segment);
                $target = self::loose($unit->target);
                $current = self::loose($stored[$unit->segment] ?? null);

                if ($target === null || $target === $current) {
                    $entry->unchanged++;

                    continue;
                }

                if ($segment->hash() !== $unit->sourceHash) {
                    $entry->conflict($label, 'source');

                    continue;
                }

                if (ExchangeUnit::hashOf($current) !== $unit->targetHash) {
                    $entry->conflict($label, 'changed');

                    continue;
                }

                try {
                    SegmentText::read($segment, $target, $editor->placeholders());
                } catch (InvalidTranslation $exception) {
                    $entry->invalid($label, $exception->getMessage());

                    continue;
                }

                $entry->texts[$unit->segment] = $target;
                $current === null ? $entry->added++ : $entry->changed++;
            }
        }

        return $plan;
    }

    /**
     * Write a plan's texts, record by record. A record that changed since
     * the plan is reported, not overwritten.
     *
     * @param  Builder<Model>  $query
     * @return array{written: int, failed: list<string>}
     */
    public function apply(Builder $query, ImportPlan $plan): array
    {
        $written = 0;
        $failed = [];
        $entries = array_filter($plan->entries, fn (ImportEntry $entry): bool => $entry->texts !== []);
        $keys = array_values(array_unique(array_map(fn (ImportEntry $entry): string => $entry->record, $entries)));
        $records = $keys === [] ? collect() : (clone $query)->whereKey($keys)->get()->keyBy(fn (Model $record): string => (string) $record->getKey());

        foreach ($entries as $entry) {
            $record = $records->get($entry->record);

            if (! $record instanceof TranslatableModel) {
                $failed[] = $entry->title;

                continue;
            }

            try {
                (new RecordEditor($this->config, $record, $entry->position))->importTexts($entry->locale, $entry->texts);
                $written += count($entry->texts);
            } catch (AuthorizationException|InvalidTranslation|TranslationConflictException) {
                $failed[] = $entry->title;
            }
        }

        return ['written' => $written, 'failed' => $failed];
    }

    private static function loose(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        return $text === '' ? null : $text;
    }
}
