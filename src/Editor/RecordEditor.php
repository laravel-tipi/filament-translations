<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Editor;

use BackedEnum;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;
use Tipi\ContentDimensions\Contracts\ListsValues;
use Tipi\ContentDimensions\Coordinate;
use Tipi\ContentDimensions\DimensionRegistry;
use Tipi\ContentDimensions\Exceptions\InvalidDimensionalModelException;
use Tipi\ContentDimensions\Facades\Dimensions;
use Tipi\Localization\LocaleContext;
use Tipi\Localization\LocaleContexts;
use Tipi\Localization\LocaleRegistry;
use Tipi\Support\Locale;
use Tipi\Translations\Attributes\Translatable;
use Tipi\Translations\Concerns\HasTranslationStates;
use Tipi\Translations\Contracts\TranslatableModel;
use Tipi\Translations\Exceptions\TranslationLockException;
use Tipi\Translations\Filament\Content\Alignment;
use Tipi\Translations\Filament\Content\ContentSchema;
use Tipi\Translations\Filament\Content\InvalidTranslation;
use Tipi\Translations\Filament\Content\Nodes\TextNode;
use Tipi\Translations\Filament\Content\RecordContent;
use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Content\SegmentText;
use Tipi\Translations\Filament\Editor\Components\DimensionBar;
use Tipi\Translations\Filament\Editor\Components\LocaleNavigation;
use Tipi\Translations\Filament\Editor\Components\LocalePanel;
use Tipi\Translations\Filament\Exceptions\TranslationConflictException;
use Tipi\Translations\Filament\Support\Introspection;
use Tipi\Translations\Filament\Support\LocaleProgress;
use Tipi\Translations\Filament\Support\TranslationProgress;
use Tipi\Translations\Filament\TranslationEditor;
use Tipi\Translations\Filament\Workflow\Models\TranslationReview;
use Tipi\Translations\Filament\Workflow\ReviewStatuses;
use Tipi\Translations\Filament\Workflow\TranslationWorkflow;
use Tipi\Translations\Filament\Workflow\WorkflowConfig;

/**
 * The translation editor of one record: the engine behind every
 * presentation (page, modal, slide-over) and layout (comparison,
 * locale-focused).
 *
 * Translators edit text, never structure. The canonical source locale
 * decides what there is to translate: each text of its content is a
 * segment, edited in a plain textarea; formatting and links are tags
 * the translator places. Saving rebuilds each changed attribute from the
 * source's structure and the translated texts.
 *
 * Editor state, relative to the host schema:
 *
 *     locale        the target locale shown
 *     reference     the locale shown beside it (comparison layout)
 *     loaded        locale => what the editor loaded, to tell changes and
 *                   conflicts: stored value fingerprints by attribute,
 *                   source structure by attribute, segment => source
 *                   fingerprint, and the loaded texts ("base")
 *     translations  locale => segment key => text, for loaded locales
 *     conflicts     locale => what the last save ran into
 *     reviewed      locale => segment key => true: confirmed still correct
 *     publish       locale => attribute => true: publish its ready draft
 *     position      dimension => value: the position shown (pickers)
 *     pending_position  the position asked for while there are unsaved changes
 *     position_choice   what to do with them: save, discard or cancel
 *
 * Position: attributes may vary by dimensions other than the locale (a
 * market). The editor edits at one position, dimension => value, and
 * every read and write runs inside it (Dimensions::within()), so
 * Translations' methods address it. Changing the position reloads the
 * editor (see switchPositionUsing()), once unsaved changes are saved or
 * discarded.
 *
 * Contract:
 * - Segments show exactly what is stored for their locale, never fallback
 *   text. Blank means not translated; saving it stores no text.
 * - Saving writes every loaded locale with changed segments, in one locked
 *   transaction (lockTranslationsForUpdate()). Changes of others to other
 *   segments are merged; a segment changed by someone else, a segment
 *   whose source text changed, or an attribute whose source structure
 *   changed since loading is a conflict: nothing is saved, the
 *   translator's text is kept and the conflict is shown.
 * - Drafts are fine: completeness is reported, never required. Readers
 *   see published values only. A save publishes an attribute it changes
 *   when the result is complete and shows readers no outdated text they
 *   didn't see before; otherwise it saves a draft. A draft that became
 *   complete because the source changed is published only on request.
 * - With partial publishing, a save publishes each plain text and each
 *   complete document of an attribute it changes that shows readers no
 *   outdated text they didn't see before, over what is published; the
 *   rest stays in a draft (RecordContent::partialPublication()).
 * - Locale codes, segment keys and texts in the state are never trusted:
 *   only offered, authorized locales and the source's segments are
 *   written, checked again on the server.
 *
 * @internal
 */
final class RecordEditor
{
    public const string LOCALE = 'locale';

    public const string REFERENCE = 'reference';

    public const string LOADED = 'loaded';

    public const string TRANSLATIONS = 'translations';

    public const string CONFLICTS = 'conflicts';

    public const string REVIEWED = 'reviewed';

    public const string PUBLISH = 'publish';

    public const string POSITION = 'position';

    public const string PENDING_POSITION = 'pending_position';

    public const string POSITION_CHOICE = 'position_choice';

    public const string SUGGESTED = 'suggested';

    public const string SUGGEST = 'suggest';

    private readonly LocaleRegistry $registry;

    private readonly LocaleContexts $contexts;

    private ?LocaleContext $context = null;

    /**
     * @var Collection<string, Locale>|null
     */
    private ?Collection $offeredLocales = null;

    /**
     * @var Collection<string, Locale>|null
     */
    private ?Collection $locales = null;

    private ?ContentSchema $schema = null;

    /**
     * @var array<string, ContentSchema> by locale, for locale-specific limits
     */
    private array $localeSchemas = [];

    /**
     * @var array<string, array<string, Segment>> locale => key => segment
     */
    private array $localeSegments = [];

    private ?RecordContent $content = null;

    private ?TranslationProgress $progress = null;

    /**
     * @var array<string, string>|null dimension => label
     */
    private ?array $dimensions = null;

    /**
     * @var array<string, string>|null
     */
    private ?array $position = null;

    /**
     * @var (Closure(Schema, array<string, string>, bool): void)|null
     */
    private ?Closure $positionSwitcher = null;

    /**
     * @var array<string, array<string, list<string>|false>> locale => glossary terms
     */
    private array $glossaryTerms = [];

    private bool $authorizesPosition = true;

    private ?bool $reviewing = null;

    /**
     * @param  array<string, string>  $requestedPosition  dimension => value, checked (see position())
     */
    public function __construct(
        public readonly TranslationEditor $config,
        public readonly Model&TranslatableModel $record,
        private readonly array $requestedPosition = [],
    ) {
        // Localization's request-scoped services, resolved once per editor.
        $this->registry = app(LocaleRegistry::class);
        $this->contexts = app(LocaleContexts::class);
    }

    /**
     * The locale context the content is published in (see
     * TranslationEditor::context()), which is not the context of the panel
     * the editor runs in.
     */
    public function context(): LocaleContext
    {
        if ($this->context !== null) {
            return $this->context;
        }

        $name = $this->config->getContext();

        return $this->context = $name === null ? $this->contexts->default() : $this->contexts->get($name);
    }

    /*
    |--------------------------------------------------------------------------
    | Locales
    |--------------------------------------------------------------------------
    */

    /**
     * The canonical source: the language content is authored in. It decides
     * what there is to translate. The global default locale unless the
     * editor configures another one.
     */
    public function sourceLocale(): Locale
    {
        $configured = $this->config->getSourceLocale($this->record);

        return $configured === null ? $this->registry->default() : $this->registry->get($configured);
    }

    /**
     * The locales the user may translate into, in display order.
     *
     * @return Collection<string, Locale>
     */
    public function locales(): Collection
    {
        return $this->locales ??= $this->offeredLocales()
            ->except($this->sourceLocale()->code)
            ->filter(fn (Locale $locale): bool => $this->canTranslate($locale->code));
    }

    /**
     * Locales that can be shown beside a target: the source, and every
     * other offered or stored locale.
     *
     * @return Collection<string, Locale>
     */
    public function referenceOptions(?string $target): Collection
    {
        $stored = $this->within(fn (): array => $this->record->getTranslatedLocales());
        $offered = $this->offeredLocales();
        $source = $this->sourceLocale()->code;

        return $this->registry->all()->filter(
            fn (Locale $locale): bool => $locale->code !== $target
                && ($locale->code === $source || $offered->has($locale->code) || in_array($locale->code, $stored, true)),
        );
    }

    public function defaultReference(?string $target): string
    {
        return $this->sourceLocale()->code;
    }

    public function defaultLocale(?string $requested): ?string
    {
        $targets = $this->locales();

        if ($requested !== null && $targets->has($requested)) {
            return $requested;
        }

        if (! $this->config->isComparison() && $targets->has($this->context()->defaultCode())) {
            return $this->context()->defaultCode();
        }

        $needsWork = $targets->first(fn (Locale $locale): bool => $this->localeProgress($locale->code)->needsWork());

        return ($needsWork ?? $targets->first())?->code;
    }

    /**
     * The locales the editor offers, before authorization.
     *
     * @return Collection<string, Locale>
     */
    public function offeredLocales(): Collection
    {
        if ($this->offeredLocales !== null) {
            return $this->offeredLocales;
        }

        $registry = $this->registry;
        $codes = $this->config->getLocales($this->record);

        if ($codes !== null) {
            foreach ($codes as $code) {
                $registry->get($code);
            }

            return $this->offeredLocales = $registry->all()->only($codes);
        }

        $codes = $this->context()->codes();

        if ($this->config->hasInactiveLocales()) {
            $codes = [...$codes, ...$registry->all()->filter(fn (Locale $locale): bool => $locale->isInactive())->keys()];
        }

        return $this->offeredLocales = $registry->all()->only($codes);
    }

    /*
    |--------------------------------------------------------------------------
    | Position
    |--------------------------------------------------------------------------
    */

