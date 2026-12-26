<?php

declare(strict_types=1);

use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\TranslationEditor;

/*
 * The searchable locale select and "Save and next", in a real browser.
 * Targets of the source English: ka, de, ar.
 */

beforeEach(function (): void {
    $this->signIn();
});

/**
 * A segment's textarea in a locale's panel (panels stay once loaded).
 */
function switcherSegment(string $locale, string $id): string
{
    return '[data-locale="'.$locale.'"] [data-segment="'.Segment::keyOf($id).'"] textarea';
}

it('finds a locale by its native name and opens it with the keyboard', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeSelect());
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    $page = visit('/admin/wines/'.$wine->getKey().'/translations?locale=ka')
        ->click('.fi-tipi-tr-nav-select-button')
        ->assertVisible('.fi-tipi-tr-nav-select-search')
        ->type('.fi-tipi-tr-nav-select-search', 'العربية')
        ->wait(0.2)
        ->assertVisible('[data-option="ar"]')
        ->assertMissing('[data-option="de"]')
        ->keys('.fi-tipi-tr-nav-select-search', 'Enter')
        ->wait(1)
        ->assertQueryStringHas('locale', 'ar')
        ->assertVisible(switcherSegment('ar', 'name'));

    // Nothing matches: says so.
    $page->click('.fi-tipi-tr-nav-select-button')
        ->type('.fi-tipi-tr-nav-select-search', 'klingon')
        ->wait(0.2)
        ->assertSee('No language matches.')
        ->keys('.fi-tipi-tr-nav-select-search', 'Escape')
        ->assertMissing('.fi-tipi-tr-nav-select-search')
        ->assertNoJavaScriptErrors();
});

it('marks unsaved locales, moves with the keyboard, and saves and goes to the next', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'de' => ['name' => 'Saperawi']]);

    $page = visit('/admin/wines/'.$wine->getKey().'/translations?locale=ka')
        ->fill(switcherSegment('ka', 'name'), 'საფერავი')
        // Ctrl + Alt + ↓: the next locale.
        ->keys(switcherSegment('ka', 'name'), 'Control+Alt+ArrowDown')
        ->wait(1)
        ->assertQueryStringHas('locale', 'de')
        ->assertPresent('[data-unsaved="ka"]')
        ->keys(switcherSegment('de', 'name'), 'Control+Alt+ArrowUp')
        ->wait(1)
        ->assertQueryStringHas('locale', 'ka')
        ->press('Save and next')
        ->assertSee('Translations saved')
        ->wait(1)
        // German is done: Arabic.
        ->assertQueryStringHas('locale', 'ar')
        ->assertNotPresent('[data-unsaved]')
        ->assertNoJavaScriptErrors();

    expect($wine->fresh()->getTranslation('name', 'ka'))->toBe('საფერავი');
});

it('saves and goes to the next in a modal', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->modal()->localeTabs());
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    visit('/admin/wines')
        ->click('Translate')
        ->wait(1)
        ->fill(switcherSegment('ka', 'name'), 'საფერავი')
        ->press('Save and next')
        ->assertSee('Translations saved')
        ->wait(1)
        ->assertVisible(switcherSegment('de', 'name'))
        ->assertNoJavaScriptErrors();

    expect($wine->fresh()->getTranslation('name', 'ka'))->toBe('საფერავი');
});

it('keeps the active panel in place when switching locales', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->comparison());
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    $top = 'document.querySelector(".fi-tipi-tr-panel:not([hidden])").getBoundingClientRect().top + window.scrollY';
    $page = visit('/admin/wines/'.$wine->getKey().'/translations?locale=ka');
    $first = $page->script($top);

    foreach (['de', 'ar', 'ka'] as $locale) {
        $page->click('[wire\\:key="tipi-translation-tab-'.$locale.'"]')
            ->wait(1)
            ->assertQueryStringHas('locale', $locale);

        expect($page->script($top))->toBe($first);
    }

    $page->assertNoJavaScriptErrors();
});
