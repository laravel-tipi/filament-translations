<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tables\Columns;

use Closure;
use Filament\Tables\Columns\Column;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Filament\Actions\TranslateAction;
use Tipi\Translations\Filament\Content\ContentSchema;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Support\Introspection;
use Tipi\Translations\Filament\Support\LocaleProgress;
use Tipi\Translations\Filament\Tables\Filters\TranslationStatusFilter;
use Tipi\Translations\Filament\TranslationEditor;
use Tipi\Translations\Filament\Workflow\Models\TranslationAssignment;
use Tipi\Translations\Filament\Workflow\TranslationWorkflow;

/**
 * Each locale's translation progress for a record, as compact badges that
 * open the editor at that locale through the table's TranslateAction.
 * With more locales than the limit, one summary badge is shown instead.
 *
 * Eager loads translations (and translation states) for the table, so the
 * column costs no queries per row.
 */
class TranslationsColumn extends Column
{
    protected string $view = 'tipi-filament-translations::tables.translations-column';

    protected int|Closure $limit = TranslationEditor::TABS_LIMIT + 1;

    protected string $actionName = 'translate';

    protected ?TranslationEditor $editorConfig = null;

    /**
     * @var list<string>|null
     */
    protected ?ContentSchema $contentSchema = null;

    /**
     * @var array<string, string>|Closure|null
     */
    protected array|Closure|null $position = null;

    /**
     * Assignments by record key and locale, and the keys read.
     *
     * @var array<string, array<string, list<TranslationAssignment>>>
     */
    protected array $assignments = [];

    /**
     * @var array<string, true>
     */
    protected array $assignmentsRead = [];

    public static function make(?string $name = 'translations'): static
    {
        return parent::make($name ?? 'translations');
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The badges are links and buttons of their own: the cell must not
        // be wrapped in the row's record link.
        $this
            ->label(__('tipi-filament-translations::editor.column.label'))
            ->disabledClick();
    }

    /**
     * Show one badge per locale up to this many locales, a summary above.
     */
    public function limit(int|Closure $limit): static
    {
        $this->limit = $limit;

        return $this;
    }

    /**
     * The name of the table action the badges open. Default: "translate".
     */
    public function translateAction(string $name): static
    {
        $this->actionName = $name;

        return $this;
    }

    /**
     * Report progress at this position, for attributes that vary by other
     * dimensions than the locale: dimension => value. By default, the
     * position of the table's TranslationStatusFilter, else the default
     * position.
     *
     * @param  array<string, string>|Closure|null  $position
     */
    public function position(array|Closure|null $position): static
    {
        $this->position = $position;

        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getPosition(): array
    {
        $position = $this->evaluate($this->position);

        if (is_array($position)) {
            return array_map(strval(...), $position);
        }

        foreach ($this->getTable()->getFilters() as $filter) {
            if ($filter instanceof TranslationStatusFilter) {
                return $filter->getPosition();
            }
        }

        return [];
    }

    public function getLimit(): int
    {
        return (int) $this->evaluate($this->limit);
    }

    public function applyEagerLoading(Builder|Relation $query): Builder|Relation
    {
        $query = parent::applyEagerLoading($query);
        $model = $query->getModel();

        if ($model instanceof TranslatableModel && $query instanceof Builder) {
            $query->withTranslations();
        }

        if (Introspection::usesStates($model) && ! array_key_exists('translationStates', $query->getEagerLoads())) {
            $query->with('translationStates');
        }

        return $query;
    }

    /**
     * @return list<array{progress: LocaleProgress, href: string|null, click: string|null, assignees: list<array{name: string, initials: string}>}>
     */
    public function getItems(): array
    {
        $record = $this->getRecord();

        if (! $record instanceof TranslatableModel) {
            return [];
        }

        $editor = $this->getRecordEditor($record);
        $assignments = $this->getAssignments($record);

        return $editor->progress()->all()
            ->map(fn (LocaleProgress $progress): array => [
                'progress' => $progress,
                ...$this->getLink($record, $progress->locale->code),
                'assignees' => array_map(function (TranslationAssignment $assignment): array {
                    $name = TranslationWorkflow::userName($assignment->assignee);

                    return ['name' => $name, 'initials' => TranslationWorkflow::initials($name)];
                }, $assignments[$progress->locale->code] ?? []),
            ])
            ->values()
            ->all();
    }

    /**
     * The record's assignments by locale, read for the table's page of
     * records at once (workflow tables only).
     *
     * @return array<string, list<TranslationAssignment>>
     */
    protected function getAssignments(Model $record): array
    {
        if (! TranslationWorkflow::usesTables()) {
            return [];
        }

        $key = (string) $record->getKey();

        if (! isset($this->assignmentsRead[$key])) {
            // The table's page of records at once, with this record.
            $records = $this->assignmentsRead === [] ? $this->getTable()->getRecords() : [];
            $keys = collect($records instanceof Paginator || $records instanceof CursorPaginator ? $records->items() : $records)
                ->map(fn (Model $record): string => (string) $record->getKey())
                ->push($key)
                ->unique()
                ->values()
                ->all();

            $this->assignments += TranslationWorkflow::assignmentsOf($record, $keys);
            $this->assignmentsRead += array_fill_keys($keys, true);
        }

        return $this->assignments[(string) $record->getKey()] ?? [];
    }

    /**
     * @return array{href: string|null, click: string|null}
     */
    public function getLink(Model $record, ?string $locale): array
    {
        $action = $this->getTable()->getAction($this->actionName);

        if ($action === null) {
            return ['href' => null, 'click' => null];
        }

        $position = $this->getPosition();
        $action = $action(array_filter(['locale' => $locale, 'position' => $position]))->record($record);

        if (! $action->isVisible()) {
            return ['href' => null, 'click' => null];
        }

        $url = $action->getUrl();

        return ['href' => $url, 'click' => $url === null ? $action->getLivewireClickHandler() : null];
    }

    /**
     * @param  Model&TranslatableModel  $record
     */
    protected function getRecordEditor(Model $record): RecordEditor
    {
        $editor = new RecordEditor($this->getEditorConfig(), $record, $this->getPosition());

        // The form is read once for the table, not for every row.
        $this->contentSchema ??= $editor->schema();

        return $editor->useSchema($this->contentSchema);
    }

    protected function getEditorConfig(): TranslationEditor
    {
        if ($this->editorConfig !== null) {
            return $this->editorConfig;
        }

        $resource = Introspection::translatableResourceOf($this->getLivewire());

        if ($resource !== null) {
            return $this->editorConfig = $resource::getTranslationEditor();
        }

        $action = $this->getTable()->getAction($this->actionName);

        if ($action instanceof TranslateAction) {
            return $this->editorConfig = $action->getEditorConfig();
        }

        return $this->editorConfig = TranslationEditor::make();
    }
}
