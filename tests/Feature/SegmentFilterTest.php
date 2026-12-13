<?php

declare(strict_types=1);

use Livewire\Livewire;
use Tipi\ContentDimensions\Coordinate;
use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\BottleResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Bottles\ListBottles;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Bottles\TranslateBottle;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\TranslationEditor;

/*
 * Segment filters in the editor, and positions (markets) in tables.
 */

beforeEach(function (): void {
    $this->signIn();
});

/**
 * @param  array<string, array<string, mixed>>  $values  coordinate key => attribute => value
 */
function filterBottle(array $values): Bottle
{
    $bottle = new Bottle;

    foreach ($values as $key => $attributes) {
        foreach ($attributes as $attribute => $value) {
            $bottle->setDimensionalValue($attribute, Coordinate::fromKey($key), $value);
        }
    }

    $bottle->save();

    return $bottle->fresh();
}

it('tells each segment’s status and counts them for the filters', function (): void {
    $wine = makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi', 'description' => '<p>Dry red.</p><p>Ages well.</p>'],
        'ka' => ['name' => 'საფერავი'],
    ]);

    // Translated from another source text: outdated.
    $wine->setTranslationSource('name', 'ka', ['' => 'old'])->save();

    $editor = openEditor('page', $wine->fresh(), 'ka');
    $html = $editor->html();
    $record = new RecordEditor(WineResource::getTranslationEditor(), $wine->fresh());
    $segments = $record->segments('ka');

    expect($record->segmentStatus('ka', $segments[Segment::keyOf('name')]))->toBe('outdated')
        ->and($record->segmentStatus('ka', $segments[Segment::keyOf('description/0~0')]))->toBe('missing')
        ->and($html)->toContain('data-status="outdated"')
        ->and($html)->toContain('data-filter-option="needs-work"')
        ->and($html)->toMatch('/data-filter-option="all"[^>]*>\s*All\s*<span class="fi-tipi-tr-filter-count">3</')
        ->and($html)->toMatch('/data-filter-option="missing"[^>]*>\s*Missing\s*<span class="fi-tipi-tr-filter-count">2</')
        ->and($html)->toMatch('/data-filter-option="outdated"[^>]*>\s*Outdated\s*<span class="fi-tipi-tr-filter-count">1</')
        ->and($html)->toMatch('/data-filter-option="errors"[^>]*>\s*Errors\s*<span class="fi-tipi-tr-filter-count">0</');
});

it('counts rows with errors, and never lets a filter hide them', function (): void {
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi', 'description' => '<p><b>Dry</b> red.</p>'], 'ka' => ['name' => 'საფერავი']]);

    $editor = openEditor('page', $wine, 'ka')->fill('ka', ['description/0~0' => 'მშრალი'])->save();

    expect($editor->html())->toMatch('/data-filter-option="errors"[^>]*>\s*Errors\s*<span class="fi-tipi-tr-filter-count">1</')
        ->and($editor->html())->toContain('data-errors="1"');
});

it('tells inherited segments apart at a position', function (): void {
    $bottle = filterBottle([
        'locale:en' => ['name' => 'Saperavi'],
        'locale:en|market:default' => ['label' => 'Dry red'],
        'locale:en|market:russia' => ['story' => 'Imported.'],
        'locale:ka|market:default' => ['label' => 'მშრალი', 'story' => 'ძველი.'],
    ]);

    $russia = new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'russia']);
    $segments = $russia->segments('ka');

    expect($russia->segmentStatus('ka', $segments[Segment::keyOf('label')]))->toBe('inherited')
        ->and($russia->segmentStatus('ka', $segments[Segment::keyOf('name')]))->toBe('missing')
        ->and(RecordEditor::needsWork('inherited'))->toBeFalse()
        ->and(RecordEditor::needsWork('inherited-outdated'))->toBeTrue();
});

it('filters the table at a position, and the column follows it', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page());

    // Georgian everywhere by inheritance, but Russia's English differs.
    $everywhere = filterBottle([
        'locale:en|market:default' => ['label' => 'Dry red'],
        'locale:ka|market:default' => ['label' => 'მშრალი'],
    ]);
    $russian = filterBottle([
        'locale:en|market:default' => ['label' => 'Dry red'],
        'locale:en|market:russia' => ['label' => 'Dry red, imported'],
        'locale:ka|market:default' => ['label' => 'მშრალი'],
    ]);

    $filter = fn (array $data) => Livewire::test(ListBottles::class)->filterTable('translation_status', $data);

    $filter(['locale' => 'ka', 'status' => 'complete'])
        ->assertCanSeeTableRecords([$everywhere, $russian]);

    $table = $filter(['locale' => 'ka', 'status' => 'complete', 'position' => ['market' => 'russia']])
        ->assertCanSeeTableRecords([$everywhere])
        ->assertCanNotSeeTableRecords([$russian]);

    // The badges open the editor at the filter's market.
    expect($table->html())->toContain(e(TranslateBottle::getUrl(['record' => $everywhere, 'locale' => 'ka', 'market' => 'russia'])));

    $filter(['locale' => 'ka', 'status' => 'outdated', 'position' => ['market' => 'russia']])
        ->assertCanSeeTableRecords([$russian])
        ->assertCanNotSeeTableRecords([$everywhere]);

    // A market that isn't offered: the default.
    $filter(['locale' => 'ka', 'status' => 'complete', 'position' => ['market' => 'mars']])
        ->assertCanSeeTableRecords([$everywhere, $russian]);
});

it('gives plain texts a length hint with the field’s limit, or the source’s length', function (): void {
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi', 'description' => '<p>Dry red.</p>']]);

    $html = openEditor('page', $wine, 'de')->html();

    // German names have at most 20 characters; rich texts have no hint.
    expect($html)->toContain("length + ' / ' + 20")
        ->and(substr_count($html, 'fi-tipi-tr-length"'))->toBe(1);

    configureEditor(fn (TranslationEditor $e) => $e->lengthHints(false));

    expect(openEditor('page', $wine, 'de')->html())->not->toContain('fi-tipi-tr-length');
});
