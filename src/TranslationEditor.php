<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament;

use BackedEnum;
use Closure;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Tipi\Translations\Filament\Content\SegmentText;
use Tipi\Translations\Filament\Contracts\Glossary;
use Tipi\Translations\Filament\Contracts\TranslationProvider;
use Tipi\Translations\Filament\Enums\EditorLayout;
use Tipi\Translations\Filament\Enums\EditorPresentation;
use Tipi\Translations\Filament\Enums\LocaleNavigation;
use Tipi\Translations\Filament\MachineTranslation\CallbackProvider;
use Tipi\Translations\Filament\Workflow\ReviewStatuses;
use Tipi\Translations\Filament\Workflow\WorkflowConfig;

/**
 * How a record's translations are edited: where the editor opens
 * (presentation), how it arranges fields (layout), how editors switch
 * locales (navigation), which locales it offers and which form it uses.
 *
 * Presentation and layout are independent: every combination uses the same
 * form, locales, validation and persistence.
 *
 *     $editor->page()->comparison();
 *     $editor->modal()->localeTabs();
 *
 * Defaults: a modal with the comparison layout, editing the locales of
 * Localization's default context. A panel changes the defaults with
 * FilamentTranslationsPlugin::editor(), a resource with translationEditor(),
 * and a single action with TranslateAction::editor().
 */
final class TranslationEditor
{
    /**
     * Up to this many locales, automatic navigation uses tabs.
     */
    public const int TABS_LIMIT = 5;

    private EditorPresentation $presentation = EditorPresentation::Modal;

    private EditorLayout $layout = EditorLayout::Comparison;

    private ?LocaleNavigation $navigation = null;

    private ?Closure $form = null;

    /**
     * @var class-string<resource>|null
     */
    private ?string $resource = null;

    private ?string $context = null;

    /**
     * @var list<string>|Closure|null
     */
    private array|Closure|null $locales = null;

    private bool $hasInactiveLocales = false;

    private string|Closure|null $sourceLocale = null;

    /**
     * @var list<string>|null
     */
    private ?array $placeholders = null;

    private ?string $itemKey = 'id';

    /**
     * @var array<string, list<string>>
     */
    private array $customBlocks = [];

    /**
     * @var bool|Closure(Model, string): bool
     */
    private bool|Closure $partialPublishing = false;

    private bool $lengthHints = true;

    private ?TranslationProvider $machineTranslation = null;

    private Glossary|Closure|null $glossary = null;

    private bool|Closure $review = false;

    private ?ReviewStatuses $reviewStatuses = null;

    private ?Closure $reviewers = null;

    private ?Closure $assignableUsers = null;

    /**
     * @var list<string>
     */
    private array $assigneeSearchColumns = ['name', 'email'];

    /**
     * @var array<string, array<string, string>|Closure>
     */
    private array $dimensionValues = [];

    /**
     * @var array<string, string>|Closure|null
     */
    private array|Closure|null $defaultPosition = null;

    /**
     * A new editor with the current panel's defaults applied.
     */
    public static function make(): self
    {
        $editor = new self;

        $panel = Filament::getCurrentPanel();

        if ($panel?->hasPlugin(FilamentTranslationsPlugin::ID)) {
            /** @var FilamentTranslationsPlugin $plugin */
            $plugin = $panel->getPlugin(FilamentTranslationsPlugin::ID);

            return $plugin->configureEditor($editor);
        }

        return $editor;
    }

    /**
     * Open the editor on the resource's translation page.
     */
    public function page(): self
    {
        $this->presentation = EditorPresentation::Page;

        return $this;
    }

    /**
     * Open the editor in a modal.
     */
    public function modal(): self
    {
        $this->presentation = EditorPresentation::Modal;

        return $this;
    }

    /**
     * Open the editor in a modal that slides over from the side.
     */
    public function slideOver(): self
    {
        $this->presentation = EditorPresentation::SlideOver;

        return $this;
    }

    /**
     * Edit each target field beside the same field of a read-only source
     * locale. Target locales are switched with tabs or a select; by default
     * tabs up to five locales.
     */
    public function comparison(?LocaleNavigation $navigation = null): self
    {
        $this->layout = EditorLayout::Comparison;
        $this->navigation = $navigation;

        return $this;
    }

    /**
     * Edit one locale at a time, switching locales with tabs.
     */
    public function localeTabs(): self
    {
        $this->layout = EditorLayout::LocaleFocused;
        $this->navigation = LocaleNavigation::Tabs;

        return $this;
    }

