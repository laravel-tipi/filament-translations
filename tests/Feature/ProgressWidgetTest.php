<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tipi\ContentDimensions\Coordinate;
use Tipi\Translations\Filament\Support\ProgressReport;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\BottleResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\Widgets\TranslationProgressWidget;

/*
 * The dashboard widget and translations:progress: records complete and
 * outdated per resource and locale, cached.
 */

beforeEach(function (): void {
    $this->signIn();
    Cache::flush();
});

it('counts complete and outdated records per resource and locale, linking to the filtered table', function (): void {
    makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'ka' => ['name' => 'საფერავი'], 'de' => ['name' => 'Saperawi']]);
    makeRecord(Wine::class, ['en' => ['name' => 'Kisi'], 'ka' => ['name' => 'ქისი']]);
    Wine::query()->first()->markTranslationOutdated('de');

    $html = Livewire::test(TranslationProgressWidget::class, ['resources' => [WineResource::class]])->html();

    expect($html)->toMatch('/data-locale="ka">\s*(?:(?!<\/td>).)*?<a[^>]*>\s*2\/2/s')
        ->and($html)->toMatch('/data-locale="de">\s*(?:(?!<\/td>).)*?<a[^>]*>\s*0\/2/s')
        ->and($html)->toContain('1 outdated')
        ->and($html)->toContain(e(WineResource::getUrl('index', ['filters' => ['translation_status' => ['locale' => 'ka', 'status' => 'complete']]])));
});

it('shows each user the locales they may translate', function (): void {
    makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $this->signIn(['translator_locales' => ['de']]);

    $html = Livewire::test(TranslationProgressWidget::class, ['resources' => [WineResource::class]])->html();

    expect($html)->toContain('data-locale="de"')
        ->and($html)->not->toContain('data-locale="ka"');
});

it('counts at the position picked', function (): void {
    $bottle = new Bottle;
    $bottle->setDimensionalValue('label', Coordinate::fromKey('locale:en|market:default'), 'Dry red');
    $bottle->setDimensionalValue('label', Coordinate::fromKey('locale:en|market:russia'), 'Dry red, imported');
    $bottle->setDimensionalValue('label', Coordinate::fromKey('locale:ka|market:default'), 'მშრალი');
    $bottle->save();

    $widget = Livewire::test(TranslationProgressWidget::class, ['resources' => [BottleResource::class]]);

    expect($widget->html())->toMatch('/data-locale="ka">\s*(?:(?!<\/td>).)*?<a[^>]*>\s*1\/1/s')
        ->and($widget->html())->toContain('data-dimension-picker');

    // In Russia, the Georgian label was translated from another English.
    $widget->set('position.market', 'russia');

    expect($widget->html())->toMatch('/data-locale="ka">\s*(?:(?!<\/td>).)*?<a[^>]*>\s*0\/1/s')
        ->and($widget->html())->toContain('1 outdated');
});

it('caches the counts until refreshed', function (): void {
    makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    $widget = Livewire::test(TranslationProgressWidget::class, ['resources' => [WineResource::class]]);

    expect($widget->html())->toMatch('/data-locale="ka">\s*(?:(?!<\/td>).)*?<a[^>]*>\s*0\/1/s');

    Wine::query()->first()->setTranslation('name', 'ka', 'საფერავი')->save();

    expect($widget->call('$refresh')->html())->toMatch('/data-locale="ka">\s*(?:(?!<\/td>).)*?<a[^>]*>\s*0\/1/s')
        ->and($widget->call('refresh')->html())->toMatch('/data-locale="ka">\s*(?:(?!<\/td>).)*?<a[^>]*>\s*1\/1/s');
});

it('prints the counts, and stores them for the widget with --warm', function (): void {
    makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'ka' => ['name' => 'საფერავი']]);

    $this->artisan('translations:progress', ['--resource' => [WineResource::class]])
        ->expectsOutputToContain('1 records')
        ->assertSuccessful();

    expect(Cache::has(ProgressReport::cacheKey(WineResource::class, [])))->toBeFalse();

    $this->artisan('translations:progress', ['--resource' => [WineResource::class], '--warm' => true])
        ->expectsOutputToContain('Stored for the dashboard widget.')
        ->assertSuccessful();

    expect(Cache::get(ProgressReport::cacheKey(WineResource::class, []))['locales']['ka'])->toBe(['complete' => 1, 'outdated' => 0]);
});
