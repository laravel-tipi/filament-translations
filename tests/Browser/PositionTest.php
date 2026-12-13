<?php

declare(strict_types=1);

use Tipi\ContentDimensions\Coordinate;
use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\TranslationEditor;

/*
 * Editing attributes that vary by market, in a real browser.
 */

beforeEach(function (): void {
    $this->signIn();
});

function marketBottle(): Bottle
{
    $bottle = new Bottle;
    $bottle->setDimensionalValue('name', Coordinate::fromKey('locale:en'), 'Saperavi');
    $bottle->setDimensionalValue('label', Coordinate::fromKey('locale:en|market:default'), 'Dry red');
    $bottle->setDimensionalValue('label', Coordinate::fromKey('locale:ka|market:default'), 'მშრალი წითელი');
    $bottle->save();

    return $bottle->fresh();
}

function marketField(string $id): string
{
    return '[data-locale="ka"] [data-segment="'.Segment::keyOf($id).'"] textarea';
}

it('switches markets on the page, overrides an inherited value and saves it for the market', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page());
    $bottle = marketBottle();

    $page = visit('/admin/bottles/'.$bottle->getKey().'/translations?locale=ka')
        ->assertValue(marketField('label'), 'მშრალი წითელი')
        ->select('[data-dimension="market"] select', 'russia')
        ->wait(1)
        ->assertQueryStringHas('market', 'russia')
        ->assertSee('Not translated for Russia: readers get the Default translation.')
        ->assertSee('Same in every market')
        ->assertValue(marketField('label'), '')
        ->click('Override for Russia')
        ->wait(1)
        ->assertValue(marketField('label'), 'მშრალი წითელი')
        ->fill(marketField('label'), 'მშრალი წითელი (რუსეთი)')
        // Unsaved: switching asks first.
        ->select('[data-dimension="market"] select', 'eu')
        ->wait(1)
        ->assertSee('Save and switch')
        ->click('Save and switch')
        ->wait(1)
        ->assertQueryStringHas('market', 'eu')
        ->assertNoJavaScriptErrors();

    expect($bottle->fresh()->getDimensionalValue('label', Coordinate::fromKey('locale:ka|market:russia')))->toBe('მშრალი წითელი (რუსეთი)')
        ->and($bottle->fresh()->getDimensionalValue('label', Coordinate::fromKey('locale:ka|market:default')))->toBe('მშრალი წითელი');
});

it('switches markets in a modal', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->modal());
    $bottle = marketBottle();

    visit('/admin/bottles')
        ->click('Translate')
        ->wait(1)
        ->assertValue(marketField('label'), 'მშრალი წითელი')
        ->select('[data-dimension="market"] select', 'russia')
        ->wait(1)
        ->assertSee('Not translated for Russia')
        ->assertValue(marketField('label'), '')
        ->fill(marketField('label'), 'Сухое красное')
        ->press('Save translations')
        ->assertSee('Translations saved')
        ->assertNoJavaScriptErrors();

    expect($bottle->fresh()->getDimensionalValue('label', Coordinate::fromKey('locale:ka|market:russia')))->toBe('Сухое красное');
});
