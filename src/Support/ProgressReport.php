<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Support;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Enums\TranslationStatus;

/**
 * How many of a resource's records are complete and outdated in each
 * target locale, at a position: the dashboard widget's numbers. Counted
 * in PHP, as the status filter does, in chunks with translations eager
 * loaded; cached, as it grows with the number of records.
 *
 * Every offered locale is counted, whoever asks: the widget shows each
 * user the locales they may translate.
 *
 * @internal
 */
final class ProgressReport
{
    public const int CHUNK = 200;

    /**
     * @param  class-string<resource>  $resource
     * @param  array<string, string>  $position
     * @return array{total: int, locales: array<string, array{complete: int, outdated: int}>, position: array<string, string>, at: int}
     */
    public static function of(string $resource, array $position = [], int $cacheFor = 600, bool $fresh = false): array
    {
        $key = self::cacheKey($resource, $position);

        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, $cacheFor, fn (): array => self::compute($resource, $position));
    }

    /**
     * @param  class-string<resource>  $resource
     * @param  array<string, string>  $position
     */
    public static function cacheKey(string $resource, array $position): string
    {
        ksort($position);

        return 'tipi-filament-translations:progress:'.md5($resource.'|'.json_encode($position));
    }

    /**
     * @param  class-string<resource>  $resource
     * @param  array<string, string>  $position
     * @return array{total: int, locales: array<string, array{complete: int, outdated: int}>, position: array<string, string>, at: int}
     */
    public static function compute(string $resource, array $position = []): array
    {
        $model = $resource::getModel();
        $record = new $model;

        if (! $record instanceof TranslatableModel) {
            throw new LogicException("[{$model}] is not a translatable model.");
        }

        $config = $resource::getTranslationEditor();
        $modelEditor = (new RecordEditor($config, $record, $position))->forReporting();
        $position = $modelEditor->dimensions() === [] ? [] : $modelEditor->position();
        $locales = array_fill_keys($modelEditor->offeredLocales()->except($modelEditor->sourceLocale()->code)->keys()->all(), ['complete' => 0, 'outdated' => 0]);
        $schema = $modelEditor->schema();
        $total = 0;

        $query = $resource::getEloquentQuery()->withTranslations();

        if (Introspection::usesStates($record)) {
            $query->with('translationStates');
        }

        $query->chunkById(self::CHUNK, function (Collection $records) use (&$locales, &$total, $config, $position, $schema): void {
            foreach ($records as $record) {
                /** @var Model&TranslatableModel $record */
                $editor = (new RecordEditor($config, $record, $position))->forReporting()->useSchema($schema);
                $total++;

                foreach ($editor->progress()->all() as $code => $progress) {
                    if (! isset($locales[$code])) {
                        continue;
                    }

                    $locales[$code]['complete'] += (int) ($progress->status() === TranslationStatus::Complete && ! $progress->isOutdated());
                    $locales[$code]['outdated'] += (int) $progress->isOutdated();
                }
            }
        });

        return ['total' => $total, 'locales' => $locales, 'position' => $position, 'at' => now()->getTimestamp()];
    }
}
