<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Exceptions\TranslationLockException;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Tests\Fixtures\LockInterceptor;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Grape;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Region;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\TranslationEditor;
use Tipi\Translations\Models\TranslationState;

/*
 | Saves that fail or race: a lock Translations refuses, another save that
 | wins the lock while this one waits for it, and a failure inside "Mark as
 | up to date". Nothing is written halfway, nobody's text is overwritten
 | unseen, and the translator's unsaved texts stay in the form.
 */

dataset('presentations', ['page', 'modal']);

beforeEach(function (): void {
    $this->signIn();
});

/**
 * The description: rich text (table storage), Markdown (JSON storage) or
 * plain text (shared storage), with its segment id.
 *
 * @return array{0: string, 1: string}
 */
function description(string $model): array
{
    return match ($model) {
        Wine::class => ['<p>Text</p>', 'description/0~0'],
        Grape::class => ['Text', 'description/0'],
        default => ['Text', 'description'],
    };
}

/**
 * Who saves the same record meanwhile: a fresh copy, through the model.
 */
function saveMeanwhile(Model $record, string $locale, array $values): void
{
    $other = $record::query()->findOrFail($record->getKey());

    foreach ($values as $attribute => $value) {
        $other->setTranslation($attribute, $locale, $value);
    }

    $other->save();
}

it('keeps the texts and writes nothing when the lock is refused, then saves again', function (string $model, string $resource, string $presentation): void {
    configureEditor(fn (TranslationEditor $e) => $presentation === 'page' ? $e->page()->localeTabs() : $e->modal()->localeTabs());

    $record = makeRecord($model, ['en' => ['name' => 'Name', 'description' => 'Text']]);
    $editor = openEditor($presentation, $record, 'ka')
        ->fill('ka', ['name' => 'სახელი'])
        ->switchTo('de')
        ->fill('de', ['name' => 'Name DE']);

    $loaded = $editor->state('loaded');

    LockInterceptor::next(fn (Model $locked) => throw new TranslationLockException($locked::class, $locked->getKey()));

    $editor->save();

    Notification::assertNotified(__('tipi-filament-translations::editor.notifications.locked_title'));

    expect($record->fresh()->getTranslatedLocales())->toBe(['en'])
        // Every unsaved text, in every opened locale, is still there.
        ->and($editor->text('ka', 'name'))->toBe('სახელი')
        ->and($editor->text('de', 'name'))->toBe('Name DE')
        ->and($editor->state('loaded'))->toBe($loaded);

    $editor->assertStillOpen()->save()->assertSaved();

    expect($record->fresh()->getTranslation('name', 'ka'))->toBe('სახელი')
        ->and($record->fresh()->getTranslation('name', 'de'))->toBe('Name DE');
})->with(storages())->with('presentations');

it('refuses to overwrite a text another save wrote while this one waited for the lock', function (string $model, string $resource, string $presentation): void {
    configureEditor(fn (TranslationEditor $e) => $presentation === 'page' ? $e->page()->localeTabs() : $e->modal()->localeTabs());

    [$text, $id] = description($model);
    $record = makeRecord($model, ['en' => ['name' => 'Name', 'description' => $text]]);
    $editor = openEditor($presentation, $record, 'ka')->fill('ka', ['name' => 'ჩემი', $id => 'ჩემი ტექსტი']);

    // The other save wins the lock: it commits just before this one gets it.
    LockInterceptor::next(fn (Model $locked) => saveMeanwhile($locked, 'ka', ['name' => 'მათი']));

    $editor->save();

    Notification::assertNotified(__('tipi-filament-translations::editor.notifications.conflict_title'));

    $record = $record->fresh();

    expect($record->getTranslation('name', 'ka'))->toBe('მათი')
        // All or nothing: the description that didn't conflict waits too.
        ->and($record->getTranslation('description', 'ka'))->toBeNull()
        ->and($editor->text('ka', 'name'))->toBe('ჩემი')
        ->and($editor->text('ka', $id))->toBe('ჩემი ტექსტი')
        ->and(array_values($editor->conflicts('ka')['segments'])[0])->toBe(['reason' => 'changed', 'theirs' => 'მათი']);

    // Having seen theirs, saving again is the translator's decision.
    $editor->assertStillOpen()->save()->assertSaved();

    expect($record->fresh()->getTranslation('name', 'ka'))->toBe('ჩემი');
})->with(storages())->with('presentations');

it('merges what another save wrote while this one waited for the lock, when nothing overlaps', function (string $model): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());

    $record = makeRecord($model, ['en' => ['name' => 'Name', 'description' => description($model)[0]]]);
    $editor = openEditor('page', $record, 'ka')->fill('ka', ['name' => 'სახელი']);

    LockInterceptor::next(function (Model $locked): void {
        saveMeanwhile($locked, 'ka', ['description' => 'მათი ტექსტი']);
        saveMeanwhile($locked, 'de', ['name' => 'Name DE']);
    });

    $editor->save()->assertSaved();

    $record = $record->fresh();

    expect($record->getTranslation('name', 'ka'))->toBe('სახელი')
        ->and($record->getTranslation('description', 'ka'))->toBe('მათი ტექსტი')
        ->and($record->getTranslation('name', 'de'))->toBe('Name DE');
})->with([
    'table storage' => [Wine::class],
    'json storage' => [Grape::class],
    'shared storage' => [Region::class],
]);

