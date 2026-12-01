<?php

declare(strict_types=1);

use Livewire\Livewire;
use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Tables\Filters\TranslationStatusFilter;
use Tipi\Translations\Filament\Tests\Fixtures\Models\CustomLocale;
use Tipi\Translations\Filament\Tests\Fixtures\Models\CustomLocaleContext;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Wines\ListWines;
use Tipi\Translations\Filament\TranslationEditor;

/*
 | The editor, the column and the filter with every combination of
 | Localization's storage drivers, and with custom Localization models on
 | another connection. The package reads locales and contexts only
 | through Localization's registry and contexts, so all behave alike.
 */

dataset('localization', [
    'config locales, config contexts' => ['config', 'config', Locale::class, LocaleContext::class],
    'config locales, database contexts' => ['config', 'database', Locale::class, LocaleContext::class],
    'database locales, config contexts' => ['database', 'config', Locale::class, LocaleContext::class],
    'database locales, database contexts' => ['database', 'database', Locale::class, LocaleContext::class],
    'database drivers, custom models on another connection' => ['database', 'database', CustomLocale::class, CustomLocaleContext::class],
]);

it('edits, saves and reports translations', function (string $locales, string $contexts, string $localeModel, string $contextModel): void {
    $this->useLocalization($locales, $contexts, $localeModel, $contextModel);
    $this->signIn();
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi', 'tasting' => 'Dry.']]);
    $other = makeRecord(Wine::class, ['en' => ['name' => 'Rkatsiteli']]);

    $editor = openEditor('page', $wine, 'ka');

    // The content context's ("web") active locales, without the source.
    expect($editor->html())
        ->toContain('tipi-translation-tab-ka')
        ->toContain('tipi-translation-tab-de')
        ->toContain('tipi-translation-tab-ar')
        ->not->toContain('tipi-translation-tab-fr')
        ->not->toContain('tipi-translation-tab-en');

    $editor->fill('ka', ['name' => 'საფერავი', 'tasting/0' => 'მშრალი.'])->save()->assertSaved();

    expect(readerSees($wine, 'name'))->toBe('საფერავი')
        ->and(readerSees($wine, 'tasting'))->toBe("მშრალი.\n");

    // Fallback as readers of the content context see it.
    expect((new RecordEditor(WineResource::getTranslationEditor(), $wine->fresh()))->fallbackLocale('name', 'de')?->code)->toBe('en');

    Livewire::test(ListWines::class)
        ->filterTable(TranslationStatusFilter::getDefaultName(), ['locale' => 'ka', 'status' => TranslationStatusFilter::COMPLETE])
        ->assertCanSeeTableRecords([$wine])
        ->assertCanNotSeeTableRecords([$other]);
})->with('localization');

it('offers inactive locales for drafting with database locales', function (string $localeModel, string $contextModel): void {
    $this->useLocalization('database', 'database', $localeModel, $contextModel);
    $this->signIn();
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs()->inactiveLocales());

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    openEditor('page', $wine, 'fr')->fill('fr', ['name' => 'Saperavi rouge'])->save()->assertSaved();

    expect($wine->fresh()->getTranslation('name', 'fr'))->toBe('Saperavi rouge');
})->with([
    'package models' => [Locale::class, LocaleContext::class],
    'custom models' => [CustomLocale::class, CustomLocaleContext::class],
]);
