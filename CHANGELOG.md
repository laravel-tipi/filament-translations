# Changelog

## 0.7.0

### Added
- **Review**: `TranslationEditor::requireReview()`. Every save (and import) is a draft until a reviewer approves the locale. **Submit for review**, **Approve** and **Request changes** are in a locale's menu, behind a new `reviewTranslation` ability (record, locale); without that ability defined, review is off.
  - Approving publishes the locale's drafts at every position by the usual rules; drafts that may not be published yet stay drafts and are named.
  - Reviewers see the published text under each changed text with a word-level diff, and a **Changes** segment filter.
  - Statuses come from `Enums\ReviewStatus` set as Translations' `states.status_enum`, or the application's enum mapped with `reviewStatuses()`. Review is per locale, in every market.
- **Assignment**:
  - **Assign…** in a locale's menu, and `AssignTranslationsBulkAction`: assignees, due date, comment.
  - Assignee initials on `TranslationsColumn`'s badges, the `TranslationAssignmentFilter` ("Assigned to me"), and **My assignments** in `TranslationProgressWidget`.
  - New abilities and settings: `assignTranslation` (falls back to the edit permission) and `assignableUsers()`.
  - Assignments end when the locale is approved, when replaced, or with **Mark done**.
- **Review history** with comments, shown above the locale's texts.
- **Database notifications** (when the panel has them) for assignments, submissions (`reviewers()`), approvals and requested changes.
- **Events**: `TranslationSubmitted`, `TranslationApproved`, `TranslationChangesRequested`, `TranslationAssigned`.
- **The package's first configuration file and tables**: `config/tipi/filament-translations.php` with `workflow.tables` (opt-in), which turns on `translation_assignments` and `translation_reviews`. They are declared with DB Schema, with `translatable_id` following Translations' `polymorphic.key_type`. Their models can be extended (`assignment_model`, `review_model`), and `user_model` sets the users' model.

### Changed
- `laravel-tipi/db-schema` is required, not only a development dependency. Translations already requires it, so applications have it.
- Under review, the per-field **Publish when saving** and **Change status** are hidden: approving publishes, and review sets the status.

## 0.6.1

