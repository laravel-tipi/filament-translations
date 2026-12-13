# Design: editing across dimensions, the locale switcher, copying

Status: **implemented** in 0.6.0 (unreleased), as approved: reload on position change, locale-only fields editable under a note, inherited texts counted as translated when their source matches. Differences from the proposal are noted where they apply.

Requires Translations `^0.6.1` and content-dimensions `^0.3`.

This covers the first three editor improvements, in this order:

1. The searchable locale switcher. It is independent of the rest and can ship first.
2. The dimension bar: editing attributes that vary by locale and by other dimensions (market) too.
3. "Copy from": filling a target from another locale or another market.

The later ideas are in [Later](#later). They need their own designs.

## Naming

"Context" already has a meaning in this package. `TranslationEditor::context()` is a Localization locale context, the set of locales the content is published in. To avoid a second meaning:

- **Dimension bar**: the row of pickers for the dimensions other than the locale.
- **Position**: the values the editor edits at, for example `market:russia`. This is a content-dimensions `Coordinate` without the locale.
- The **default position** is every dimension at its default value. Today's editor only edits there.

## 1. Searchable locale switcher

Tabs stay for up to five locales (`TABS_LIMIT`). Above that, a searchable dropdown replaces the native `<select>`:

```
┌ Georgian  ·  12/20  ● ────────────────▾┐
│ 🔍 Search locales…                     │
│ NEEDS WORK                             │
│  Georgian   ka    12/20   ●            │  ● unsaved changes
│  German     de     3/20   ⏱            │  ⏱ outdated
│  Russian    ru     0/20   ⚠            │  ⚠ validation errors
│ DONE                                   │
│  French     fr    20/20                │
│  Basque     eu    20/20   inactive     │
└────────────────────────────────────────┘
```

- **Search** matches the name, the code and the native name. Arrow keys move, Enter picks, Escape closes.
- **Groups**: "Needs work" (missing, incomplete or outdated) comes first, then "Done". Within each group, locales keep the registry's order. With no search text, the active locale stays where it is, and the list doesn't jump while someone works.
- **Badges** stay the same as today: progress, outdated, inactive and errors. A new **unsaved dot** marks a locale with changes in this session. It comes from `RecordEditor::isChanged()` for each loaded locale. Tabs get the dot too.
- **Keyboard shortcuts**: `mod+alt+↓` and `mod+alt+↑` move to the next or previous locale. A new **"Save and next"** action (`mod+shift+s`) saves, then opens the next locale that needs work.
- The component is Alpine on Filament's dropdown and input styles, with no new JS dependency. The state is the same `locale` field, so `switchLocale()` doesn't change.
- `LocaleNavigation::Select` keeps its name and now means the searchable dropdown. No configuration changes.

## 2. The dimension bar

### What appears

The bar appears only when one of the form's translatable attributes varies by a dimension other than the locale. Today's editor stays as it is for locale-only models.

```
 Market [ Russia ▾ ]                         ← dimension bar (one picker per dimension)
 [ Georgian · 12/20 ▾ ]   Reference [ English (source) ▾ ]
 ───────────────────────────────────────────────────────
 Bottle name        Saperavi Reserve        │ [                         ]
   varies by market                         │  Inherits "საფერავი" from Default · Override
 Tasting notes      Dark cherry…            │ [ მუქი ალუბალი…           ]
 ▸ Same in every market (3 fields)          ← collapsed outside the default position
```

- **Dimensions**: those that the form's translatable attributes vary by, other than the locale, in the registry's order.
- **Values**: `Dimensions::values($key)`, which is `ListsValues` from content-dimensions 0.3. Its `label()` names the picker.
  - A dimension that doesn't list its values gets no picker. The editor edits it at its default value only, and the bar says so in a hint, so it's never silent.
  - `TranslationEditor::dimensionValues('market', fn (Model $record): array => …)` narrows the values for each record, for example to the markets where a wine is sold.
- **URL**:
  - On the page presentation, each dimension is in the query string by its key: `?locale=ka&market=russia`. Default values are left out, so today's links keep working.
  - Livewire's `queryString()` method lets the parameters follow the registered dimensions.
  - Modals keep the position in their state only.

### How it works: one position per editor

A `RecordEditor` edits at one position. Every read and write runs inside `Dimensions::within($position, …)`. The Translations rule "methods address the locale, other dimensions come from the current context" then makes these position-aware without changing them:

- `getTranslation()`, drafts and sources (state keys like `bottle_name@market:russia` since 0.6)
- `lockTranslationsForUpdate()`
- conflict detection

The editor's state stays keyed by locale (`translations.ka.…`), as today.

Changing the position reloads the editor instead of keeping several positions in one state:

- **On the page**: a picker change navigates to the new URL. Filament's unsaved-changes alert already guards it.
- **In a modal**: the same check happens inside the modal. With unsaved changes, the user chooses "Save and switch", "Discard" or "Cancel".

Implemented as an inline prompt under the pickers, on the page and in modals alike; the page then opens the new URL, and a modal is mounted again with the position in its arguments.

**Recommendation:** reload, rather than keying the state by full coordinate. Keying by coordinate would touch every state path, the save loop, conflicts and the unsaved-hash logic, and translators rarely edit two markets in one save.

### Source text

The source is the source locale **at the same position**, falling back across the non-locale dimensions only. It is read with `getDimensionalValue($attribute, ['locale' => $source], fallback: [...other dimensions])`.

For example, Russia's English bottle name is the Russian-market English if there is one, otherwise the EU's, then the default's. It never falls back to another language.

Today `RecordContent::sourceValue()` reads with no fallback. At a non-default position, it would find nothing to translate.

The reference column (comparison layout) reads the same way: another language's text falls back to what it inherits. (Implemented without the "from Default" note on the reference.)

### Target fields: stored or inherited

Fields keep showing exactly what is stored at the position. This is today's rule: segments never show a fallback.

When nothing is stored there, the field is empty and shows a hint:

> Inherits "საფერავი" from Default · **Override**

- The inherited value comes from `resolveDimensionalValue($attribute, fallback: [...other dimensions])`. Its `source` coordinate names where it came from, using the dimensions' `values()` labels.
- **Override** fills the field with the inherited text to edit.
- Once a field is overridden, the hint changes to **"Reset to inherited"**. Reset clears the field. Saving then stores null at the position, and readers inherit again.
- **Documents** (Markdown, rich text) override as a whole attribute, never a single segment. An attribute is stored whole at a coordinate, so an override is the whole attribute. Override fills every segment.

### Progress at a position

Readers at a position see the stored value, or the inherited one. Progress counts what they see:

- **Stored segments** count as today.
- **Inherited segments** count as translated **only when they were translated from the source text the position shows**.
  - The inherited translation's sources (its state key at the coordinate it came from) are compared with the source's segment hashes at the position, by the same comparison as stale detection.
  - When English is overridden for Russia but Georgian is inherited from Default, Georgian is translated from the wrong English. It counts as **outdated**: "Source differs in Russia: override to translate it."
- Locale-only attributes count the same at every position.

`LocaleProgress` gets an `inherited` count beside `translated`. The badge reads `12/20 (5 inherited)` in its tooltip, not in the badge.

**Known limits:**

- **Workflow status and the "outdated since" mark** stay per locale. They live in the locale's `translation_states` row, and 0.6 made only drafts and sources per position. They are shown at every position.
- **The table column and the status filter** keep reporting the default position. Adding a position to them is part of [Segment filters](#later).

### Locale-only attributes

At the default position, nothing changes.

At any other position, attributes that vary by the locale alone collapse into **"Same in every market"**:

- The section is closed by default, and its title names the dimensions ("Same in every market and channel").
- Its fields stay **editable**, under a note: "Changes apply everywhere".
- **Alternative**: make them read-only outside the default position. That's safer, but it forces a trip back to Default for a typo.

**Recommendation:** editable, with the note.

### Authorization

The `translate` and `deleteTranslation` abilities get the position as an extra argument, so a policy can limit translators to their markets:

```php
public function translate(User $user, Wine $wine, string $locale, ?Coordinate $position = null): bool
```

PHP passes extra arguments to methods that don't declare them, so existing policies keep working.

A position the user can't translate at doesn't appear in its picker.

### API additions

```php
$editor->dimensionValues('market', fn (Wine $wine): array => $wine->markets->pluck('name', 'code')->all());
$editor->defaultPosition(['market' => 'eu']);   // where the editor opens; dimension defaults otherwise
```

The `TranslateAction` and `TranslateRecord` page also accept a starting position. For example, `TranslateAction::make()->position(['market' => 'russia'])` opens the editor in Russia from a market-filtered table.

## 3. Copy from

Copying fills target segments from another locale or another position. It never fills them from machine translation; that is a [later](#later) feature.

- **One segment**: a copy button on each segment row copies the reference column's text. This is for close variants, such as pt-PT to pt-BR or de-DE to de-CH. (It existed already.)
- **The whole locale**: an action on the locale panel, "Copy from…", opens a small form:
  - **From**: any reference locale, at this position or another one.
  - **Fill**: "empty fields only" (the default) or "all fields".
  - **Attributes**: all of them, by default.
- **Where copied text goes**: it lands in the form as unsaved changes and is never saved directly. The translator reviews it, the unsaved dot shows, and Save validates and records sources as usual.
- **Sources**: they record the source texts the copy was made against, so outdated detection keeps working.
- **Structure**: copies follow the source's structure. Segments are matched by key and alignment, as references are today. A text whose segment doesn't exist in the source is skipped.

Copying from another position is the same action with a different "From". It covers "Russia is like the EU except for two fields".

## Testing

- **Feature tests**:
  - the editor at a position, run on all five engines, against a new `Bottle` fixture (JSON storage) whose label and story vary by locale and market;
  - inherited and overridden fields;
  - reset to inherited;
  - progress when the source is overridden at the position;
  - authorization with a position;
  - copying.
- **Browser tests**:
  - switching markets with unsaved changes, on the page and in a modal;
  - the searchable switcher's keyboard use and search;
  - "Save and next".

## Phases

| Phase | Work | Size |
|---|---|---|
| A | Searchable switcher, unsaved dot, next/previous keys, Save and next | small |
| B | Dimension bar: position, source fallback, inherited fields, progress, collapsed locale-only group, authorization, URL | large |
| C | Copy from (segment, locale, other position) | medium |

**Recommendation:** A, B and C in order, as separate reviewable changes, all in one release (0.6.0 of filament-translations).

## Later

These were agreed earlier and get their own designs after this one:

- segment filters (untranslated, outdated, with errors), including the table filter at a position
- length hints
- a dashboard widget
- machine-translation suggestions
- glossary checks
- XLIFF and CSV export and import
- assignment and review

## Questions for review

1. **Changing position**: reload the editor, as recommended, or keep several positions in one unsaved state?
2. **Locale-only attributes** outside the default position: editable with a note, as recommended, or read-only?
3. **Inherited progress**: should inherited segments count as translated when their source matches? Recommended: yes, since readers see them.
4. **Release number**: should 0.6.0 of filament-translations carry all three phases?