it('keeps the texts when the record was deleted meanwhile, and when the save fails', function (string $presentation): void {
    configureEditor(fn (TranslationEditor $e) => $presentation === 'page' ? $e->page()->localeTabs() : $e->modal()->localeTabs());

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $editor = openEditor($presentation, $wine, 'ka')->fill('ka', ['name' => 'საფერავი']);

    // A failure the editor doesn't handle (a full disk): the request fails
    // and the browser keeps the component as it was.
    LockInterceptor::next(fn () => throw new RuntimeException('Disk full'));
    expect(fn () => $editor->save())->toThrow(RuntimeException::class, 'Disk full');
    expect($editor->text('ka', 'name'))->toBe('საფერავი');

    LockInterceptor::next(fn (Model $locked) => $locked::query()->whereKey($locked->getKey())->delete());
    $editor->save();

    Notification::assertNotified(__('tipi-filament-translations::editor.notifications.deleted_record'));
    expect($editor->text('ka', 'name'))->toBe('საფერავი');
})->with('presentations');

describe('Mark as up to date', function (): void {
    /**
     * A wine whose Georgian description was translated, then marked
     * outdated after its source text changed.
     */
    function outdatedWine(): Wine
    {
        configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());

        $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi', 'description' => '<p>Dry.</p><p>Red.</p>']]);
        openEditor('page', $wine, 'ka')->fill('ka', ['description/0~0' => 'მშრალი.', 'description/1~0' => 'წითელი.'])->save()->assertSaved();

        $wine = $wine->fresh();
        $wine->setTranslation('description', 'en', '<p>Very dry.</p><p>Red.</p>')->save();
        $wine->fresh()->markTranslationOutdated('ka');

        return $wine->fresh();
    }

    it('rolls back the sources when clearing the outdated mark fails', function (): void {
        $wine = outdatedWine();
        $sources = $wine->getTranslationSource('description', 'ka');

        TranslationState::saving(function (TranslationState $state): void {
            if ($state->isDirty('outdated_at') && $state->outdated_at === null) {
                throw new RuntimeException('Disk full');
            }
        });

        try {
            expect(fn () => (new RecordEditor(WineResource::getTranslationEditor(), $wine))->markCurrent('ka'))
                ->toThrow(RuntimeException::class, 'Disk full');
        } finally {
            TranslationState::flushEventListeners();
        }

        $wine = $wine->fresh();

        expect($wine->getTranslationSource('description', 'ka'))->toBe($sources)
            ->and($wine->isTranslationOutdated('ka'))->toBeTrue();

        // Without the failure, both change.
        (new RecordEditor(WineResource::getTranslationEditor(), $wine))->markCurrent('ka');

        $wine = $wine->fresh();

        expect($wine->getTranslationSource('description', 'ka'))->not->toBe($sources)
            ->and($wine->isTranslationOutdated('ka'))->toBeFalse();
    });

    it('rolls back the outdated mark when recording the sources fails', function (): void {
        $wine = outdatedWine();
        $sources = $wine->getTranslationSource('description', 'ka');

        TranslationState::saving(function (TranslationState $state): void {
            if ($state->isDirty('sources')) {
                throw new RuntimeException('Disk full');
            }
        });

        try {
            expect(fn () => (new RecordEditor(WineResource::getTranslationEditor(), $wine))->markCurrent('ka'))
                ->toThrow(RuntimeException::class, 'Disk full');
        } finally {
            TranslationState::flushEventListeners();
        }

        expect($wine->fresh()->getTranslationSource('description', 'ka'))->toBe($sources)
            ->and($wine->fresh()->isTranslationOutdated('ka'))->toBeTrue();
    });

    it('tells the translator when the lock is refused, and changes nothing', function (): void {
        $wine = outdatedWine();
        $sources = $wine->getTranslationSource('description', 'ka');

        $editor = openEditor('page', $wine, 'ka');

        LockInterceptor::next(fn (Model $locked) => throw new TranslationLockException($locked::class, $locked->getKey()));

        $editor->livewire->callAction(TestAction::make('markCurrent')->schemaComponent('tipi-translation-panel-ka', schema: 'form'));

        Notification::assertNotified(__('tipi-filament-translations::editor.notifications.locked_title'));

        expect($wine->fresh()->getTranslationSource('description', 'ka'))->toBe($sources)
            ->and($wine->fresh()->isTranslationOutdated('ka'))->toBeTrue();
    });
});
