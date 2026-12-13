<?php

declare(strict_types=1);

use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\TranslationEditor;

beforeEach(function (): void {
    $this->signIn();
});

function filteredRow(string $locale, string $id): string
{
    return '[data-locale="'.$locale.'"] [data-segment="'.Segment::keyOf($id).'"]';
}

it('hides the rows a filter leaves out, and remembers the filter across locales', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());
    $wine = makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi', 'description' => '<p>Dry red.</p>'],
        'ka' => ['name' => 'საფერავი'],
    ]);

    $page = visit('/admin/wines/'.$wine->getKey().'/translations?locale=ka')
        ->assertVisible(filteredRow('ka', 'name'))
        ->click('[data-locale="ka"] [data-filter-option="missing"]')
        ->assertMissing(filteredRow('ka', 'name'))
        ->assertVisible(filteredRow('ka', 'description/0~0'))
        ->click('[data-locale="ka"] [data-filter-option="all"]')
        ->assertVisible(filteredRow('ka', 'name'))
        ->click('[data-locale="ka"] [data-filter-option="needs-work"]')
        ->assertMissing(filteredRow('ka', 'name'));

    $page->script("[...document.querySelectorAll('.fi-tipi-tr-nav .fi-tabs-item')].find(tab => tab.textContent.includes('German')).click()");
    $page->wait(1)->assertAttribute('[data-locale="de"]', 'data-filter', 'needs-work');
    $page->script("[...document.querySelectorAll('.fi-tipi-tr-nav .fi-tabs-item')].find(tab => tab.textContent.includes('Georgian')).click()");

    $page->wait(1)
        ->assertMissing(filteredRow('ka', 'name'))
        ->assertVisible(filteredRow('ka', 'description/0~0'))
        ->assertNoJavaScriptErrors();
});

it('counts characters as the translator types, as validation counts them', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    // German names have at most 20 characters.
    $page = visit('/admin/wines/'.$wine->getKey().'/translations?locale=de')
        ->assertSeeIn('[data-locale="de"] .fi-tipi-tr-length', '0 / 20')
        ->fill(filteredRow('de', 'name').' textarea', '  Ein sehr langer Weinname  ')
        ->assertSeeIn('[data-locale="de"] .fi-tipi-tr-length', '24 / 20')
        ->assertSeeIn('[data-locale="de"] .fi-tipi-tr-length', 'Too long by 4');

    $page->press('Save translations')->assertSee('This text can have at most 20 characters.');
});
