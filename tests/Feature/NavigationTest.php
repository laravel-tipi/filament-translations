<?php

declare(strict_types=1);

use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\TranslationEditor;

/*
 * Switching locales: the searchable select, unsaved marks, and "Save and
 * next". Targets of the source English: ka, de, ar.
 */

beforeEach(function (): void {
    $this->signIn();
});

/*
 | Modals render the same components; Livewire tests render only pages.
 */

it('offers every target in a searchable list, those that need work first', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeSelect());

    $wine = makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi'],
        'de' => ['name' => 'Saperawi'],
    ]);

    $html = openEditor('page', $wine, 'ka')->html();

    expect($html)->toContain('fi-tipi-tr-nav-select')
        ->and($html)->toContain('role="listbox"')
        ->and($html)->toContain('Search languages…')
        ->and($html)->not->toContain('<option')
        // Native names and codes are searched too.
        ->and($html)->toContain('ქართული')
        ->and($html)->toContain('georgian ქართული ka');

    // Georgian and Arabic need work; German is done.
    $needsWork = strpos($html, 'Needs work');
    $done = strpos($html, 'Done');

    expect($needsWork)->toBeLessThan($done)
        ->and(strpos($html, 'data-option="ar"'))->toBeLessThan($done)
        ->and(strpos($html, 'data-option="de"'))->toBeGreaterThan($done);
});

it('marks locales with unsaved changes', function (Closure $configure): void {
    configureEditor($configure);

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    $editor = openEditor('page', $wine, 'ka');

    expect($editor->html())->not->toContain('data-unsaved=');

    $editor->fill('ka', ['name' => 'საფერავი'])->switchTo('de');

    expect($editor->html())->toContain('data-unsaved="ka"')
        ->and($editor->html())->not->toContain('data-unsaved="de"');

    $editor->save()->assertSaved();

    expect($editor->html())->not->toContain('data-unsaved=');
})->with([
    'tabs' => fn (TranslationEditor $e) => $e->page()->localeTabs(),
    'select' => fn (TranslationEditor $e) => $e->page()->localeSelect(),
]);

it('saves, then opens the next locale that needs work', function (string $presentation, Closure $configure): void {
    configureEditor($configure);

    $wine = makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi'],
        'de' => ['name' => 'Saperawi'],
    ]);

    $editor = openEditor($presentation, $wine, 'ka')
        ->fill('ka', ['name' => 'საფერავი'])
        ->saveAndNext()
        ->assertSaved()
        ->assertStillOpen();

    // German is done: Arabic is next.
    expect($wine->fresh()->getTranslation('name', 'ka'))->toBe('საფერავი')
        ->and($editor->state('locale'))->toBe('ar')
        ->and($editor->state('loaded'))->toHaveKey('ar')
        ->and($editor->state('translations.ar'))->toHaveKey(Segment::keyOf('name'));

    $editor->fill('ar', ['name' => 'سابيرافي'])->saveAndNext()->assertSaved();

    // Nothing else needs work: the editor stays.
    expect($wine->fresh()->getTranslation('name', 'ar'))->toBe('سابيرافي')
        ->and($editor->state('locale'))->toBe('ar');

    $editor->livewire->assertNotified('Every other language is done.');
})->with(editorCombinations());

it('stays on the locale when saving fails', function (string $presentation): void {
    configureEditor(fn (TranslationEditor $e) => $presentation === 'page' ? $e->page() : $e->modal());

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi', 'description' => '<p><b>Dry</b> red.</p>']]);

    $editor = openEditor($presentation, $wine, 'ka')
        ->fill('ka', ['description/0~0' => 'მშრალი'])
        ->saveAndNext()
        ->assertErrors(['ka' => ['description/0~0']]);

    expect($editor->state('locale'))->toBe('ka');
})->with(['page', 'modal']);

it('finds the next locale that needs work after the given one, wrapping around', function (): void {
    $wine = makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi'],
        'ka' => ['name' => 'საფერავი'],
    ]);

    $editor = new RecordEditor(WineResource::getTranslationEditor(), $wine);

    expect($editor->locales()->keys()->all())->toBe(['ka', 'de', 'ar'])
        ->and($editor->nextLocale('ka'))->toBe('de')
        ->and($editor->nextLocale('de'))->toBe('ar')
        ->and($editor->nextLocale('ar'))->toBe('de')
        ->and($editor->nextLocale(null))->toBe('de');
});

it('offers Save and next only with several locales', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->locales(['en', 'ka']));

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    expect(openEditor('page', $wine, 'ka')->html())->not->toContain('Save and next');

    configureEditor(fn (TranslationEditor $e) => $e->page());

    expect(openEditor('page', $wine, 'ka')->html())->toContain('Save and next');
});