    /**
     * Edit one locale at a time, switching locales with a select.
     */
    public function localeSelect(): self
    {
        $this->layout = EditorLayout::LocaleFocused;
        $this->navigation = LocaleNavigation::Select;

        return $this;
    }

    /**
     * The translation form: standard Filament components named after
     * translatable attributes. Called once per locale.
     *
     *     fn (Schema $schema, Locale $locale): Schema => $schema->components([...])
     *
     * Resources using the Translatable concern set it from translationForm().
     */
    public function form(Closure $form): self
    {
        $this->form = $form;

        return $this;
    }

    /**
     * The resource the edited records belong to: it provides the page,
     * record titles and the fallback authorization.
     *
     * @param  class-string<resource>|null  $resource
     */
    public function resource(?string $resource): self
    {
        if ($resource !== null && ! is_subclass_of($resource, Resource::class)) {
            throw new LogicException("[{$resource}] is not a Filament resource.");
        }

        $this->resource = $resource;

        return $this;
    }

    /**
     * The locale context the content is published in: its locales are
     * offered by default, its default is the default source, and fallback
     * status is resolved as its readers see it. Defaults to Localization's
     * default context. This is independent of the panel's interface locale.
     */
    public function context(?string $context): self
    {
        $this->context = $context;

        return $this;
    }

    /**
     * The locales to edit, in place of the context's locales. Any locale in
     * the registry may be listed, active or not.
     *
     * @param  list<string>|Closure(Model): list<string>|null  $locales
     */
    public function locales(array|Closure|null $locales): self
    {
        $this->locales = $locales;

        return $this;
    }

    /**
     * Also offer inactive locales, to prepare content before a locale goes
     * live. They are marked as inactive in the editor.
     */
    public function inactiveLocales(bool $condition = true): self
    {
        $this->hasInactiveLocales = $condition;

        return $this;
    }

    /**
     * The canonical source locale: the language content is authored in.
     * Its content decides what there is to translate, and the structure
     * translations keep. The global default locale by default; a closure
     * can choose per record. Translators can show another language beside
     * the target, but that never changes what is translated.
     *
     * @param  string|Closure(Model): ?string|null  $locale
     */
    public function sourceLocale(string|Closure|null $locale): self
    {
        $this->sourceLocale = $locale;

        return $this;
    }

    /**
     * Placeholders translations must keep, as regular expressions. By
     * default {{ name }}, {name}, :name and %s. An empty list checks none.
     *
     * @param  list<string>|null  $patterns
     */
    public function placeholders(?array $patterns): self
    {
        $this->placeholders = $patterns === null ? null : array_values($patterns);

        return $this;
    }

    /**
     * The key of the id field of repeater and builder items ("id" by
     * default). Items with an id keep their translations when the source
     * adds, removes or reorders items; others are matched by position.
     */
    public function itemKey(?string $key): self
    {
        $this->itemKey = $key;

        return $this;
    }

    /**
     * The texts in rich editor custom blocks: block id => the config keys
     * that hold text (dot notation for nested keys), [] for none. A custom
     * block with text that isn't declared makes its field untranslatable,
     * so its text is never left out unnoticed.
     *
     * @param  array<string, list<string>>  $blocks
     */
    public function customBlocks(array $blocks): self
    {
        $this->customBlocks = array_map(fn (array $keys): array => array_values(array_map(strval(...), $keys)), $blocks);

        return $this;
    }

    /**
     * Publish translations text by text, instead of only once an
     * attribute is completely translated. Readers get each plain text as
     * soon as it is translated, and null in its place while it isn't: show
     * missing texts with your own fallback, field by field.
     *
     * Documents (Markdown, rich text) are still published whole, once all
     * of their texts are translated, and texts translated from a source
     * text that changed since are never shown before they are updated or
     * confirmed. What can't be published yet stays in a draft. A closure
     * can decide per record and attribute.
     *
     *     $editor->partialPublishing(fn (Page $page, string $attribute): bool => $attribute === 'content');
     *
     * Attributes with several texts need translation states
     * (HasTranslationStates) for their drafts.
     *
     * @param  bool|Closure(Model, string): bool  $condition
     */
    public function partialPublishing(bool|Closure $condition = true): self
    {
        $this->partialPublishing = $condition;

        return $this;
    }

    /**
     * Show a live character count under plain-text fields: against the
     * field's maximum length, or beside the source's length, with a hint
     * when a translation is much longer or shorter than its source. On by
     * default; hints never block saving.
     */
    public function lengthHints(bool $condition = true): self
    {
        $this->lengthHints = $condition;

        return $this;
    }

    public function hasLengthHints(): bool
    {
        return $this->lengthHints;
    }