### Added
- **Segment filters** in each locale panel: All, Needs work, Missing, Outdated, Errors (and Glossary with a glossary), with counts. They filter in the browser, by the texts as stored; rows with errors are never hidden.
- **Markets in tables**: `TranslationStatusFilter` has a picker per dimension for models that vary by more than the locale, and filters at that position; `TranslationsColumn` follows it (or `->position([...])`), and its badges open the editor there.
- **Length hints** under plain-text fields: a live count against the field's `maxLength`, or beside the source's length with a hint when much longer or shorter. Counted as validation counts; never blocking. `TranslationEditor::lengthHints(false)` hides them.
- **XLIFF 1.2 and CSV export and import** for translation agencies: `ExportTranslationsBulkAction` (and **Export…** in a locale's actions), `ImportTranslationsAction` with a preview. Imports are saved as the editor saves; texts whose source changed since the export, or changed here since, are conflicts and left out.
- **Machine-translation suggestions**: `TranslationEditor::machineTranslation()` with a `Contracts\TranslationProvider` or a closure (`MachineTranslation\CallbackProvider`). **Suggest** per row and **Suggest for empty fields**: unsaved changes, marked until edited or saved.
- **Glossary warnings**: `TranslationEditor::glossary()` with a closure or a `Contracts\Glossary`. Never blocking.
- **Dashboard widget** `TranslationProgressWidget`: records complete and outdated per resource and locale, cached, with a market picker; `php artisan translations:progress [--warm]` counts from the scheduler.
- `ext-zip` is suggested, for exporting several locales as XLIFF at once.

### Fixed
- Texts inherited from another market without a recorded source (stored outside the editor) counted as current even when the source differs at the market they're shown in. They are now compared with the source where they are stored.

## 0.6.0

The version follows Translations 0.6, which it requires; there is no 0.4.0 or 0.5.0 of this package, and it follows 0.3.0. Translations is built on [laravel-tipi/content-dimensions](https://github.com/laravel-tipi/content-dimensions) since 0.5: the editor edits through Translations' public API, and edits attributes that vary by other dimensions than the locale (a market) too. See "Upgrading from 0.3" below.

### Added
- **Markets and other dimensions**: for attributes that vary by other dimensions too, the editor edits at a position chosen with a picker per dimension (values from content-dimensions' `ListsValues`, or `TranslationEditor::dimensionValues()`), opening at each dimension's root value or `TranslationEditor::defaultPosition()`, or `TranslateAction::position()`. The page keeps the position in its URL (`?locale=ka&market=russia`). Switching reloads the editor, after asking what to do with unsaved changes (save, discard or stay). The source falls back across the other dimensions, never to another language; empty fields show what they inherit from another position, with **Override** and **Reset to inherited**; progress counts inherited texts as translated when they were translated from the source the position shows, and as outdated otherwise. Away from the default position, fields that vary by the locale alone are set apart as *Same in every market*, and deleting a translation removes the position's values only. Drafts, sources and partial publishing are per position. See "Markets and other dimensions" in the README.
- `translate` and `deleteTranslation` abilities receive the position as a fourth argument (a content-dimensions `Coordinate`) when attributes vary by other dimensions; existing policies keep working.
- A searchable locale select, in place of the native select: by name, native name and code, with the locales that need work first.
- Unsaved-changes dots on locale tabs and in the select.
- Keyboard shortcuts for the next and previous locale (<kbd>Ctrl</kbd>/<kbd>⌘</kbd> + <kbd>Alt</kbd> + <kbd>↓</kbd>/<kbd>↑</kbd>).
- **Save and next** on the page and in modals (<kbd>Ctrl</kbd>/<kbd>⌘</kbd> + <kbd>Shift</kbd> + <kbd>S</kbd>): saves, then opens the next locale that needs work.
- **Copy from…** in a locale's actions: fills its fields from another locale, or another position, as unsaved changes, empty fields only or all.
- `LocaleProgress::$inherited`.

### Changed
- Requires `laravel-tipi/translations` ^0.6.1 and `laravel-tipi/content-dimensions` ^0.3.0 (before: Translations ^0.4.0).
- `LocaleNavigation::Select` is the searchable select.
- Tests: the shared table is content-dimensions' (`tipi.content-dimensions.shared`), the fixture translation table has a `coordinate` column, and a market dimension (`tests/Fixtures/Dimensions/MarketDimension`) with a `Bottle` model and resource whose label and story vary by locale and market.

### Upgrading from 0.3
1. Upgrade Translations to 0.6 as its changelog describes (from 0.4: "Upgrading from 0.4" of its 0.5.0 entry): the shared table moves to content-dimensions' configuration, translation tables rename `locale_code` to `coordinate`, the `translations` relation becomes `dimensionalValues`, and `php artisan translations:upgrade` converts stored translations.
2. Nothing changes in this package's configuration, resources or tables.
3. If you published this package's views, publish them again: the locale navigation, panels, attribute groups and segment rows changed, and the dimension bar is new.
4. Policies may add the position parameter (`?Coordinate $position = null`) to `translate` and `deleteTranslation`; nothing requires it.

## 0.3.0

Requires Translations 0.4 and Localization 0.3, whose tables are declared with [laravel-tipi/db-schema](https://github.com/laravel-tipi/db-schema) instead of published migrations. This package still has no configuration, migrations or tables of its own. See "Upgrading from 0.2" below.

### Added
- Partial publishing, opt-in: `TranslationEditor::partialPublishing(bool|Closure $condition = true)`, per record and attribute with a closure (`hasPartialPublishing()` reads it). A save publishes each translated plain text of an attribute it changes, at any depth, over what is published; documents (Markdown, rich text) are published once complete. Texts a save doesn't publish or clear are kept with their fingerprints; outdated texts readers don't see yet stay in the draft, which is kept only while some of the work isn't published. When the published translation has texts the source holds in another structure, the attribute is published only once complete. Off by default: nothing changes without it.
- A "Public API" section in the README; the editor engine, the content pipeline and the notification helpers of `TranslateAction` are marked `@internal`.
- A refused lock (Translations' `TranslationLockException`, from a stale surrounding SQLite transaction) is a recoverable failure: the save writes nothing, the editor keeps every unsaved text and its modal or page open, reports the exception and asks the translator to save again. **Mark as up to date** does the same.
- Browser tests in CI, in a dedicated Playwright job.
- Tests on MySQL 8.4, PostgreSQL 15 and 18, SQLite 3.37 and current SQLite, in CI, with tables generated by DB Schema; for every combination of Localization's storage drivers; with custom Localization and Translations models, tables and a second connection; for a model without translation states; and in a real application with `config:cache` and `route:cache`, where requests outside Filament panels load and query nothing of this package. Query-count tests for opening the editor, switching locales and saving. Tests for saves that race: another save committing while this one waits for the lock is a conflict when it overlaps (nothing written, the translator's texts kept) and is merged when it doesn't, in every storage and presentation; and for failed saves, which keep the form's unsaved state. Nothing is skipped.

### Changed
- Requires `laravel-tipi/translations` ^0.4.0 and `laravel-tipi/localization` ^0.3.0, and uses only their public API.
- The service provider is a Spatie `PackageServiceProvider`. View and translation namespaces and publish tags are unchanged (`tipi-filament-translations`, `tipi-filament-translations-views`, `tipi-filament-translations-translations`).
- The translation state actions of the editor (mark outdated or up to date, change status, delete translation) are authorized with Filament's `authorize()`, so a forged call is refused when mounted and when run, in addition to the editor's own check when it writes. Delete translation is hidden while there is nothing to delete, and unavailable without `deleteTranslation`.
- **Mark as up to date** records the current sources and clears the outdated mark in one transaction: when either write fails, neither is kept (before, the sources could be recorded while the locale stayed marked outdated).
- The editor resolves Localization's registry and contexts once, and the content context only when it is used.
- Without `HasTranslationStates`, the error for a field with several texts explains how to enable translation states (`tipi.translations.states.register_schema`).

### Fixed
- `TranslationStatusFilter` failed the table with a server error when the request carried a filter value that isn't a string (a forged request); such values are ignored, like unknown locales and statuses.

### Removed
- The internal `Support\ContentContext` service and its container binding (its two methods belong to the editor), and the unused internal `RecordEditor::copyReference()` and `useTheirs()` (the views set the state directly).
- MariaDB from the development scripts: Translations and Localization 0.4/0.3 support MySQL 8.4, PostgreSQL 15+ and SQLite 3.37+.

### Upgrading from 0.2
1. Upgrade Translations to 0.4 and Localization to 0.3 as their changelogs describe: their configuration moves to `config/tipi/translations.php` and `config/tipi/localization.php`, and their tables are generated with `php artisan schema:generate`.
2. Models with `HasTranslationStates` (needed for fields with several texts) need the states table: set `tipi.translations.states.register_schema` to `true` (and `shared.register_schema` for `HasSharedTableTranslations`), then `schema:generate` and `migrate`, or adopt existing tables as Translations' changelog describes.
3. A configured status enum moves from `translations.states.status_enum` to `tipi.translations.states.status_enum`.

## 0.2.0

A new package, built on `laravel-tipi/translations` 0.3 and `laravel-tipi/localization` 0.2:

- `TranslationEditor`: page, modal or slide-over presentation; comparison or locale-focused layout; tabs or select navigation; content context, locales and inactive locales. Panel defaults through `FilamentTranslationsPlugin`, resource overrides through the `Translatable` concern, action overrides through `TranslateAction::editor()`.
- Text-only translation: `translationForm()` declares the content; translators edit its text segments in textareas. Plain text, Markdown, rich text (HTML and TipTap JSON), repeaters and builders, with inline formatting as movable numbered tags, placeholder checks (`placeholders()`) and item identity by id (`itemKey()`). Every rebuilt value is read back and checked.
- A canonical source locale (`sourceLocale()`, the global default by default) decides what is translated; another language can be shown beside the target as reference.
- Partial translations of fields with several texts are saved as unpublished drafts (Translations' drafts) and published once complete, by a translator's save, and only if that shows readers no outdated text they don't see already: readers never see gaps, source text or newly outdated text. A draft the source completed is published on request ("Publish when saving"). The editor shows each draft apart from what readers see.
- Freshness per segment: source fingerprints recorded when texts are saved, separately for the published translation and the draft; a text is outdated when its source text changed since, until updated, confirmed ("Still correct") or the locale is marked up to date.
- Repeaters and builders that can change must declare an item id (`ItemId`); missing or duplicate ids make the field untranslatable with a reason. Only fixed lists match by position.
- `title` and `alt` texts, Markdown HTML blocks and declared custom block texts (`customBlocks()`) are translated; content that can't be translated safely is shown with its reason and counts as incomplete.
- Completeness measured against the source, segment by segment, derived when read, of what readers see: Complete, Incomplete, Not translated, Nothing to translate, plus Outdated and Has drafts. Drafts always save.
- Saves merge with concurrent changes to other locales, fields, segments and items inside `lockTranslationsForUpdate()`; overlapping changes, changed source texts and changed source structures are conflicts that save nothing, keep the translator's input and show what changed.
- `TranslateAction` and the `TranslateRecord` page.
- `TranslationsColumn` and `TranslationStatusFilter`, which filters by exactly the column's statuses: narrowed in SQL, decided per candidate in chunks.
- Locale-level authorization and translation state actions.
- Requires `laravel-tipi/translations` with `lockTranslationsForUpdate()`, drafts with their own sources, `ext-dom` and `league/commonmark`.