    /**
     * The dimensions other than the locale that the record's translatable
     * attributes vary by, in registration order: dimension => label.
     *
     * @return array<string, string>
     */
    public function dimensions(): array
    {
        if ($this->dimensions !== null) {
            return $this->dimensions;
        }

        $registry = app(DimensionRegistry::class);

        if (array_diff($registry->keys(), [Translatable::DIMENSION]) === []) {
            return $this->dimensions = [];
        }

        try {
            $model = Dimensions::model($this->record::class);
        } catch (InvalidDimensionalModelException) {
            // Not a model of Translations' traits: by the locale alone.
            return $this->dimensions = [];
        }

        $keys = [];

        foreach ($this->record->getTranslatableAttributes() as $attribute) {
            foreach ($model->dimensionsOf($attribute) as $key) {
                $keys[$key] = true;
            }
        }

        unset($keys[Translatable::DIMENSION]);

        $dimensions = [];

        foreach ($registry->keys() as $key) {
            if (isset($keys[$key])) {
                $dimension = $registry->get($key);
                $dimensions[$key] = $dimension instanceof ListsValues ? $dimension->label() : Str::headline($key);
            }
        }

        return $this->dimensions = $dimensions;
    }

    /**
     * The values of a dimension that can be edited, value => label, before
     * authorization: the editor's, else the dimension's own list, else
     * only the default value.
     *
     * @return array<string, string>
     */
    public function dimensionValues(string $dimension): array
    {
        $values = $this->config->getDimensionValues($dimension, $this->record) ?? Dimensions::values($dimension);

        if ($values === null) {
            $default = $this->defaultPosition()[$dimension];

            return [$default => Str::headline($default)];
        }

        return $values;
    }

    /**
     * Whether the values of a dimension can be chosen from: it lists its
     * values, or the editor does.
     */
    public function listsValues(string $dimension): bool
    {
        return $this->config->getDimensionValues($dimension, $this->record) !== null || Dimensions::values($dimension) !== null;
    }