    /**
     * Suggest translations with a machine translation provider: Suggest
     * on each row, Suggest for empty fields in a locale's actions.
     * Suggestions go into the fields as unsaved changes, marked until
     * edited or saved; nothing is saved without the translator.
     *
     *     $editor->machineTranslation(new DeepLProvider(config('services.deepl.key')));
     *     $editor->machineTranslation(fn (array $texts, string $from, string $to): array => ...);
     *
     * @param  TranslationProvider|(Closure(list<string>, string, string): list<string|null>)|null  $provider
     */
    public function machineTranslation(TranslationProvider|Closure|null $provider): self
    {
        $this->machineTranslation = $provider instanceof Closure ? new CallbackProvider($provider) : $provider;

        return $this;
    }

    public function getMachineTranslation(): ?TranslationProvider
    {
        return $this->machineTranslation;
    }

    /**
     * The terms translations must keep, checked as warnings: term => its
     * allowed translations, or false to keep it as is.
     *
     *     $editor->glossary(fn (Model $record, string $from, string $to): array => [
     *         'Saperavi' => ['საფერავი'],
     *         'qvevri' => false,
     *     ]);
     *
     * @param  Glossary|(Closure(Model, string, string): array<string, list<string>|false>)|null  $glossary
     */
    public function glossary(Glossary|Closure|null $glossary): self
    {
        $this->glossary = $glossary;

        return $this;
    }

    public function hasGlossary(): bool
    {
        return $this->glossary !== null;
    }

    /**
     * @return array<string, list<string>|false>
     */
    public function getGlossaryTerms(Model $record, string $from, string $to): array
    {
        $terms = match (true) {
            $this->glossary instanceof Glossary => $this->glossary->terms($record, $from, $to),
            $this->glossary instanceof Closure => ($this->glossary)($record, $from, $to),
            default => [],
        };

        $normalized = [];

        foreach ((array) $terms as $term => $translations) {
            if (is_string($term) && trim($term) !== '') {
                $normalized[$term] = $translations === false ? false : array_values(array_filter(array_map(strval(...), (array) $translations), fn (string $text): bool => trim($text) !== ''));
            }
        }

        return $normalized;
    }

    /**
     * Translations are published only when a reviewer approves them:
     * every save is a draft, until someone with the "reviewTranslation"
     * ability (record, locale) approves the locale, which publishes its
     * drafts at every position. Without that ability defined, review is
     * off.
     *
     * Needs translation states (HasTranslationStates) and a status enum
     * ([tipi.translations.states.status_enum]): ReviewStatus, or the
     * application's own, mapped with reviewStatuses().
     *
     * @param  bool|Closure(Model): bool  $condition
     */
    public function requireReview(bool|Closure $condition = true): self
    {
        $this->review = $condition;

        return $this;
    }

    public function requiresReview(Model $record): bool
    {
        return $this->review instanceof Closure ? (bool) ($this->review)($record) : $this->review;
    }

    /**
     * The cases of the application's status enum that review sets. Not
     * needed with the package's ReviewStatus.
     */
    public function reviewStatuses(BackedEnum $inReview, BackedEnum $approved, ?BackedEnum $draft = null, ?BackedEnum $changesRequested = null): self
    {
        $this->reviewStatuses = new ReviewStatuses($draft, $inReview, $changesRequested, $approved);

        return $this;
    }

    public function getReviewStatuses(): ReviewStatuses
    {
        return $this->reviewStatuses ?? ReviewStatuses::fromConfiguredEnum();
    }

    /**
     * Who is notified when a locale is submitted for review.
     *
     *     $editor->reviewers(fn (Model $record, string $locale): iterable => User::role('reviewer')->get());
     *
     * @param  Closure(Model, string): iterable<Model>  $users
     */
    public function reviewers(?Closure $users): self
    {
        $this->reviewers = $users;

        return $this;
    }

    /**
     * @return list<Model>
     */
    public function getReviewers(Model $record, string $locale): array
    {
        if ($this->reviewers === null) {
            return [];
        }

        $users = ($this->reviewers)($record, $locale);

        return array_values(array_filter(is_iterable($users) ? [...$users] : [], fn (mixed $user): bool => $user instanceof Model));
    }

