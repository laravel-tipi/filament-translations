<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Editor\Components;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tipi\Support\Locale;
use Tipi\Translations\Exceptions\TranslationLockException;
use Tipi\Translations\Filament\Actions\TranslateAction;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Exchange\TranslationExchange;
use Tipi\Translations\Filament\Support\LocaleProgress;
use Tipi\Translations\Models\TranslationState;

/**
 * The editor of one target locale: its header and actions, and a group
 * per attribute. Bound to translations.{locale}, dehydrated (validated,
 * saved) only when its texts changed.
 *
 * @internal
 */
final class LocalePanel extends Component
{
    protected string $view = 'tipi-filament-translations::components.locale-panel';

    private RecordEditor $editor;

    private Locale $locale;

    private ?Group $content = null;

    public static function make(RecordEditor $editor, Locale $locale): self
    {
        $panel = app(self::class);
        $panel->editor = $editor;
        $panel->locale = $locale;
        $panel->configure();

        $panel
            ->key('tipi-translation-panel-'.$locale->code)
            ->visible(fn (Get $get): bool => array_key_exists($locale->code, (array) $get(RecordEditor::LOADED)))
            ->childComponents(fn (): array => [$panel->content()], 'rows')
            ->childComponents([$panel->actions()], 'actions');

        return $panel;
    }

    private function content(): Group
    {
        $editor = $this->editor;
        $code = $this->locale->code;

        return $this->content ??= Group::make(function () use ($editor, $code): array {
            $groups = [];
            $shared = [];

            foreach ($editor->segmentsByAttribute($code) as $attribute => $segments) {
                $group = AttributeGroup::make($editor, $this->locale, $attribute, $segments);

                // Away from the default position, what is the same at
                // every position is out of the way.
                if ($editor->dimensions() !== [] && ! $editor->isDefaultPosition() && ! $editor->variesByPosition($attribute)) {
                    $shared[] = $group;
                } else {
                    $groups[] = $group;
                }
            }

            if ($shared !== []) {
                $groups[] = Section::make(__('tipi-filament-translations::editor.position.shared', [
                    'dimensions' => Str::lower(implode(__('tipi-filament-translations::editor.position.and'), $editor->dimensions())),
                ]))
                    ->description(__('tipi-filament-translations::editor.position.shared_description'))
                    ->collapsible()
                    ->collapsed()
                    ->compact()
                    ->key("tipi-translation-shared-{$code}")
                    ->extraAttributes(['class' => 'fi-tipi-tr-shared'])
                    ->schema($shared);
            }

            return $groups;
        })
            ->statePath(RecordEditor::TRANSLATIONS.'.'.$code)
            ->dehydrated(fn (Group $component): bool => $editor->isChanged($component->getRootContainer(), $code))
            ->validatedWhenNotDehydrated(false);
    }

