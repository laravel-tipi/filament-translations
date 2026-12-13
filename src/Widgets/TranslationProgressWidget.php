<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Widgets;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Support\Introspection;
use Tipi\Translations\Filament\Support\ProgressReport;
use Tipi\Translations\Filament\Tables\Filters\TranslationStatusFilter;

/**
 * Translation progress across resources: for each resource and target
 * locale, how many records are complete and how many outdated, each
 * linking to the resource's table filtered so. Counts are cached (10
 * minutes by default) and can be refreshed; translations:progress --warm
 * fills the cache from the scheduler.
 *
 *     ->widgets([TranslationProgressWidget::class])
 *     TranslationProgressWidget::make(['resources' => [WineResource::class], 'cacheFor' => 3600])
 */
class TranslationProgressWidget extends Widget
{
    protected string $view = 'tipi-filament-translations::widgets.translation-progress';

    protected int|string|array $columnSpan = 'full';

    /**
     * @var list<class-string<resource>>|null the panel's translatable resources when null
     */
    public ?array $resources = null;

    /**
     * Seconds the counts are kept.
     */
    public int $cacheFor = 600;

    /**
     * The position, for attributes that vary by other dimensions.
     *
     * @var array<string, string>
     */
    public array $position = [];

    /**
     * Whether the next render counts again instead of reading the cache.
     */
    protected bool $fresh = false;

    public function refresh(): void
    {
        $this->fresh = true;
    }

    /**
     * @return list<class-string<resource>>
     */
    public function getResources(): array
    {
        $resources = $this->resources ?? (Filament::getCurrentPanel()?->getResources() ?? []);

        return array_values(array_filter($resources, fn (string $resource): bool => Introspection::isTranslatable($resource) && $resource::canViewAny()));
    }

    /**
     * The rows: each resource's counts in the locales the user may
     * translate.
     *
     * @return list<array{resource: class-string<resource>, label: string, total: int, locales: array<string, array{name: string, complete: int, outdated: int, complete_url: string|null, outdated_url: string|null}>}>
     */
    public function getRows(): array
    {
        $rows = [];

        foreach ($this->getResources() as $resource) {
            $editor = $this->getModelEditor($resource);
            $position = array_intersect_key($this->position, $editor->dimensions());
            $report = ProgressReport::of($resource, $position, $this->cacheFor, $this->fresh);
            $locales = [];

            foreach ($editor->locales() as $code => $locale) {
                $counts = $report['locales'][$code] ?? ['complete' => 0, 'outdated' => 0];

                $locales[$code] = [
                    'name' => $locale->name,
                    'complete' => $counts['complete'],
                    'outdated' => $counts['outdated'],
                    'complete_url' => $this->getFilterUrl($resource, $code, TranslationStatusFilter::COMPLETE, $report['position']),
                    'outdated_url' => $counts['outdated'] > 0 ? $this->getFilterUrl($resource, $code, TranslationStatusFilter::OUTDATED, $report['position']) : null,
                ];
            }

            $rows[] = ['resource' => $resource, 'label' => $resource::getTitleCasePluralModelLabel(), 'total' => $report['total'], 'locales' => $locales];
        }

        $this->fresh = false;

        return $rows;
    }

    /**
     * The dimensions other than the locale of the resources' models, with
     * their values: dimension => [label, values].
     *
     * @return array<string, array{label: string, values: array<string, string>}>
     */
    public function getDimensions(): array
    {
        $dimensions = [];

        foreach ($this->getResources() as $resource) {
            $editor = $this->getModelEditor($resource);

            foreach ($editor->dimensions() as $dimension => $label) {
                $dimensions[$dimension] ??= ['label' => $label, 'values' => $editor->dimensionValues($dimension)];
            }
        }

        return $dimensions;
    }

    /**
     * @param  class-string<resource>  $resource
     */
    protected function getModelEditor(string $resource): RecordEditor
    {
        $model = $resource::getModel();
        /** @var Model&TranslatableModel $record */
        $record = new $model;

        return new RecordEditor($resource::getTranslationEditor(), $record);
    }

    /**
     * @param  class-string<resource>  $resource
     * @param  array<string, string>  $position
     */
    protected function getFilterUrl(string $resource, string $locale, string $status, array $position): ?string
    {
        if (! $resource::hasPage('index')) {
            return null;
        }

        return $resource::getUrl('index', ['filters' => [TranslationStatusFilter::getDefaultName() => array_filter([
            'locale' => $locale,
            'status' => $status,
            'position' => $position === [] ? null : $position,
        ])]]);
    }
}