    /**
     * Who may be assigned a locale of a record (assignment needs the
     * workflow tables): a query, or a list of users. By default every user
     * of the configured user model, searched by name and email.
     *
     *     $editor->assignableUsers(fn (Model $record, string $locale): Builder => User::where('team', 'translators'));
     *
     * @param  Closure(Model, string|null): (Builder|iterable<Model>)|null  $users
     * @param  list<string>  $searchColumns  searched when $users is a query
     */
    public function assignableUsers(?Closure $users, array $searchColumns = ['name', 'email']): self
    {
        $this->assignableUsers = $users;
        $this->assigneeSearchColumns = $searchColumns;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getAssigneeSearchColumns(): array
    {
        return $this->assigneeSearchColumns;
    }

    /**
     * The users who may be assigned, for a locale or (null) any.
     *
     * @return Builder|iterable<Model>
     */
    public function getAssignableUsers(Model $record, ?string $locale): Builder|iterable
    {
        if ($this->assignableUsers !== null) {
            return ($this->assignableUsers)($record, $locale);
        }

        return WorkflowConfig::current()->userModel()::query();
    }

    /**
     * The values of a dimension other than the locale that editors may
     * edit at, value => label, in place of the dimension's own list
     * (content-dimensions' ListsValues). A closure can choose per record:
     * the markets a wine is sold in, say.
     *
     *     $editor->dimensionValues('market', fn (Wine $wine): array => $wine->markets->pluck('name', 'code')->all());
     *
     * @param  array<string, string>|Closure(Model): array<string, string>  $values
     */
    public function dimensionValues(string $dimension, array|Closure $values): self
    {
        $this->dimensionValues[$dimension] = $values;

        return $this;
    }

    /**
     * Where the editor opens, for attributes that vary by dimensions other
     * than the locale: dimension => value. By default each dimension's
     * root value, the one its current value falls back to last.
     *
     * @param  array<string, string>|Closure(Model): array<string, string>|null  $position
     */
    public function defaultPosition(array|Closure|null $position): self
    {
        $this->defaultPosition = $position;

        return $this;
    }

    public function getPresentation(): EditorPresentation
    {
        return $this->presentation;
    }

    public function getLayout(): EditorLayout
    {
        return $this->layout;
    }

    public function isComparison(): bool
    {
        return $this->layout === EditorLayout::Comparison;
    }

    /**
     * The navigation for the given number of switchable locales.
     */
    public function getNavigation(int $locales): LocaleNavigation
    {
        return $this->navigation ?? ($locales <= self::TABS_LIMIT ? LocaleNavigation::Tabs : LocaleNavigation::Select);
    }

    public function getForm(): Closure
    {
        return $this->form ?? throw new LogicException(
            'The translation editor has no form. Use the Translatable concern on the resource, or call form() on the editor.',
        );
    }

    /**
     * @return class-string<resource>|null
     */
    public function getResource(): ?string
    {
        return $this->resource;
    }

    public function getContext(): ?string
    {
        return $this->context;
    }

    /**
     * @return list<string>|null
     */
    public function getLocales(Model $record): ?array
    {
        $locales = $this->locales instanceof Closure ? ($this->locales)($record) : $this->locales;

        return $locales === null ? null : array_values(array_map(strval(...), $locales));
    }

    public function hasInactiveLocales(): bool
    {
        return $this->hasInactiveLocales;
    }

    /**
     * @return list<string>
     */
    public function getPlaceholders(): array
    {
        return $this->placeholders ?? SegmentText::PLACEHOLDERS;
    }

    public function getItemKey(): ?string
    {
        return $this->itemKey;
    }

    /**
     * @return array<string, list<string>>
     */
    public function getCustomBlocks(): array
    {
        return $this->customBlocks;
    }

    /**
     * Whether the record's attribute is published text by text.
     */
    public function hasPartialPublishing(Model $record, string $attribute): bool
    {
        return $this->partialPublishing instanceof Closure
            ? (bool) ($this->partialPublishing)($record, $attribute)
            : $this->partialPublishing;
    }

    /**
     * The configured values of a dimension, or null to use its own list.
     *
     * @return array<string, string>|null
     */
    public function getDimensionValues(string $dimension, Model $record): ?array
    {
        $values = $this->dimensionValues[$dimension] ?? null;

        if ($values instanceof Closure) {
            $values = $values($record);
        }

        return $values === null ? null : array_map(strval(...), $values);
    }

    /**
     * @return array<string, string>
     */
    public function getDefaultPosition(Model $record): array
    {
        $position = $this->defaultPosition instanceof Closure ? ($this->defaultPosition)($record) : $this->defaultPosition;

        return array_map(strval(...), $position ?? []);
    }

    /**
     * Whether the source locale is decided per record.
     */
    public function hasSourceLocalePerRecord(): bool
    {
        return $this->sourceLocale instanceof Closure;
    }

    public function getSourceLocale(Model $record): ?string
    {
        return $this->sourceLocale instanceof Closure ? ($this->sourceLocale)($record) : $this->sourceLocale;
    }
}