    /**
     * The values the user can edit at, with the rest of the position as it
     * is: value => label.
     *
     * @return array<string, string>
     */
    public function positionOptions(string $dimension): array
    {
        $position = $this->position();

        return array_filter(
            $this->dimensionValues($dimension),
            fn (string $label, string $value): bool => $value === $position[$dimension] || $this->canAccessAt([...$position, $dimension => $value]),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * Where the editor opens: the editor's default position, else each
     * dimension's root value (the one its current value falls back to
     * last).
     *
     * @return array<string, string>
     */
    public function defaultPosition(): array
    {
        $registry = app(DimensionRegistry::class);
        $configured = $this->config->getDefaultPosition($this->record);
        $position = [];

        foreach (array_keys($this->dimensions()) as $key) {
            $chain = $registry->chain($key, $registry->currentValue($key));
            $position[$key] = $configured[$key] ?? $chain[array_key_last($chain)];
        }

        return $position;
    }

    /**
     * The position edited: the requested values the editor offers, where
     * the user can translate; the default position otherwise.
     *
     * @return array<string, string>
     */
    public function position(): array
    {
        if ($this->position !== null) {
            return $this->position;
        }

        $default = $this->defaultPosition();
        $position = $default;

        foreach ($this->requestedPosition as $key => $value) {
            if (isset($position[$key]) && is_string($value) && array_key_exists($value, $this->dimensionValues($key))) {
                $position[$key] = $value;
            }
        }

        return $this->position = $position === $default || ! $this->authorizesPosition || $this->canAccessAt($position) ? $position : $default;
    }

    /**
     * For reports of every locale (progress counts), not editing: the
     * position is checked against the values offered, not against what
     * the current user may translate.
     */
    public function forReporting(): self
    {
        $this->authorizesPosition = false;
        $this->position = null;

        return $this;
    }

    public function isDefaultPosition(): bool
    {
        return $this->position() === $this->defaultPosition();
    }

    /**
     * The position as a coordinate (no dimensions: empty).
     */
    public function positionCoordinate(): Coordinate
    {
        return Dimensions::coordinate($this->position());
    }

    /**
     * The position's values that differ from the default position, for
     * URLs.
     *
     * @return array<string, string>
     */
    public function positionQuery(): array
    {
        return array_diff_assoc($this->position(), $this->defaultPosition());
    }

    /**
     * A position (or the coordinate of a value without its locale) for
     * people: the labels of its values.
     *
     * @param  array<string, string>|Coordinate  $position
     */
    public function positionLabel(array|Coordinate $position): string
    {
        $values = $position instanceof Coordinate ? $position->values() : $position;
        $labels = [];

        foreach ($values as $key => $value) {
            if ($key !== Translatable::DIMENSION) {
                $labels[] = $this->dimensionValues($key)[$value] ?? Str::headline($value);
            }
        }

        return implode(' · ', $labels);
    }

    /**
     * Run the callback at the position.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function within(Closure $callback): mixed
    {
        return $this->dimensions() === [] ? $callback() : Dimensions::within($this->position(), $callback);
    }

    /**
     * Whether the attribute varies by a dimension of the position.
     */
    public function variesByPosition(string $attribute): bool
    {
        return $this->content()->variesByPosition($attribute);
    }

    /**
     * How the host reloads the editor at another position: the page
     * navigates to it, a modal opens again. Called with the root schema,
     * the position and whether to save first.
     *
     * @param  Closure(Schema, array<string, string>, bool): void  $callback
     */
    public function switchPositionUsing(Closure $callback): self
    {
        $this->positionSwitcher = $callback;

        return $this;
    }

    /**
     * A picker asked for another value: switch to it, or, with unsaved
     * changes, ask first what to do with them (pending_position).
     */
    public function requestPosition(Schema $root, string $dimension, ?string $value): void
    {
        $current = $this->position();

        if ($value === null || $value === $current[$dimension] || ! array_key_exists($value, $this->positionOptions($dimension))) {
            return;
        }

        $position = [...$current, $dimension => $value];

        if ($this->hasChanges($root)) {
            $root->partialRawState([self::PENDING_POSITION => $position]);

            return;
        }

        $this->switchPosition($root, $position, save: false);
    }

    /**
     * The translator chose what to do with their unsaved changes before
     * switching: "save", "discard" or "cancel".
     */
    public function resolvePendingPosition(Schema $root, ?string $choice): void
    {
        $pending = $root->getRawState()[self::PENDING_POSITION] ?? null;

        $root->partialRawState([self::PENDING_POSITION => null, self::POSITION_CHOICE => null]);

        if (! is_array($pending) || ! in_array($choice, ['save', 'discard'], true)) {
            return;
        }

        foreach ($pending as $dimension => $value) {
            if (! is_string($value) || ! array_key_exists($value, $this->positionOptions((string) $dimension))) {
                return;
            }
        }

        $this->switchPosition($root, array_map(strval(...), $pending), save: $choice === 'save');
    }

    /**
     * @param  array<string, string>  $position
     */
    private function switchPosition(Schema $root, array $position, bool $save): void
    {
        if ($this->positionSwitcher === null) {
            throw new LogicException('The translation editor can’t change its position here.');
        }

        ($this->positionSwitcher)($root, $position, $save);
    }

    /**
     * Whether any loaded locale has unsaved changes.
     */
    public function hasChanges(Schema $root): bool
    {
        foreach (array_keys($this->loaded($root->getRawState())) as $locale) {
            if ($this->isChanged($root, (string) $locale)) {
                return true;
            }
        }

        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | A policy (or gate) "translate" ability receives the record and the
    | locale code, so translators can be limited to their languages:
    |
    |     public function translate(User $user, Wine $wine, string $locale): bool
    |
    | When attributes vary by other dimensions too, it also receives the
    | position as a coordinate, so translators can be limited to markets:
    |
    |     public function translate(User $user, Wine $wine, string $locale, ?Coordinate $position = null): bool
    |
    | Without it, translating requires the resource's edit permission, or
    | the "update" ability without a resource. "deleteTranslation" works the
    | same way and falls back to "translate".
    |
    */

    public function canAccess(): bool
    {
        return $this->locales()->isNotEmpty();
    }

    public function canTranslate(string $locale): bool
    {
        return $this->canTranslateAt($locale, $this->position());
    }

    /**
     * @param  array<string, string>  $position
     */
    private function canTranslateAt(string $locale, array $position): bool
    {
        if (! $this->offeredLocales()->has($locale) || $locale === $this->sourceLocale()->code) {
            return false;
        }

        return $this->allows('translate', $locale, $position) ?? $this->canUpdateRecord();
    }

    /**
     * Whether the user can translate any locale at a position.
     *
     * @param  array<string, string>  $position
     */
    private function canAccessAt(array $position): bool
    {
        return $this->offeredLocales()->keys()->contains(fn (string $locale): bool => $this->canTranslateAt($locale, $position));
    }

    public function canDelete(string $locale): bool
    {
        if (! $this->canTranslate($locale)) {
            return false;
        }

        return $this->allows('deleteTranslation', $locale, $this->position()) ?? true;
    }

    /**
     * @throws AuthorizationException
     */
    public function authorizeTranslate(string $locale): void
    {
        if (! $this->canTranslate($locale)) {
            throw new AuthorizationException;
        }
    }

    /**
     * The answer of an ability the application defines, or null when it
     * doesn't define it.
     */
    /**
     * @param  array<string, string>  $position
     */
    private function allows(string $ability, string $locale, array $position): ?bool
    {
        $resource = $this->config->getResource();

        if ($resource !== null && $resource::shouldSkipAuthorization()) {
            return true;
        }

        $policy = Gate::getPolicyFor($this->record);

        if (! Gate::has($ability) && ! ($policy !== null && method_exists($policy, $ability))) {
            return null;
        }

        $arguments = $position === [] ? [$this->record, $locale] : [$this->record, $locale, Dimensions::coordinate($position)];

        return Gate::forUser(Filament::auth()->user())->allows($ability, $arguments);
    }

    private function canUpdateRecord(): bool
    {
        $resource = $this->config->getResource();

        if ($resource !== null) {
            return $resource::canEdit($this->record);
        }

        return Gate::forUser(Filament::auth()->user())->allows('update', $this->record);
    }

    /*
    |--------------------------------------------------------------------------
    | Content
    |--------------------------------------------------------------------------
    */

    /**
     * The translatable shape of the record, read from the translation form.
     */
    public function schema(): ContentSchema
    {
        return $this->schema ??= $this->buildSchema($this->locales()->first() ?? $this->sourceLocale());
    }

    /**
     * Reuse the schema built for another record of the same form, so tables
     * don't read the form for every row.
     */
    public function useSchema(ContentSchema $schema): self
    {
        $this->schema = $schema;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function attributes(): array
    {
        return $this->schema()->attributes();
    }

    public function content(): RecordContent
    {
        return $this->content ??= new RecordContent(
            $this->record,
            $this->schema(),
            $this->sourceLocale()->code,
            fn (string $attribute): bool => $this->config->hasPartialPublishing($this->record, $attribute),
            $this->dimensions() === [] ? null : fn (Closure $callback): mixed => $this->within($callback),
            array_keys($this->dimensions()),
        );
    }

    /**
     * The source's segments with the limits of the target locale's form
     * (a field's maxLength may depend on the locale).
     *
     * @return array<string, Segment> key => segment
     */
    public function segments(string $locale): array
    {
        if (isset($this->localeSegments[$locale])) {
            return $this->localeSegments[$locale];
        }

        $content = $this->content();
        $target = $this->registry->find($locale);
        $schema = $target === null ? $this->schema() : ($this->localeSchemas[$locale] ??= $this->buildSchema($target));
        $segments = [];

        foreach ($content->segments() as $attribute => $sourceSegments) {
            $attributeSegments = $schema === $this->schema() || $sourceSegments === []
                ? $sourceSegments
                : $schema->segments($attribute, $content->sourceValue($attribute));

            foreach ($attributeSegments as $segment) {
                $segments[$segment->key()] = $segment;
            }
        }

        return $this->localeSegments[$locale] = $segments;
    }

    /**
     * @return array<string, list<Segment>> attribute => segments
     */
    public function segmentsByAttribute(string $locale): array
    {
        $grouped = array_fill_keys($this->attributes(), []);

        foreach ($this->segments($locale) as $segment) {
            $grouped[$segment->attribute][] = $segment;
        }

        return $grouped;
    }

    public function alignment(string $locale, string $attribute): Alignment
    {
        return $this->content()->alignment($locale, $attribute);
    }

    /**
     * The text of a segment in a reference locale.
     */
    public function referenceText(string $locale, Segment $segment): ?string
    {
        return $this->alignment($locale, $segment->attribute)->texts[$segment->path]
            ?? $this->content()->inherited($locale, $segment->attribute)['texts'][$segment->path]
            ?? null;
    }

    /**
     * What a locale's attribute inherits from another position, when it
     * has neither a value nor a draft at the position: where from (for
     * people), its texts by path, and the paths translated from another
     * source text than the position's.
     *
     * @return array{from: string, texts: array<string, string>, stale: array<string, true>}|null
     */
    public function inherited(string $locale, string $attribute): ?array
    {
        $content = $this->content();

        if ($content->draft($locale, $attribute) !== null) {
            return null;
        }

        $inherited = $content->inherited($locale, $attribute);

        return $inherited === null ? null : [
            'from' => $this->positionLabel($inherited['source']),
            'texts' => $inherited['texts'],
            'stale' => $content->inheritedStale($locale, $attribute),
        ];
    }

    /**
     * Where a segment of a locale stands, as stored (not as being typed):
     * "translated", "outdated" (translated from a source text that changed
     * since), "inherited" or "inherited-outdated" (from another position),
     * or "missing".
     */
    public function segmentStatus(string $locale, Segment $segment): string
    {
        $content = $this->content();

        if (isset($content->stale($locale, $segment->attribute)[$segment->path])) {
            return 'outdated';
        }

        if (isset($this->alignment($locale, $segment->attribute)->texts[$segment->path])) {
            return 'translated';
        }

        $inherited = $this->inherited($locale, $segment->attribute);

        if (isset($inherited['texts'][$segment->path])) {
            return isset($inherited['stale'][$segment->path]) ? 'inherited-outdated' : 'inherited';
        }

        return 'missing';
    }

    /**
     * Whether a segment status needs a translator's work.
     */
    public static function needsWork(string $status): bool
    {
        return in_array($status, ['missing', 'outdated', 'inherited-outdated'], true);
    }

    /**
     * Whether a locale's attribute has its own value or draft at a
     * position other than the default, which clearing gives back to what
     * it inherits.
     */
    public function overrides(string $locale, string $attribute): bool
    {
        $content = $this->content();

        return $this->dimensions() !== [] && ! $this->isDefaultPosition() && $content->variesByPosition($attribute)
            && ($content->published($locale, $attribute) !== null || $content->draft($locale, $attribute) !== null);
    }

    /**
     * @return list<string> regular expressions
     */
    public function placeholders(): array
    {
        return $this->config->getPlaceholders();
    }

    private function buildSchema(Locale $locale): ContentSchema
    {
        $form = ($this->config->getForm())(Schema::make(), $locale);
        $components = $form instanceof Schema ? $form->getComponents(withActions: true, withHidden: true) : (array) $form;

        $schema = ContentSchema::fromComponents(
            $components,
            fn (string $attribute): bool => $this->record->isTranslatableAttribute($attribute),
            $this->config->getItemKey(),
            $this->config->getCustomBlocks(),
        );

        // A field with several texts can be partly translated: that work is
        // kept as an unpublished draft, which needs translation states.
        if (! $this->supportsStates()) {
            foreach ($schema->attributes() as $attribute) {
                if (! $schema->node($attribute) instanceof TextNode) {
                    throw new LogicException(sprintf(
                        'The translation form field [%s] has several texts, so a partial translation is saved as a draft until it is complete. Add the [%s] trait to [%s] (translation states: enable [tipi.translations.states.register_schema] and generate the table with schema:generate).',
                        $attribute,
                        HasTranslationStates::class,
                        $this->record::class,
                    ));
                }
            }
        }

        return $schema;
    }

    /*
    |--------------------------------------------------------------------------
    | Components
    |--------------------------------------------------------------------------
    */

    /**
     * The editor's components, for the host schema.
     *
     * @return array<Component>
     */
    public function components(): array
    {
        $this->schema();

        $header = [];

        if ($this->config->isComparison()) {
            $header[] = Select::make(self::REFERENCE)
                ->label(__('tipi-filament-translations::editor.reference.label'))
                ->options(fn (Get $get): array => $this->referenceOptions($get(self::LOCALE))
                    ->map(fn (Locale $locale): string => $locale->code === $this->sourceLocale()->code
                        ? __('tipi-filament-translations::editor.reference.source', ['locale' => $locale->name])
                        : $locale->name)
                    ->all())
                ->searchable(fn (): bool => $this->referenceOptions(null)->count() > TranslationEditor::TABS_LIMIT)
                ->selectablePlaceholder(false)
                ->live()
                ->dehydrated(false)
                ->validatedWhenNotDehydrated(false)
                ->afterStateUpdated(fn (Select $component, ?string $state, ?string $old) => $this->switchReference($component, $state, $old))
                ->columnSpan(['default' => 'full', '@xl' => 1]);
        }

        $header[] = LocaleNavigation::make(self::LOCALE)
            ->editor($this)
            ->columnSpan(['default' => 'full', '@xl' => $this->config->isComparison() ? 3 : 'full']);

        return [
            Hidden::make(self::LOADED),
            Hidden::make(self::CONFLICTS),
            Hidden::make(self::REVIEWED),
            Hidden::make(self::PUBLISH),
            Hidden::make(self::SUGGESTED)->dehydrated(false),
            Hidden::make(self::SUGGEST)
                ->live()
                ->dehydrated(false)
                ->afterStateUpdated(fn (Hidden $component, ?string $state) => $this->resolveSuggestRequest($component->getRootContainer(), $state)),
            DimensionBar::make($this),
            // Sized by the editor's width, so modals and pages behave alike.
            Grid::make(['default' => 1, '@xl' => 4])
                ->gridContainer()
                ->schema($header)
                ->key('tipi-translations-header'),
            Text::make(__('tipi-filament-translations::editor.empty'))
                ->visible(fn (): bool => $this->locales()->isEmpty()),
            ...$this->locales()->map(fn (Locale $locale): LocalePanel => LocalePanel::make($this, $locale))->values()->all(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | State
    |--------------------------------------------------------------------------
    */

    /**
     * The state the editor opens with.
     *
     * @return array<string, mixed>
     */
    public function initialState(?string $locale = null, ?string $reference = null): array
    {
        $locale = $this->defaultLocale($locale);

        if ($this->config->isComparison()) {
            $reference = $reference !== null && $this->referenceOptions($locale)->has($reference) ? $reference : $this->defaultReference($locale);
        } else {
            $reference = null;
        }

        return [
            self::LOCALE => $locale,
            self::REFERENCE => $reference,
            self::LOADED => $locale === null ? [] : [$locale => $this->entry($locale)],
            self::TRANSLATIONS => $locale === null ? [] : [$locale => $this->storedTexts($locale)],
            self::CONFLICTS => [],
            self::REVIEWED => [],
            self::PUBLISH => [],
            self::POSITION => $this->position(),
            self::PENDING_POSITION => null,
            self::POSITION_CHOICE => null,
            self::SUGGESTED => [],
            self::SUGGEST => null,
        ];
    }

    /**
     * The stored texts of every segment of the locale, null when missing.
     *
     * @return array<string, string|null>
     */
    public function storedTexts(string $locale): array
    {
        $stored = $this->content()->texts($locale);
        $texts = [];

        foreach (array_keys($this->segments($locale)) as $key) {
            $texts[$key] = $stored[$key] ?? null;
        }

        return $texts;
    }

    /**
     * What the editor remembers of a locale it loads: the stored values'
     * fingerprints, the source's structure and segment fingerprints, and
     * the loaded texts.
     *
     * @return array{stored: array<string, string>, structure: array<string, array<string, string>>, segments: array<string, array{0: string, 1: string}>, base: array<string, string|null>}
     */
    public function entry(string $locale): array
    {
        $content = $this->content();
        $stored = [];
        $structure = [];

        foreach ($this->attributes() as $attribute) {
            $stored[$attribute] = $this->storedFingerprint($locale, $attribute);
            $structure[$attribute] = $this->anchors($attribute);
        }

        return [
            'stored' => $stored,
            'structure' => $structure,
            'segments' => array_map(fn (Segment $segment): array => [$segment->attribute, $segment->hash()], $this->segments($locale)),
            'base' => $this->storedTexts($locale),
        ];
    }

    private static function fingerprint(mixed $value): string
    {
        return md5(serialize($value));
    }

    /**
     * The stored published value and draft of an attribute.
     */
    private function storedFingerprint(string $locale, string $attribute): string
    {
        return self::fingerprint([$this->content()->published($locale, $attribute), $this->content()->draft($locale, $attribute)]);
    }

    /**
     * What the attribute's segment paths depend on (see Node::anchors()).
     *
     * @return array<string, string>
     */
    private function anchors(string $attribute): array
    {
        $content = $this->content();

        if ($content->isUnsupported($attribute)) {
            return ['' => 'unsupported'];
        }

        return ['' => 'supported', ...$this->schema()->node($attribute)->anchors('', $content->sourceValue($attribute))];
    }

    /**
     * Whether the anchors both sides have are equal: segment paths kept
     * their meaning. Items added or removed don't matter.
     *
     * @param  array<string, string>  $before
     * @param  array<string, string>  $now
     */
    private static function sameAnchors(array $before, array $now): bool
    {
        foreach (array_intersect_key($before, $now) as $path => $anchor) {
            if ($now[$path] !== $anchor) {
                return false;
            }
        }

        return ($before[''] ?? null) === ($now[''] ?? null);
    }

    /**
     * Segments the translator confirmed as still correct for their changed
     * source text.
     *
     * @param  array<string, mixed>|object  $state
     * @return list<string>
     */
    public function reviewed(array|object $state, string $locale): array
    {
        $reviewed = data_get($state, self::REVIEWED.'.'.$locale);

        return is_array($reviewed) ? array_map('strval', array_keys(array_filter($reviewed))) : [];
    }

    /**
     * Attributes whose ready draft the translator asked to publish.
     *
     * @param  array<string, mixed>|object  $state
     * @return list<string>
     */
    public function publishRequests(array|object $state, string $locale): array
    {
        $requests = data_get($state, self::PUBLISH.'.'.$locale);

        return is_array($requests)
            ? array_values(array_intersect($this->attributes(), array_map('strval', array_keys(array_filter($requests)))))
            : [];
    }

    /**
     * Load a locale into the editor the first time it is opened.
     */
    public function loadLocale(Schema $root, string $locale): void
    {
        $loaded = $this->loaded($root->getRawState());
        $loaded[$locale] = $this->entry($locale);

        $root->fillPartially(
            [self::TRANSLATIONS => [$locale => $this->storedTexts($locale)], self::LOADED => $loaded],
            [self::TRANSLATIONS.'.'.$locale, self::LOADED],
        );
    }

    /**
     * Replace one loaded locale with what is stored now.
     */
    public function reloadLocale(Schema $root, string $locale): void
    {
        $this->flush();
        $this->loadLocale($root, $locale);
        $this->clearConflicts($root, $locale);
    }

    /**
     * The segments the editor changed in a loaded locale: key => text.
     *
     * @param  array<string, mixed>|object  $state
     * @return array<string, string|null>
     */
    public function changes(array|object $state, string $locale): array
    {
        $base = $this->loaded($state)[$locale]['base'] ?? null;
        $texts = data_get($state, self::TRANSLATIONS.'.'.$locale);

        if (! is_array($base) || ! is_array($texts)) {
            return [];
        }

        $changes = [];

        foreach ($texts as $key => $text) {
            $key = (string) $key;

            if (! array_key_exists($key, $base) || ($text !== null && ! is_string($text))) {
                continue;
            }

            if (self::loose($text) !== self::loose($base[$key])) {
                $changes[$key] = $text;
            }
        }

        return $changes;
    }

    public function isChanged(Schema $root, string $locale): bool
    {
        $state = $root->getRawState();

        return $this->changes($state, $locale) !== [] || $this->reviewed($state, $locale) !== [] || $this->publishRequests($state, $locale) !== [];
    }

    private static function loose(mixed $text): ?string
    {
        if (! is_string($text)) {
            return null;
        }

        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));

        return $text === '' ? null : $text;
    }

    public function switchLocale(Component $navigation, ?string $locale, ?string $previous): void
    {
        $root = $navigation->getRootContainer();

        if ($locale === null || ! $this->locales()->has($locale)) {
            $navigation->state($previous);

            return;
        }

        $this->prepareLocale($root, $locale);
    }

    /**
     * Show a target locale, as the navigation does.
     */
    public function openLocale(Schema $root, string $locale): void
    {
        if (! $this->locales()->has($locale)) {
            return;
        }

        $root->partialRawState([self::LOCALE => $locale]);
        $this->prepareLocale($root, $locale);
    }

    /**
     * Load a locale shown for the first time, and keep the reference valid
     * beside it.
     */
    private function prepareLocale(Schema $root, string $locale): void
    {
        if (! array_key_exists($locale, $this->loaded($root->getRawState()))) {
            $this->loadLocale($root, $locale);
        }

        $reference = $root->getRawState()[self::REFERENCE] ?? null;

        if ($this->config->isComparison() && (! is_string($reference) || ! $this->referenceOptions($locale)->has($reference))) {
            $root->fillPartially([self::REFERENCE => $this->defaultReference($locale)], [self::REFERENCE]);
        }
    }

    /**
     * The locale after the given one that still needs work, wrapping
     * around, or null when no other locale does.
     */
    public function nextLocale(?string $current): ?string
    {
        $codes = $this->locales()->keys()->all();
        $index = $current === null ? false : array_search($current, $codes, true);
        $ordered = $index === false ? $codes : [...array_slice($codes, $index + 1), ...array_slice($codes, 0, $index)];

        foreach ($ordered as $code) {
            if ($this->localeProgress((string) $code)->needsWork()) {
                return (string) $code;
            }
        }

        return null;
    }

    public function switchReference(Component $select, ?string $reference, ?string $previous): void
    {
        $root = $select->getRootContainer();

        if ($reference === null || ! $this->referenceOptions($root->getRawState()[self::LOCALE] ?? null)->has($reference)) {
            $select->state($previous);
        }
    }

    /**
     * @param  array<string, mixed>|object  $state
     * @return array<string, array<string, mixed>>
     */
    public function loaded(array|object $state): array
    {
        $loaded = data_get($state, self::LOADED);

        if (! is_array($loaded)) {
            return [];
        }

        return array_filter(
            $loaded,
            fn (mixed $entry): bool => is_array($entry) && is_array($entry['base'] ?? null) && is_array($entry['segments'] ?? null)
                && is_array($entry['stored'] ?? null) && is_array($entry['structure'] ?? null),
        );
    }

    /**
     * What the last save ran into in a locale: segment key => conflict, and
     * attribute => the texts that no longer fit its source.
     *
     * @param  array<string, mixed>|object  $state
     * @return array{segments: array<string, array{reason: string, theirs: string|null}>, attributes: array<string, list<string>>}
     */
    public function conflicts(array|object $state, string $locale): array
    {
        $conflicts = data_get($state, self::CONFLICTS.'.'.$locale);

        return [
            'segments' => is_array($conflicts['segments'] ?? null) ? $conflicts['segments'] : [],
            'attributes' => is_array($conflicts['attributes'] ?? null) ? $conflicts['attributes'] : [],
        ];
    }

    /**
     * @param  array{segments: array<string, mixed>, attributes: array<string, mixed>}  $conflicts
     */
    private function setConflicts(Schema $root, string $locale, array $conflicts): void
    {
        $all = data_get($root->getRawState(), self::CONFLICTS);
        $all = is_array($all) ? $all : [];
        $all[$locale] = $conflicts;

        $root->partialRawState([self::CONFLICTS => $all]);
    }

    private function clearConflicts(Schema $root, string $locale): void
    {
        $this->setConflicts($root, $locale, ['segments' => [], 'attributes' => []]);
    }

    /**
     * Forget a saved locale's confirmations and publish requests.
     */
    private function clearRequests(Schema $root, string $locale): void
    {
        foreach ([self::REVIEWED, self::PUBLISH, self::SUGGESTED] as $key) {
            $requests = data_get($root->getRawState(), $key);
            $requests = is_array($requests) ? $requests : [];
            unset($requests[$locale]);

            $root->partialRawState([$key => $requests]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Saving
    |--------------------------------------------------------------------------
    */

    /**
     * Save the changed segments of every loaded locale.
     *
     * @return list<string> the locales whose stored values changed
     *
     * @throws AuthorizationException
     * @throws ValidationException
     * @throws TranslationConflictException
     */
    public function save(Schema $root): array
    {
        $state = $root->getRawState();
        $loaded = $this->loaded($state);
        $pending = [];
        $reviewed = [];
        $publish = [];
        $errors = [];

        foreach ($loaded as $locale => $entry) {
            $locale = (string) $locale;

            $this->authorizeTranslate($locale);

            $segments = $this->segments($locale);

            $changes = $this->changes($state, $locale);

            if ($this->publishRequests($state, $locale) !== [] && ! $this->requiresReview()) {
                $publish[$locale] = $this->publishRequests($state, $locale);
            }

            // Confirmed as still correct: saved with its source fingerprint.
            foreach ($this->reviewed($state, $locale) as $key) {
                if (isset($segments[$key]) && ! array_key_exists($key, $changes)) {
                    $changes[$key] = data_get($state, self::TRANSLATIONS.'.'.$locale.'.'.$key);
                }

                $reviewed[$locale][$key] = true;
            }

            foreach ($changes as $key => $text) {
                $segment = $segments[$key] ?? null;

                try {
                    // A segment the source no longer has is a conflict below.
                    $pending[$locale][$key] = $segment === null ? self::loose($text) : SegmentText::read($segment, $text, $this->placeholders());
                } catch (InvalidTranslation $exception) {
                    $errors[$this->statePath($root, $locale, $key)] = $exception->getMessage();
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        if ($pending === [] && $publish === []) {
            return [];
        }

        try {
            $changed = $this->within(fn (): array => $this->record->lockTranslationsForUpdate(fn (): array => $this->write($pending, $loaded, $reviewed, $publish)));
        } catch (TranslationConflictException $exception) {
            // The record holds what is stored now: show it with the conflicts.
            $this->flush();
            $this->recover($root, $pending, $exception);

            throw $exception;
        } catch (InvalidTranslation $exception) {
            $this->flush();

            throw ValidationException::withMessages([
                $this->statePath($root, (string) $exception->locale, (string) $exception->key) => $exception->getMessage(),
            ]);
        }

        $this->flush();
        $this->markDrafted($changed);

        foreach (array_keys($pending + $publish) as $locale) {
            $locale = (string) $locale;
            $loadedNow = $this->loaded($root->getRawState());
            $loadedNow[$locale] = $this->entry($locale);

            $root->fillPartially(
                [self::TRANSLATIONS => [$locale => $this->storedTexts($locale)], self::LOADED => $loadedNow],
                [self::TRANSLATIONS.'.'.$locale, self::LOADED],
            );

            $this->clearConflicts($root, $locale);
            $this->clearRequests($root, $locale);
        }

        return $changed;
    }

    /**
     * Inside the lock: merge the changes into what is stored now and set
     * them on the record, which lockTranslationsForUpdate() then saves.
     *
     * An attribute is published (its draft forgotten) when the result is
     * complete and shows readers no outdated text they didn't see before
     * (RecordContent::publishable()); otherwise it is saved as a draft, so
     * readers keep seeing the published translation or the fallback, never
     * gaps or a translation of an older source text. Published partially,
     * the units of the result that may be published are, and the rest is a
     * draft (writePartially()). Attributes in $publish are written without
     * changes: their draft is published when it still may be.
     *
     * @param  array<string, array<string, string|null>>  $pending
     * @param  array<string, array<string, mixed>>  $loaded
     * @param  array<string, array<string, true>>  $reviewed
     * @param  array<string, list<string>>  $publish
     * @return list<string>
     *
     * @throws TranslationConflictException
     * @throws InvalidTranslation
     */
    private function write(array $pending, array $loaded, array $reviewed, array $publish = []): array
    {
        // The record was read again: start from what is stored now.
        $this->flush();

        $content = $this->content();
        $conflicts = [];
        $writes = [];

        foreach (array_keys($pending + $publish) as $locale) {
            $locale = (string) $locale;
            $entry = $loaded[$locale];
            $segments = $this->segments($locale);
            $byAttribute = [];

            foreach ($pending[$locale] ?? [] as $key => $text) {
                $attribute = $entry['segments'][$key][0] ?? null;

                if (is_string($attribute) && in_array($attribute, $this->attributes(), true)) {
                    $byAttribute[$attribute][$key] = $text;
                }
            }

            foreach ($publish[$locale] ?? [] as $attribute) {
                $byAttribute[$attribute] ??= [];
            }

            foreach ($byAttribute as $attribute => $attributeChanges) {
                $before = $entry['structure'][$attribute] ?? null;
                $sameStructure = is_array($before) && self::sameAnchors($before, $this->anchors($attribute));

                // Only a publish request: for the draft as loaded, under the
                // source as loaded. Otherwise nothing is published; the
                // editor shows what is stored now.
                if ($attributeChanges === [] && (! $sameStructure || $this->storedFingerprint($locale, $attribute) !== ($entry['stored'][$attribute] ?? null))) {
                    continue;
                }

                if (! $sameStructure) {
                    $conflicts[] = ['locale' => $locale, 'attribute' => $attribute, 'key' => null, 'reason' => TranslationConflictException::STRUCTURE, 'theirs' => null];

                    continue;
                }

                $remote = $content->texts($locale, $attribute);
                $changedRemotely = $this->storedFingerprint($locale, $attribute) !== ($entry['stored'][$attribute] ?? null);
                $attributeKeys = array_filter($segments, fn (Segment $segment): bool => $segment->attribute === $attribute);
                $texts = $changedRemotely ? $remote : array_intersect_key($entry['base'], $attributeKeys);

                foreach ($attributeChanges as $key => $text) {
                    $segment = $segments[$key] ?? null;

                    if ($segment === null || $segment->hash() !== ($entry['segments'][$key][1] ?? null)) {
                        $conflicts[] = ['locale' => $locale, 'attribute' => $attribute, 'key' => $key, 'reason' => TranslationConflictException::SOURCE, 'theirs' => $remote[$key] ?? null];

                        continue;
                    }

                    $theirs = $remote[$key] ?? null;
                    $base = $entry['base'][$key] ?? null;

                    if ($changedRemotely && self::loose($theirs) !== self::loose($base) && self::loose($theirs) !== $text) {
                        $conflicts[] = ['locale' => $locale, 'attribute' => $attribute, 'key' => $key, 'reason' => TranslationConflictException::CHANGED, 'theirs' => $theirs];

                        continue;
                    }

                    $texts[$key] = $text;
                }

                $writes[$locale][$attribute] = $texts;
            }
        }

        if ($conflicts !== []) {
            throw new TranslationConflictException($conflicts);
        }

        $changed = [];

        foreach ($writes as $locale => $attributes) {
            $segments = $this->segments($locale);

            foreach ($attributes as $attribute => $texts) {
                $byPath = [];
                $attributeSegments = array_filter($segments, fn (Segment $segment): bool => $segment->attribute === $attribute);

                foreach ($texts as $key => $text) {
                    if (isset($attributeSegments[$key]) && is_string($text) && trim($text) !== '') {
                        $byPath[$attributeSegments[$key]->path] = $text;
                    }
                }

                try {
                    $value = $byPath === [] ? null : $this->schema()->node($attribute)->rebuild('', $content->sourceValue($attribute), $byPath);
                } catch (InvalidTranslation $exception) {
                    $exception->locale = $locale;
                    $exception->key = Segment::keyOf($exception->path === null || $exception->path === '' ? $attribute : $attribute.'/'.$exception->path);

                    throw $exception;
                }

                $before = $this->layersFingerprint($locale, $attribute);

                if (! $this->supportsStates()) {
                    // Only single texts here: translated or not.
                    $this->record->setTranslation($attribute, $locale, $value);
                } elseif ($this->requiresReview()) {
                    $this->writeForReview($locale, $attribute, $value, $byPath, $this->sourcesAfter($locale, $attribute, $attributeSegments, $byPath, $pending[$locale] ?? [], $reviewed[$locale] ?? []));
                } else {
                    $sources = $this->sourcesAfter($locale, $attribute, $attributeSegments, $byPath, $pending[$locale] ?? [], $reviewed[$locale] ?? []);
                    $publication = $content->publishesPartially($attribute)
                        ? $content->partialPublication($locale, $attribute, $byPath, $sources ?? [], $this->cleared($attributeSegments, $pending[$locale] ?? []))
                        : null;

                    if ($publication !== null) {
                        $this->writePartially($locale, $attribute, $value, $byPath, $sources, $publication);
                    } elseif ($value === null) {
                        // Cleared: the draft, if there is one, or else the translation.
                        $content->draft($locale, $attribute) !== null
                            ? $this->record->forgetTranslationDraft($attribute, $locale)
                            : $this->record->setTranslation($attribute, $locale, null)->setTranslationSource($attribute, $locale, null);
                    } elseif ($content->publishable($locale, $attribute, $byPath, $sources ?? [])) {
                        $this->record->setTranslation($attribute, $locale, $value)
                            ->setTranslationSource($attribute, $locale, $sources)
                            ->forgetTranslationDraft($attribute, $locale);
                    } else {
                        $this->record->setTranslationDraft($attribute, $locale, $value, $sources);
                    }
                }

                // Confirming texts as still correct is a change too.
                if ($this->layersFingerprint($locale, $attribute) !== $before) {
                    $changed[$locale] = true;
                }
            }
        }

        return array_map('strval', array_keys($changed));
    }

    /**
     * Publish a working copy partially: readers get the publication (see
     * RecordContent::partialPublication()); the draft keeps what readers
     * don't get yet, and is forgotten when they get all of it. What is
     * published changes only when the publication does.
     *
     * @param  array<string, string>  $texts  the working copy by path
     * @param  array<string, string>|null  $sources  the working copy's
     * @param  array{texts: array<string, string>, sources: array<string, string>}  $publication
     *
     * @throws InvalidTranslation
     */
    private function writePartially(string $locale, string $attribute, mixed $value, array $texts, ?array $sources, array $publication): void
    {
        $content = $this->content();
        $published = $content->alignment($locale, $attribute, published: true)->texts;
        $publishedSources = array_intersect_key($content->sources($locale, $attribute, published: true), $published);

        if (! RecordContent::sameTexts($publication['texts'], $published) || $publication['sources'] != $publishedSources) {
            try {
                $publishedValue = $publication['texts'] === [] ? null : $this->schema()->node($attribute)->rebuild('', $content->sourceValue($attribute), $publication['texts']);
            } catch (InvalidTranslation $exception) {
                $exception->locale = $locale;
                $exception->key = Segment::keyOf($exception->path === null || $exception->path === '' ? $attribute : $attribute.'/'.$exception->path);

                throw $exception;
            }

            $this->record->setTranslation($attribute, $locale, $publishedValue)
                ->setTranslationSource($attribute, $locale, $publication['sources'] === [] ? null : $publication['sources']);
        }

        if ($value === null || RecordContent::sameTexts($texts, $publication['texts'])) {
            $this->record->forgetTranslationDraft($attribute, $locale);
        } else {
            $this->record->setTranslationDraft($attribute, $locale, $value, $sources);
        }
    }

    /**
     * Under review, a save is a draft: what readers see changes only when
     * a reviewer approves it. Clearing discards the draft (the published
     * translation stays: deleting it is its own action), and a draft that
     * has the published texts is forgotten, with their sources recorded
     * for the published translation.
     *
     * @param  array<string, string>  $texts  the working copy by path
     * @param  array<string, string>|null  $sources
     */
    private function writeForReview(string $locale, string $attribute, mixed $value, array $texts, ?array $sources): void
    {
        $content = $this->content();

        if ($value === null) {
            $this->record->forgetTranslationDraft($attribute, $locale);

            return;
        }

        if ($content->published($locale, $attribute) !== null && RecordContent::sameTexts($texts, $content->alignment($locale, $attribute, published: true)->texts)) {
            $this->record->forgetTranslationDraft($attribute, $locale)->setTranslationSource($attribute, $locale, $sources);

            return;
        }

        $this->record->setTranslationDraft($attribute, $locale, $value, $sources);
    }

    /**
     * The paths of the attribute's segments a save cleared.
     *
     * @param  array<string, Segment>  $segments  the attribute's, by key
     * @param  array<string, string|null>  $touched  changed segments by key
     * @return list<string>
     */
    private function cleared(array $segments, array $touched): array
    {
        $paths = [];

        foreach ($touched as $key => $text) {
            if (isset($segments[$key]) && (! is_string($text) || trim($text) === '')) {
                $paths[] = $segments[$key]->path;
            }
        }

        return $paths;
    }

    /**
     * The fingerprint of both layers as the record holds them now, pending
     * changes included: published value, draft and their sources.
     */
    private function layersFingerprint(string $locale, string $attribute): string
    {
        $record = $this->record;

        return self::fingerprint($this->supportsStates()
            ? [
                $record->getTranslation($attribute, $locale),
                $record->getTranslationSource($attribute, $locale),
                $record->getTranslationDraft($attribute, $locale),
                $record->getTranslationDraftSource($attribute, $locale),
            ]
            : [$record->getTranslation($attribute, $locale)]);
    }

    /**
     * What each translated segment was made from after this save: the
     * current source text for segments the translator wrote or confirmed;
     * what the working copy recorded before for the others, so a stale
     * translation never looks current because something else was saved.
     *
     * @param  array<string, Segment>  $segments  the attribute's, by key
     * @param  array<string, string>  $texts  translated texts by path
     * @param  array<string, string|null>  $touched  changed segments by key
     * @param  array<string, true>  $reviewed
     * @return array<string, string>|null
     */
    private function sourcesAfter(string $locale, string $attribute, array $segments, array $texts, array $touched, array $reviewed): ?array
    {
        $before = $this->content()->sources($locale, $attribute);
        $sources = [];

        foreach ($segments as $key => $segment) {
            if (! isset($texts[$segment->path])) {
                continue;
            }

            if (array_key_exists($key, $touched) || isset($reviewed[$key])) {
                $sources[$segment->path] = $segment->hash();
            } elseif (isset($before[$segment->path])) {
                $sources[$segment->path] = $before[$segment->path];
            }
        }

        return $sources === [] ? null : $sources;
    }

    /**
     * After a conflict: load what is stored now, keep the translator's texts
     * on top, and show what conflicted.
     *
     * @param  array<string, array<string, string|null>>  $pending
     */
    private function recover(Schema $root, array $pending, TranslationConflictException $exception): void
    {
        $loaded = $this->loaded($root->getRawState());

        foreach ($pending as $locale => $changes) {
            $previous = $loaded[$locale];
            $loaded[$locale] = $this->entry($locale);
            $texts = $this->storedTexts($locale);
            $conflicts = ['segments' => [], 'attributes' => []];

            $structural = [];

            foreach ($exception->conflicts as $conflict) {
                if ($conflict['locale'] !== $locale) {
                    continue;
                }

                if ($conflict['reason'] === TranslationConflictException::STRUCTURE) {
                    $structural[$conflict['attribute']] = true;
                } elseif ($conflict['key'] !== null) {
                    $conflicts['segments'][$conflict['key']] = ['reason' => $conflict['reason'], 'theirs' => $conflict['theirs']];
                }
            }

            foreach ($changes as $key => $text) {
                $attribute = $previous['segments'][$key][0] ?? null;

                if (isset($structural[$attribute]) || ! array_key_exists($key, $texts)) {
                    // The text no longer fits the source: keep it to copy from.
                    if ($text !== null && is_string($attribute)) {
                        $conflicts['attributes'][$attribute][] = $text;
                    }

                    continue;
                }

                $texts[$key] = $text;
            }

            $root->fillPartially(
                [self::TRANSLATIONS => [$locale => $texts]],
                [self::TRANSLATIONS.'.'.$locale],
            );

            $this->setConflicts($root, $locale, $conflicts);
        }

        $root->partialRawState([self::LOADED => $loaded]);
    }

    private function statePath(Schema $root, string $locale, string $key): string
    {
        $prefix = $root->getStatePath();

        return (filled($prefix) ? $prefix.'.' : '').self::TRANSLATIONS.'.'.$locale.'.'.$key;
    }

    /**
     * Fill a loaded locale's fields from what readers of another locale get
     * at a position (this one by default), lined up with the source shown
     * here. The texts become unsaved changes, to review and save; empty
     * fields only unless $overwrite.
     *
     * @param  array<string, string>|null  $position
     * @return int the fields filled
     *
     * @throws AuthorizationException
     */
    public function copyFrom(Schema $root, string $target, string $from, ?array $position = null, bool $overwrite = false): int
    {
        $this->authorizeTranslate($target);

        $position = $position === null ? $this->position() : array_intersect_key($position, $this->position()) + $this->position();

        // The same locale only from another position.
        if ($from === $target ? $position === $this->position() : ! $this->referenceOptions($target)->has($from)) {
            return 0;
        }

        $content = $this->content();
        $current = data_get($root->getRawState(), self::TRANSLATIONS.'.'.$target);
        $current = is_array($current) ? $current : [];
        $copied = 0;

        foreach ($this->segmentsByAttribute($target) as $attribute => $segments) {
            if ($segments === []) {
                continue;
            }

            $value = $this->dimensions() === []
                ? $this->record->getTranslation($attribute, $from)
                : Dimensions::within($position, fn (): mixed => $this->record->getDimensionalValue(
                    $attribute,
                    [Translatable::DIMENSION => $from],
                    fallback: $content->variesByPosition($attribute) ? array_keys($this->dimensions()) : false,
                ));

            if ($value === null) {
                continue;
            }

            $texts = $this->schema()->align($attribute, $content->sourceValue($attribute), $value)->texts;

            foreach ($segments as $segment) {
                $text = $texts[$segment->path] ?? null;

                if ($text === null || (! $overwrite && self::loose($current[$segment->key()] ?? null) !== null)) {
                    continue;
                }

                $current[$segment->key()] = $text;
                $copied++;
            }
        }

        if ($copied > 0) {
            $root->fillPartially([self::TRANSLATIONS => [$target => $current]], [self::TRANSLATIONS.'.'.$target]);
        }

        return $copied;
    }

    /*
    |--------------------------------------------------------------------------
    | Machine translation and glossary
    |--------------------------------------------------------------------------
    */

    public function canSuggest(string $locale): bool
    {
        return $this->config->getMachineTranslation() !== null && $this->canTranslate($locale);
    }

    /**
     * Fill a loaded locale's fields with machine translations, as unsaved
     * changes marked as suggested: one segment, or every empty one. They
     * are translated from the reference shown beside them (the source by
     * default), or from the source where the reference has no text.
     *
     * @return int|null the fields filled, null when the provider failed
     *
     * @throws AuthorizationException
     */
    public function suggest(Schema $root, string $locale, ?string $key = null): ?int
    {
        $this->authorizeTranslate($locale);

        $provider = $this->config->getMachineTranslation();
        $state = $root->getRawState();
        $current = data_get($state, self::TRANSLATIONS.'.'.$locale);

        if ($provider === null || ! is_array($current)) {
            return 0;
        }

        $source = $this->sourceLocale()->code;
        $reference = $this->config->isComparison() && is_string($state[self::REFERENCE] ?? null) && $this->referenceOptions($locale)->has($state[self::REFERENCE])
            ? $state[self::REFERENCE]
            : $source;
        $requests = [];

        foreach ($this->segments($locale) as $segmentKey => $segment) {
            if ($key !== null ? $segmentKey !== $key : self::loose($current[$segmentKey] ?? null) !== null) {
                continue;
            }

            $text = $reference === $source ? null : $this->referenceText($reference, $segment);
            $requests[$text === null ? $source : $reference][$segmentKey] = $text ?? $segment->text;
        }

        $suggested = data_get($state, self::SUGGESTED.'.'.$locale);
        $suggested = is_array($suggested) ? $suggested : [];
        $filled = 0;

        try {
            foreach ($requests as $from => $texts) {
                foreach (array_chunk($texts, 50, preserve_keys: true) as $batch) {
                    $results = $provider->translate(array_values($batch), (string) $from, $locale);

                    foreach (array_keys($batch) as $index => $segmentKey) {
                        $result = $results[$index] ?? null;

                        if (is_string($result) && trim($result) !== '') {
                            $current[$segmentKey] = $suggested[$segmentKey] = trim($result);
                            $filled++;
                        }
                    }
                }
            }
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        if ($filled > 0) {
            $root->fillPartially([self::TRANSLATIONS => [$locale => $current]], [self::TRANSLATIONS.'.'.$locale]);

            $all = data_get($root->getRawState(), self::SUGGESTED);
            $all = is_array($all) ? $all : [];
            $all[$locale] = $suggested;
            $root->partialRawState([self::SUGGESTED => $all]);
        }

        return $filled;
    }

    /**
     * A row asked for a suggestion: "locale|segment key|nonce".
     */
    public function resolveSuggestRequest(Schema $root, ?string $request): void
    {
        $root->partialRawState([self::SUGGEST => null]);

        [$locale, $key] = array_pad(explode('|', (string) $request), 2, '');

        if (! $this->locales()->has($locale) || ! isset($this->segments($locale)[$key])) {
            return;
        }

        self::notifySuggested($this->suggest($root, $locale, $key));
    }

    /**
     * @internal Shared with the locale panel.
     */
    public static function notifySuggested(?int $filled): void
    {
        match (true) {
            $filled === null => Notification::make()->danger()->title(__('tipi-filament-translations::editor.suggest.failed'))->send(),
            $filled === 0 => Notification::make()->warning()->title(__('tipi-filament-translations::editor.suggest.none'))->send(),
            default => Notification::make()->success()->title(trans_choice('tipi-filament-translations::editor.suggest.filled', $filled, ['count' => $filled]))->send(),
        };
    }

    /**
     * Whether a segment holds the machine suggestion it was filled with,
     * unedited.
     */
    public function isSuggested(array|object $state, string $locale, string $key): bool
    {
        $suggested = data_get($state, self::SUGGESTED.'.'.$locale.'.'.$key);

        return is_string($suggested) && self::loose(data_get($state, self::TRANSLATIONS.'.'.$locale.'.'.$key)) === self::loose($suggested);
    }

    /**
     * Glossary warnings for a segment's text: terms of the source that the
     * translation doesn't render as the glossary says.
     *
     * @return list<string>
     */
    public function glossaryWarnings(string $locale, Segment $segment, ?string $text): array
    {
        if (! $this->config->hasGlossary() || self::loose($text) === null) {
            return [];
        }

        $terms = $this->glossaryTerms[$locale] ??= $this->config->getGlossaryTerms($this->record, $this->sourceLocale()->code, $locale);
        $source = self::plainText($segment->text);
        $target = mb_strtolower(self::plainText((string) $text));
        $warnings = [];

        foreach ($terms as $term => $translations) {
            if (! preg_match('/(?<![\p{L}\p{N}])'.preg_quote($term, '/').'(?![\p{L}\p{N}])/iu', $source)) {
                continue;
            }

            if ($translations === false) {
                if (! str_contains($target, mb_strtolower($term))) {
                    $warnings[] = __('tipi-filament-translations::editor.glossary.keep', ['term' => $term]);
                }
            } elseif ($translations !== [] && ! array_any($translations, fn (string $translation): bool => str_contains($target, mb_strtolower($translation)))) {
                $warnings[] = __('tipi-filament-translations::editor.glossary.translate', ['term' => $term, 'translations' => '“'.implode('”, “', $translations).'”']);
            }
        }

        return $warnings;
    }

    /**
     * A text without the editor's tags.
     */
    private static function plainText(string $text): string
    {
        return (string) preg_replace('#</?[a-z]+[1-9][0-9]*/?>#', '', $text);
    }

    /**
     * Write texts of a locale from outside the editor (an import), through
     * the same path as a save: validated, merged into what is stored now,
     * published or kept as a draft by the same rules, with the source each
     * text was translated from.
     *
     * @param  array<string, string|null>  $texts  segment key => text
     * @return bool whether anything stored changed
     *
     * @throws AuthorizationException
     * @throws InvalidTranslation
     * @throws TranslationConflictException
     */
    public function importTexts(string $locale, array $texts): bool
    {
        $this->authorizeTranslate($locale);

        $segments = $this->segments($locale);
        $pending = [];

        foreach ($texts as $key => $text) {
            if (isset($segments[$key])) {
                $pending[$locale][$key] = SegmentText::read($segments[$key], $text, $this->placeholders());
            }
        }

        if ($pending === []) {
            return false;
        }

        $loaded = [$locale => $this->entry($locale)];
        $changed = $this->within(fn (): array => $this->record->lockTranslationsForUpdate(fn (): array => $this->write($pending, $loaded, [])));
        $this->flush();
        $this->markDrafted($changed);

        return $changed !== [];
    }

    /**
     * A segment's place for people: the field, where in it, and what kind
     * of text it is.
     */
    public function segmentLabel(Segment $segment): string
    {
        $parts = [$this->schema()->label($segment->attribute), ...$segment->context];

        if ($segment->role !== 'text') {
            $parts[] = __('tipi-filament-translations::editor.roles.'.$segment->role);
        }

        return implode(' › ', $parts);
    }

    /**
     * Remove every value of a locale.
     *
     * @throws AuthorizationException
     */
    public function deleteTranslation(string $locale): void
    {
        if (! $this->canDelete($locale)) {
            throw new AuthorizationException;
        }

        $this->within(function () use ($locale): void {
            // Away from the default position, only what varies by it: the
            // rest is the same at every position.
            $attributes = $this->isDefaultPosition()
                ? $this->attributes()
                : array_values(array_filter($this->attributes(), $this->variesByPosition(...)));

            if ($this->isDefaultPosition()) {
                $this->record->forgetTranslations($locale);
            } else {
                foreach ($attributes as $attribute) {
                    $this->record->setTranslation($attribute, $locale, null);
                }
            }

            if ($this->supportsStates()) {
                foreach ($attributes as $attribute) {
                    $this->record->forgetTranslationDraft($attribute, $locale)->setTranslationSource($attribute, $locale, null);
                }
            }

            $this->record->save();
        });

        $this->flush();
    }

    /*
    |--------------------------------------------------------------------------
    | Translation states
    |--------------------------------------------------------------------------
    */

    public function supportsStates(): bool
    {
        return Introspection::usesStates($this->record);
    }

    /**
     * @throws AuthorizationException
     */
    public function markCurrent(string $locale): void
    {
        $this->authorizeTranslate($locale);

        // Reviewed against the current source: every translated segment is
        // current, with the fingerprint of the source text it now matches.
        // The sources and the outdated mark change together, or not at all.
        $this->record->getConnection()->transaction(function () use ($locale): void {
            $this->within(fn () => $this->record->lockTranslationsForUpdate(fn () => $this->currentSources($locale)));
            $this->record->markTranslationCurrent($locale);
        });

        $this->flush();
    }

    /**
     * Inside the lock: record the current source of every translated
     * segment of the locale, in both layers.
     */
    private function currentSources(string $locale): void
    {
        $this->flush();
        $content = $this->content();

        foreach ($this->attributes() as $attribute) {
            $hashes = [];

            foreach ($content->segments()[$attribute] ?? [] as $segment) {
                $hashes[$segment->path] = $segment->hash();
            }

            // Both layers: the published translation and the draft.
            $current = fn (bool $published): ?array => array_intersect_key($hashes, $content->alignment($locale, $attribute, $published)->texts) ?: null;

            $this->record->setTranslationSource($attribute, $locale, $current(true));

            $draft = $content->draft($locale, $attribute);

            if ($draft !== null) {
                $this->record->setTranslationDraft($attribute, $locale, $draft, $current(false));
            }
        }
    }

    /**
     * @throws AuthorizationException
     */
    public function markOutdated(string $locale): void
    {
        $this->authorizeTranslate($locale);
        $this->record->markTranslationOutdated($locale);
        $this->flush();
    }

    /**
     * @throws AuthorizationException
     */
    public function setWorkflowStatus(string $locale, ?BackedEnum $status): void
    {
        $this->authorizeTranslate($locale);
        $this->record->setTranslationStatus($locale, $status);
        $this->flush();
    }

    /*
    |--------------------------------------------------------------------------
    | Review
    |--------------------------------------------------------------------------
    |
    | With TranslationEditor::requireReview(), saves are drafts and a
    | reviewer publishes them. The status is the locale's, at every
    | position: approving publishes the drafts of every position.
    |
    |     public function reviewTranslation(User $user, Wine $wine, string $locale): bool
    |
    | Without that ability defined, review is off.
    |
    */

    /**
     * Whether saves of this record wait for a reviewer.
     */
    public function requiresReview(): bool
    {
        if ($this->reviewing !== null) {
            return $this->reviewing;
        }

        if (! $this->config->requiresReview($this->record)) {
            return $this->reviewing = false;
        }

        if (! $this->supportsStates()) {
            throw new LogicException(sprintf('Review needs translation states: use %s on [%s].', HasTranslationStates::class, $this->record::class));
        }

        // Fails early when the statuses can't be told.
        $this->config->getReviewStatuses();

        return $this->reviewing = $this->defines('reviewTranslation');
    }

    public function canReview(string $locale): bool
    {
        return $this->requiresReview()
            && $this->offeredLocales()->has($locale)
            && $locale !== $this->sourceLocale()->code
            && $this->allows('reviewTranslation', $locale, []) === true;
    }

    /**
     * Where the locale's review stands (see ReviewStatuses::roleOf()).
     */
    public function reviewRole(string $locale): ?string
    {
        return $this->requiresReview() ? $this->config->getReviewStatuses()->roleOf($this->record->getTranslationState($locale)?->status) : null;
    }

    /**
     * The positions where the locale has drafts, by their key ("" for the
     * default position), in the order of the dimensions' values.
     *
     * @return array<string, array<string, string>>
     */
    public function draftPositions(string $locale): array
    {
        if (! $this->supportsStates()) {
            return [];
        }

        $drafts = $this->record->getTranslationState($locale)?->drafts;
        $default = $this->defaultPosition();
        $positions = [];

        foreach (is_array($drafts) ? $drafts : [] as $key => $entry) {
            [$attribute, $at] = array_pad(explode('@', (string) $key, 2), 2, null);

            if (! is_array($entry) || ($entry['value'] ?? null) === null || ! in_array($attribute, $this->attributes(), true)) {
                continue;
            }

            $position = $default;

            if ($at !== null && $at !== '') {
                try {
                    $position = array_replace($default, array_intersect_key(Coordinate::fromKey($at)->values(), $default));
                } catch (Throwable) {
                    continue;
                }
            }

            $positions[$position === $default ? '' : Dimensions::coordinate($position)->key()] = $position;
        }

        uksort($positions, fn (string $a, string $b): int => $a === '' ? -1 : ($b === '' ? 1 : strcmp($a, $b)));

        return $positions;
    }

    public function hasDrafts(string $locale): bool
    {
        return $this->draftPositions($locale) !== [];
    }

    public function canSubmitForReview(string $locale): bool
    {
        return $this->requiresReview()
            && $this->canTranslate($locale)
            && $this->reviewRole($locale) !== ReviewStatuses::IN_REVIEW
            && $this->hasDrafts($locale);
    }

    /**
     * Ask for a review of the locale's drafts.
     *
     * @throws AuthorizationException
     */
    public function submitForReview(string $locale, ?string $comment = null): void
    {
        if (! $this->canSubmitForReview($locale)) {
            throw new AuthorizationException;
        }

        $this->record->setTranslationStatus($locale, $this->config->getReviewStatuses()->inReview);
        $this->flush();

        TranslationWorkflow::reviewed($this, $locale, TranslationReview::SUBMITTED, $comment);
    }

    public function canApprove(string $locale): bool
    {
        return $this->canReview($locale) && $this->hasDrafts($locale);
    }

    /**
     * Approve the locale: publish its drafts at every position, by the
     * usual rules (RecordContent::publishable(), partial publishing). A
     * draft that may not be published (incomplete, or outdated texts
     * readers don't see already) stays a draft.
     *
     * @return array{published: list<string>, kept: list<string>} attributes, with their position away from the default one
     *
     * @throws AuthorizationException
     * @throws TranslationLockException
     */
    public function approve(string $locale, ?string $comment = null): array
    {
        if (! $this->canApprove($locale)) {
            throw new AuthorizationException;
        }

        $result = ['published' => [], 'kept' => []];

        $this->record->getConnection()->transaction(function () use ($locale, &$result): void {
            foreach ($this->draftPositions($locale) as $position) {
                $editor = $position === $this->position() ? $this : (new self($this->config, $this->record, $position))->forReporting();
                $outcome = $editor->within(fn (): array => $this->record->lockTranslationsForUpdate(fn (): array => $editor->publishDrafts($locale)));
                $suffix = $position === $this->defaultPosition() ? '' : ' ('.$this->positionLabel($position).')';

                foreach ($outcome as $attribute => $published) {
                    $result[$published ? 'published' : 'kept'][] = $this->schema()->label($attribute).$suffix;
                }
            }

            $this->record->setTranslationStatus($locale, $this->config->getReviewStatuses()->approved);
        });

        $this->flush();

        TranslationWorkflow::reviewed($this, $locale, TranslationReview::APPROVED, $comment);

        return $result;
    }

    /**
     * Inside the lock, at the editor's position: publish the locale's
     * drafts that may be. Away from the default position, only those of
     * attributes that vary by it: the others are the same everywhere.
     *
     * @return array<string, bool> attribute => published (false: kept as a draft)
     *
     * @throws InvalidTranslation
     */
    private function publishDrafts(string $locale): array
    {
        $this->flush();
        $content = $this->content();
        $outcome = [];

        foreach ($this->attributes() as $attribute) {
            if ($content->draft($locale, $attribute) === null || (! $this->isDefaultPosition() && ! $this->variesByPosition($attribute))) {
                continue;
            }

            $texts = $content->alignment($locale, $attribute)->texts;
            $sources = $content->sources($locale, $attribute);
            $value = $content->draft($locale, $attribute);
            $publication = $content->publishesPartially($attribute) ? $content->partialPublication($locale, $attribute, $texts, $sources) : null;

            if ($publication !== null) {
                $this->writePartially($locale, $attribute, $value, $texts, $sources ?: null, $publication);
                $outcome[$attribute] = ! $this->record->hasTranslationDraft($attribute, $locale);
            } elseif ($content->publishable($locale, $attribute, $texts, $sources)) {
                $this->record->setTranslation($attribute, $locale, $this->schema()->node($attribute)->rebuild('', $content->sourceValue($attribute), $texts))
                    ->setTranslationSource($attribute, $locale, $sources ?: null)
                    ->forgetTranslationDraft($attribute, $locale);
                $outcome[$attribute] = true;
            } else {
                $outcome[$attribute] = false;
            }
        }

        return $outcome;
    }

    public function canRequestChanges(string $locale): bool
    {
        return $this->canReview($locale) && $this->reviewRole($locale) === ReviewStatuses::IN_REVIEW;
    }

    /**
     * @throws AuthorizationException
     */
    public function requestChanges(string $locale, string $comment): void
    {
        if (! $this->canRequestChanges($locale)) {
            throw new AuthorizationException;
        }

        $this->record->setTranslationStatus($locale, $this->config->getReviewStatuses()->afterChangesRequested());
        $this->flush();

        TranslationWorkflow::reviewed($this, $locale, TranslationReview::CHANGES_REQUESTED, $comment);
    }

    /**
     * After a save under review that changed locales: an approved locale
     * (or one with no status) with drafts again is a draft. In review and
     * changes requested stay: the reviewer sees the new drafts.
     *
     * @param  list<string>  $locales
     */
    private function markDrafted(array $locales): void
    {
        if ($locales === [] || ! $this->requiresReview()) {
            return;
        }

        $statuses = $this->config->getReviewStatuses();

        foreach ($locales as $locale) {
            $status = $this->record->getTranslationState($locale)?->status;

            if (($status === null || $statuses->roleOf($status) === ReviewStatuses::APPROVED) && $this->hasDrafts($locale) && $statuses->draft !== $status) {
                $this->record->setTranslationStatus($locale, $statuses->draft);
            }
        }

        $this->flush();
    }

    /**
     * Under review, a segment's saved working text beside its published
     * text, what readers see until it is approved. Null without a draft of
     * the attribute, or when the draft has the same text.
     *
     * @return array{published: string|null, working: string|null}|null
     */
    public function reviewChange(string $locale, Segment $segment): ?array
    {
        if (! $this->requiresReview() || $this->content()->draft($locale, $segment->attribute) === null) {
            return null;
        }

        $published = $this->content()->alignment($locale, $segment->attribute, published: true)->texts[$segment->path] ?? null;
        $working = $this->alignment($locale, $segment->attribute)->texts[$segment->path] ?? null;

        return self::loose($published) === self::loose($working) ? null : ['published' => $published, 'working' => $working];
    }

    /**
     * Whether the application defines an ability (or the resource skips
     * authorization).
     */
    private function defines(string $ability): bool
    {
        $resource = $this->config->getResource();

        if ($resource !== null && $resource::shouldSkipAuthorization()) {
            return true;
        }

        $policy = Gate::getPolicyFor($this->record);

        return Gate::has($ability) || ($policy !== null && method_exists($policy, $ability));
    }

    /*
    |--------------------------------------------------------------------------
    | Assignment
    |--------------------------------------------------------------------------
    |
    | Needs the workflow tables ([tipi.filament-translations.workflow]).
    | Who may assign is the "assignTranslation" ability (record, locale),
    | or without it the permission to edit the record.
    |
    */

    public function supportsAssignments(): bool
    {
        return WorkflowConfig::current()->tables;
    }

    public function canAssign(string $locale): bool
    {
        if (! $this->supportsAssignments() || ! $this->offeredLocales()->has($locale) || $locale === $this->sourceLocale()->code) {
            return false;
        }

        return $this->allows('assignTranslation', $locale, []) ?? $this->canUpdateRecord();
    }

    /*
    |--------------------------------------------------------------------------
    | Status
    |--------------------------------------------------------------------------
    */

    public function progress(): TranslationProgress
    {
        return $this->progress ??= TranslationProgress::of($this->content(), $this->offeredLocales()->except($this->sourceLocale()->code));
    }

    public function localeProgress(string $locale): LocaleProgress
    {
        return $this->progress()->locale($locale)
            ?? TranslationProgress::of($this->content(), $this->registry->all()->only([$locale]))->locale($locale);
    }

    /**
     * The locale readers of the content context see instead of a missing
     * attribute, or null when they see nothing.
     */
    public function fallbackLocale(string $attribute, string $locale): ?Locale
    {
        if ($this->content()->published($locale, $attribute) !== null) {
            return null;
        }

        $resolved = $this->inContentContext(fn () => $this->within(fn () => $this->record->resolveTranslation($attribute, $locale)));

        return $resolved->isFallback() ? $this->registry->find((string) $resolved->locale) : null;
    }

    /**
     * Run the callback with the content context current, so fallback
     * resolves as readers of that context see it.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function inContentContext(Closure $callback): mixed
    {
        $context = $this->context();
        $previous = $this->contexts->current()->name;

        if ($previous === $context->name) {
            return $callback();
        }

        $this->contexts->setCurrent($context->name);

        try {
            return $callback();
        } finally {
            $this->contexts->setCurrent($previous);
        }
    }

    public function flush(): void
    {
        $this->progress = null;
        $this->localeSegments = [];
        $this->content?->flush();
    }

    /*
    |--------------------------------------------------------------------------
    | Resource integration
    |--------------------------------------------------------------------------
    */

    public function recordTitle(): string
    {
        $resource = $this->config->getResource();

        $title = $resource === null ? null : $resource::getRecordTitle($this->record);

        return filled($title) ? strip_tags((string) $title) : (string) $this->record->getKey();
    }
}