    private function actions(): ActionGroup
    {
        $editor = $this->editor;
        $code = $this->locale->code;
        $panel = $this;

        $actions = [$this->copyAction(), $this->exportAction()];

        if ($editor->config->getMachineTranslation() !== null) {
            $actions[] = Action::make('suggestEmpty')
                ->label(__('tipi-filament-translations::editor.suggest.empty'))
                ->icon(Heroicon::OutlinedSparkles)
                ->authorize(fn (): bool => $editor->canSuggest($code))
                ->visible(fn (): bool => $panel->hasSegments())
                ->action(fn () => RecordEditor::notifySuggested($editor->suggest($panel->getRootContainer(), $code)));
        }

        if ($editor->supportsStates()) {
            $actions[] = Action::make('markCurrent')
                ->label(__('tipi-filament-translations::editor.actions.mark_current'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->authorize(fn (): bool => $editor->canTranslate($code))
                ->visible(fn (): bool => $panel->getProgress()->isOutdated())
                ->action(function (Action $action) use ($editor, $code): void {
                    try {
                        $editor->markCurrent($code);
                    } catch (TranslationLockException $exception) {
                        TranslateAction::sendLockedNotification($exception);

                        $action->halt();
                    }

                    $this->notify(__('tipi-filament-translations::editor.notifications.marked_current', ['locale' => $this->locale->name]));
                });

            $actions[] = Action::make('markOutdated')
                ->label(__('tipi-filament-translations::editor.actions.mark_outdated'))
                ->icon(Heroicon::OutlinedClock)
                ->authorize(fn (): bool => $editor->canTranslate($code))
                ->visible(fn (): bool => $panel->getProgress()->hasContent() && ! $panel->getProgress()->isOutdated())
                ->action(function () use ($editor, $code): void {
                    $editor->markOutdated($code);
                    $this->notify(__('tipi-filament-translations::editor.notifications.marked_outdated', ['locale' => $this->locale->name]));
                });

            if (($enum = TranslationState::statusEnum()) !== null) {
                $actions[] = Action::make('setWorkflowStatus')
                    ->label(__('tipi-filament-translations::editor.actions.set_status'))
                    ->icon(Heroicon::OutlinedTag)
                    ->authorize(fn (): bool => $editor->canTranslate($code))
                    ->modalWidth('md')
                    ->fillForm(fn (): array => ['status' => $panel->getProgress()->workflowStatus])
                    ->schema([
                        Select::make('status')
                            ->label(__('tipi-filament-translations::editor.actions.status'))
                            ->options($enum),
                    ])
                    ->action(function (array $data) use ($editor, $code, $enum): void {
                        $status = $data['status'] ?? null;
                        $editor->setWorkflowStatus($code, $status instanceof BackedEnum || $status === null ? $status : $enum::from($status));
                        $this->notify(__('tipi-filament-translations::editor.notifications.status_updated', ['locale' => $this->locale->name]));
                    });
            }
        }

        $actions[] = Action::make('deleteTranslation')
            ->label(__('tipi-filament-translations::editor.actions.delete'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (): string => __('tipi-filament-translations::editor.actions.delete_heading', ['locale' => $this->locale->name]))
            ->modalDescription(fn (): string => $editor->dimensions() === [] || $editor->isDefaultPosition()
                ? __('tipi-filament-translations::editor.actions.delete_description', [
                    'locale' => $this->locale->name,
                    'record' => $editor->recordTitle(),
                ])
                : __('tipi-filament-translations::editor.actions.delete_position_description', [
                    'locale' => $this->locale->name,
                    'record' => $editor->recordTitle(),
                    'position' => $editor->positionLabel($editor->position()),
                ]))
            ->modalSubmitActionLabel(__('tipi-filament-translations::editor.actions.delete'))
            ->authorize(fn (): bool => $editor->canDelete($code))
            ->visible(fn (): bool => $panel->getProgress()->hasContent())
            ->action(function () use ($editor, $code, $panel): void {
                $editor->deleteTranslation($code);
                $editor->reloadLocale($panel->getRootContainer(), $code);
                $this->notify(__('tipi-filament-translations::editor.notifications.deleted', ['locale' => $this->locale->name]));
            });

        return ActionGroup::make($actions)
            ->label(__('tipi-filament-translations::editor.actions.label', ['locale' => $this->locale->name]))
            ->icon(Heroicon::EllipsisVertical)
            ->color('gray')
            ->iconButton();
    }

    /**
     * Fill the fields from another locale, or another position: unsaved,
     * to review.
     */
    private function copyAction(): Action
    {
        $editor = $this->editor;
        $code = $this->locale->code;
        $panel = $this;

        $fields = [
            Select::make('from')
                ->label(__('tipi-filament-translations::editor.copy.from'))
                ->options(fn (): array => [
                    ...$editor->referenceOptions($code)
                        ->map(fn (Locale $locale): string => $locale->code === $editor->sourceLocale()->code
                            ? __('tipi-filament-translations::editor.reference.source', ['locale' => $locale->name])
                            : $locale->name)
                        ->all(),
                    // From another position: Russia like the EU.
                    ...($editor->dimensions() === [] ? [] : [$code => __('tipi-filament-translations::editor.copy.same', ['locale' => $this->locale->name])]),
                ])
                ->required()
                ->selectablePlaceholder(false),
        ];

        foreach ($editor->dimensions() as $dimension => $label) {
            $fields[] = Select::make('position.'.$dimension)
                ->label($label)
                ->options(fn (): array => $editor->dimensionValues($dimension))
                ->required()
                ->selectablePlaceholder(false);
        }

        $fields[] = Radio::make('fill')
            ->label(__('tipi-filament-translations::editor.copy.fill'))
            ->options([
                'empty' => __('tipi-filament-translations::editor.copy.fill_empty'),
                'all' => __('tipi-filament-translations::editor.copy.fill_all'),
            ])
            ->required();

        return Action::make('copyFrom')
            ->label(__('tipi-filament-translations::editor.copy.label'))
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->authorize(fn (): bool => $editor->canTranslate($code))
            ->visible(fn (): bool => $panel->hasSegments())
            ->modalHeading(fn (): string => __('tipi-filament-translations::editor.copy.heading', ['locale' => $this->locale->name]))
            ->modalDescription(__('tipi-filament-translations::editor.copy.description'))
            ->modalWidth('md')
            ->modalSubmitActionLabel(__('tipi-filament-translations::editor.copy.submit'))
            ->fillForm(fn (): array => [
                'from' => $editor->defaultReference($code),
                'position' => $editor->position(),
                'fill' => 'empty',
            ])
            ->schema($fields)
            ->action(function (array $data) use ($editor, $code, $panel): void {
                $copied = $editor->copyFrom(
                    $panel->getRootContainer(),
                    $code,
                    (string) ($data['from'] ?? ''),
                    is_array($data['position'] ?? null) ? array_map(strval(...), $data['position']) : null,
                    overwrite: ($data['fill'] ?? 'empty') === 'all',
                );

                $copied === 0
                    ? Notification::make()->warning()->title(__('tipi-filament-translations::editor.copy.nothing'))->send()
                    : $this->notify(trans_choice('tipi-filament-translations::editor.copy.copied', $copied, ['count' => $copied]));
            });
    }

    /**
     * Export this record's locale for a translation tool.
     */
    private function exportAction(): Action
    {
        $editor = $this->editor;
        $code = $this->locale->code;
        $panel = $this;

        return Action::make('exportTranslation')
            ->label(__('tipi-filament-translations::editor.exchange.export_locale'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->authorize(fn (): bool => $editor->canTranslate($code))
            ->visible(fn (): bool => $panel->hasSegments())
            ->modalHeading(fn (): string => __('tipi-filament-translations::editor.exchange.export_locale_heading', ['locale' => $this->locale->name]))
            ->modalSubmitActionLabel(__('tipi-filament-translations::editor.exchange.export_submit'))
            ->modalWidth('md')
            ->fillForm(['format' => TranslationExchange::XLIFF, 'only_needs_work' => true])
            ->schema([
                Radio::make('format')
                    ->label(__('tipi-filament-translations::editor.exchange.format'))
                    ->options([
                        TranslationExchange::XLIFF => __('tipi-filament-translations::editor.exchange.xliff'),
                        TranslationExchange::CSV => __('tipi-filament-translations::editor.exchange.csv'),
                    ])
                    ->required(),
                Toggle::make('only_needs_work')
                    ->label(__('tipi-filament-translations::editor.exchange.only_needs_work')),
            ])
            ->action(function (array $data) use ($editor, $code): ?StreamedResponse {
                $units = (new TranslationExchange($editor->config))->export(
                    [$editor->record],
                    [$code],
                    $editor->dimensions() === [] ? [] : $editor->position(),
                    (bool) ($data['only_needs_work'] ?? true),
                );

                if ($units === []) {
                    Notification::make()->warning()->title(__('tipi-filament-translations::editor.exchange.nothing_to_export'))->send();

                    return null;
                }

                return TranslationExchange::download(
                    $units,
                    ($data['format'] ?? null) === TranslationExchange::CSV ? TranslationExchange::CSV : TranslationExchange::XLIFF,
                    Str::kebab(class_basename($editor->record)).'-'.$editor->record->getKey(),
                );
            });
    }

    private function notify(string $title): void
    {
        Notification::make()->success()->title($title)->send();
    }

    public function getLocale(): Locale
    {
        return $this->locale;
    }

    /**
     * The position edited, for people, when attributes vary by it.
     */
    public function getPositionLabel(): ?string
    {
        return $this->editor->dimensions() === [] ? null : $this->editor->positionLabel($this->editor->position());
    }

    public function getProgress(): LocaleProgress
    {
        return $this->editor->localeProgress($this->locale->code);
    }

    public function isActive(): bool
    {
        return ($this->getRootContainer()->getRawState()[RecordEditor::LOCALE] ?? null) === $this->locale->code;
    }

    public function isComparison(): bool
    {
        return $this->editor->config->isComparison();
    }

    public function getReferenceLocale(): Locale
    {
        $code = $this->getRootContainer()->getRawState()[RecordEditor::REFERENCE] ?? null;
        $options = $this->editor->referenceOptions($this->locale->code);

        return is_string($code) && $options->has($code) ? $options->get($code) : $this->editor->sourceLocale();
    }

    public function getSourceLocale(): Locale
    {
        return $this->editor->sourceLocale();
    }

    /**
     * How many segments each filter shows: all, needs work, missing,
     * outdated and errors.
     *
     * @return array{all: int, needs-work: int, missing: int, outdated: int, errors: int, glossary?: int}
     */
    public function getFilterCounts(): array
    {
        $code = $this->locale->code;
        $root = $this->getRootContainer();
        $prefix = (filled($root->getStatePath()) ? $root->getStatePath().'.' : '').RecordEditor::TRANSLATIONS.'.'.$code.'.';
        $errors = $this->getLivewire()->getErrorBag();
        $conflicts = $this->editor->conflicts($root->getRawState(), $code)['segments'];
        $counts = ['all' => 0, 'needs-work' => 0, 'missing' => 0, 'outdated' => 0, 'errors' => 0];
        $glossary = $this->editor->config->hasGlossary();
        $texts = data_get($root->getRawState(), RecordEditor::TRANSLATIONS.'.'.$code);

        if ($glossary) {
            $counts['glossary'] = 0;
        }

        foreach ($this->editor->segments($code) as $key => $segment) {
            $status = $this->editor->segmentStatus($code, $segment);
            $problems = isset($conflicts[$key]) || $errors->has($prefix.$key);

            $counts['all']++;
            $counts['needs-work'] += (int) ($problems || RecordEditor::needsWork($status));
            $counts['missing'] += (int) ($status === 'missing');
            $counts['outdated'] += (int) in_array($status, ['outdated', 'inherited-outdated'], true);
            $counts['errors'] += (int) $problems;

            if ($glossary) {
                $text = is_array($texts) && is_string($texts[$key] ?? null) ? $texts[$key] : null;
                $counts['glossary'] += (int) ($this->editor->glossaryWarnings($code, $segment, $text) !== []);
            }
        }

        return $counts;
    }

    public function hasSegments(): bool
    {
        return $this->editor->segments($this->locale->code) !== [];
    }

    public function getNavigationStatePath(): string
    {
        $root = $this->getRootContainer()->getStatePath();

        return filled($root) ? $root.'.'.RecordEditor::LOCALE : RecordEditor::LOCALE;
    }
}
