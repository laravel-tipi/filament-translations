<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Gate;
use Tipi\ContentDimensions\Coordinate;
use Tipi\ContentDimensions\Facades\Dimensions;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\BottleResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Bottles\TranslateBottle;
use Tipi\Translations\Filament\TranslationEditor;

/*
 * Attributes that vary by locale and market (Bottle: the label and the
 * story; the name by locale alone). The editor edits at one position;
 * markets fall back to the default market (Germany to the EU first).
 */

beforeEach(function (): void {
    $this->signIn();
});

/**
 * A bottle with values by coordinate key: "locale:en|market:default" =>
 * attribute => value. The name varies by locale alone ("locale:en").
 *
 * @param  array<string, array<string, mixed>>  $values
 */
function bottle(array $values = []): Bottle
{
    $bottle = new Bottle;

    foreach ([
        'locale:en' => ['name' => 'Saperavi'],
        'locale:en|market:default' => ['label' => 'Dry red', 'story' => "Old vines.\n\nAged in qvevri."],
        ...$values,
    ] as $key => $attributes) {
        foreach ($attributes as $attribute => $value) {
            $bottle->setDimensionalValue($attribute, Coordinate::fromKey($key), $value);
        }
    }

    $bottle->save();

    return $bottle->fresh();
}

function at(Bottle $bottle, string $key, string $attribute): mixed
{
    return $bottle->fresh()->getDimensionalValue($attribute, Coordinate::fromKey($key));
}

it('edits at the default position by default, with a picker for each other dimension', function (): void {
    $bottle = bottle(['locale:ka|market:default' => ['label' => 'მშრალი წითელი']]);

    $editor = openEditor('page', $bottle, 'ka');
    $html = $editor->html();

    expect($editor->state('position'))->toBe(['market' => 'default'])
        ->and($editor->text('ka', 'label'))->toBe('მშრალი წითელი')
        ->and($html)->toContain('data-dimension="market"')
        ->and($html)->toContain('>Market<')
        ->and($html)->toContain('Russia')
        // Nothing is set apart at the default position.
        ->and($html)->not->toContain('Same in every market');
});

it('shows the source of the position, falling back across markets but never to another language', function (): void {
    $bottle = bottle([
        'locale:en|market:eu' => ['label' => 'Dry red wine'],
        'locale:de|market:default' => ['label' => 'Trockener Rotwein'],
    ]);

    $germany = new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'germany']);
    $russia = new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'russia']);

    expect($germany->position())->toBe(['market' => 'germany'])
        ->and($germany->content()->sourceValue('label'))->toBe('Dry red wine')
        ->and($russia->content()->sourceValue('label'))->toBe('Dry red')
        ->and($russia->content()->sourceValue('name'))->toBe('Saperavi')
        // German in Russia: nothing stored there, inherited from the default market.
        ->and($russia->storedTexts('de'))->each->toBeNull()
        ->and($russia->inherited('de', 'label')['from'])->toBe('Default')
        ->and($russia->inherited('de', 'label')['texts'])->toBe(['' => 'Trockener Rotwein'])
        ->and($russia->inherited('ka', 'label'))->toBeNull();
});

it('sets the fields that are the same in every market apart, and says what is inherited', function (): void {
    $bottle = bottle(['locale:ka|market:default' => ['label' => 'მშრალი წითელი']]);

    $editor = openEditor('page', $bottle, 'ka', ['market' => 'russia']);
    $html = $editor->html();

    expect($editor->state('position'))->toBe(['market' => 'russia'])
        ->and($editor->text('ka', 'label'))->toBeNull()
        ->and($html)->toContain('Same in every market')
        ->and($html)->toContain('Not translated for Russia: readers get the Default translation.')
        ->and($html)->toContain('Override for Russia')
        // The inherited text shows as the field's placeholder.
        ->and($html)->toContain('placeholder="მშრალი წითელი"')
        ->and($html)->toContain('Inherited');
});

it('saves at the position only, with drafts and sources of its own', function (string $presentation): void {
    configureEditor(fn (TranslationEditor $e) => $presentation === 'page' ? $e->page() : $e->modal());

    $bottle = bottle(['locale:ka|market:default' => ['label' => 'მშრალი წითელი']]);

    $editor = $presentation === 'page'
        ? openEditor('page', $bottle, 'ka', ['market' => 'russia'])
        : openModalAt($bottle, 'ka', ['market' => 'russia']);

    $editor->fill('ka', ['label' => 'Сухое красное', 'story/0' => 'Старые лозы.'])
        ->save()
        ->assertSaved();

    $bottle = $bottle->fresh();

    expect(at($bottle, 'locale:ka|market:russia', 'label'))->toBe('Сухое красное')
        ->and(at($bottle, 'locale:ka|market:default', 'label'))->toBe('მშრალი წითელი')
        // Half of the story: a draft of Russia's, nothing published.
        ->and(at($bottle, 'locale:ka|market:russia', 'story'))->toBeNull()
        ->and(Dimensions::within(['market' => 'russia'], fn () => $bottle->getTranslationDraft('story', 'ka')))->toStartWith('Старые лозы.')
        ->and($bottle->getTranslationDraft('story', 'ka'))->toBeNull()
        ->and(Dimensions::within(['market' => 'russia'], fn () => $bottle->getTranslationSource('label', 'ka')))->toHaveKey('');
})->with(['page', 'modal']);

it('counts inherited texts as translated, unless they were translated from another source text', function (): void {
    $bottle = bottle(['locale:ka|market:default' => ['label' => 'მშრალი წითელი']]);

    // Translated at the default market, with its sources.
    openEditor('page', $bottle, 'ka')->fill('ka', ['label' => 'მშრალი წითელი!'])->save()->assertSaved();

    $russia = fn (): RecordEditor => new RecordEditor(BottleResource::getTranslationEditor(), $bottle->fresh(), ['market' => 'russia']);

    expect($russia()->localeProgress('ka')->translated)->toBe(1)
        ->and($russia()->localeProgress('ka')->inherited)->toBe(1)
        ->and($russia()->localeProgress('ka')->stale)->toBe(0)
        ->and($russia()->localeProgress('ka')->summary())->toContain('1 of them is inherited');

    // The English label differs in Russia: the Georgian one is from another source.
    $fresh = $bottle->fresh();
    $fresh->setDimensionalValue('label', ['locale' => 'en', 'market' => 'russia'], 'Dry red, Russian edition');
    $fresh->save();

    $progress = $russia()->localeProgress('ka');

    expect($progress->translated)->toBe(0)
        ->and($progress->stale)->toBe(1)
        ->and($progress->isOutdated())->toBeTrue()
        ->and($russia()->inherited('ka', 'label')['stale'])->toBe(['' => true]);
});

it('tells inherited texts without recorded sources apart by the source where they are stored', function (): void {
    // Stored directly: no sources recorded.
    $bottle = bottle([
        'locale:ka|market:default' => ['label' => 'მშრალი წითელი'],
        'locale:en|market:russia' => ['label' => 'Dry red, imported'],
    ]);

    $russia = new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'russia']);
    $eu = new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'eu']);

    expect($russia->inherited('ka', 'label')['stale'])->toBe(['' => true])
        ->and($russia->localeProgress('ka')->translated)->toBe(0)
        ->and($eu->inherited('ka', 'label')['stale'])->toBe([])
        ->and($eu->localeProgress('ka')->translated)->toBe(1);
});

it('gives a value back to what it inherits when it is cleared', function (): void {
    $bottle = bottle([
        'locale:ka|market:default' => ['label' => 'მშრალი წითელი'],
        'locale:ka|market:russia' => ['label' => 'Сухое красное'],
    ]);

    $editor = openEditor('page', $bottle, 'ka', ['market' => 'russia']);

    expect($editor->html())->toContain('Reset to inherited');

    $editor->fill('ka', ['label' => null])->save()->assertSaved();

    expect(at($bottle, 'locale:ka|market:russia', 'label'))->toBeNull()
        ->and(at($bottle, 'locale:ka|market:default', 'label'))->toBe('მშრალი წითელი');
});

it('switches the position on the page by opening its URL', function (): void {
    $bottle = bottle();

    $editor = openEditor('page', $bottle, 'ka');
    $editor->set('position.market', 'russia');

    $editor->livewire->assertRedirect(TranslateBottle::getUrl(['record' => $bottle, 'locale' => 'ka', 'reference' => 'en', 'market' => 'russia']));
});

it('asks what to do with unsaved changes before switching', function (string $choice): void {
    $bottle = bottle();

    $editor = openEditor('page', $bottle, 'ka');
    $editor->fill('ka', ['label' => 'მშრალი წითელი'])->set('position.market', 'russia');

    $editor->livewire->assertNoRedirect();

    expect($editor->state('pending_position'))->toBe(['market' => 'russia'])
        ->and($editor->state('position'))->toBe(['market' => 'default'])
        ->and($editor->html())->toContain('Save and switch');

    $editor->set('position_choice', $choice);

    expect($editor->state('pending_position'))->toBeNull()
        ->and(at($bottle, 'locale:ka|market:default', 'label'))->toBe($choice === 'save' ? 'მშრალი წითელი' : null);

    $choice === 'cancel'
        ? $editor->livewire->assertNoRedirect()
        : $editor->livewire->assertRedirect(TranslateBottle::getUrl(['record' => $bottle, 'locale' => 'ka', 'reference' => 'en', 'market' => 'russia']));

    if ($choice === 'cancel') {
        expect($editor->text('ka', 'label'))->toBe('მშრალი წითელი');
    }
})->with(['save', 'discard', 'cancel']);

it('opens the modal again at the new position', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->modal());

    $bottle = bottle(['locale:ka|market:russia' => ['label' => 'Сухое красное']]);

    $editor = openEditor('modal', $bottle, 'ka');

    expect($editor->text('ka', 'label'))->toBeNull();

    $editor->set('position.market', 'russia');

    expect($editor->livewire->get('mountedActions.0.arguments.position'))->toBe(['market' => 'russia'])
        ->and($editor->state('position'))->toBe(['market' => 'russia'])
        ->and($editor->state('locale'))->toBe('ka')
        ->and($editor->text('ka', 'label'))->toBe('Сухое красное');

    // Saving and switching back.
    $editor->fill('ka', ['label' => 'Сухое красное!'])->set('position.market', 'default')->set('position_choice', 'save');

    expect(at($bottle, 'locale:ka|market:russia', 'label'))->toBe('Сухое красное!')
        ->and($editor->state('position'))->toBe(['market' => 'default']);
});

it('offers only the positions the user can translate at, and passes the position to the policy', function (): void {
    $this->signIn(['can_edit' => false]);
    $bottle = bottle();

    $editor = new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'russia']);

    expect($editor->position())->toBe(['market' => 'default'])
        ->and($editor->positionOptions('market'))->toBe(['default' => 'Default', 'eu' => 'European Union', 'germany' => 'Germany']);

    $seen = [];
    Gate::after(function ($user, string $ability, $result, array $arguments) use (&$seen): void {
        if ($ability === 'translate') {
            $seen[] = $arguments[2] ?? null;
        }
    });

    (new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'eu']))->canTranslate('ka');

    expect($seen)->not->toBeEmpty()
        ->and($seen[0])->toBeInstanceOf(Coordinate::class)
        ->and($seen[0]->key())->toBe('market:eu');
});

it('opens at the default position for values it doesn’t offer', function (): void {
    $bottle = bottle();

    configureEditor(fn (TranslationEditor $e) => $e->dimensionValues('market', ['default' => 'Everywhere', 'russia' => 'Russia']));

    expect((new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'usa']))->position())->toBe(['market' => 'default'])
        ->and((new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'germany']))->position())->toBe(['market' => 'default'])
        ->and((new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'russia']))->positionLabel(['market' => 'default']))->toBe('Everywhere');

    configureEditor(fn (TranslationEditor $e) => $e->defaultPosition(['market' => 'eu']));

    $editor = new RecordEditor(BottleResource::getTranslationEditor(), $bottle);

    expect($editor->position())->toBe(['market' => 'eu'])
        ->and($editor->isDefaultPosition())->toBeTrue()
        ->and($editor->positionQuery())->toBe([]);
});

it('deletes only what varies by the position away from the default', function (): void {
    $bottle = bottle([
        'locale:ka' => ['name' => 'საფერავი'],
        'locale:ka|market:default' => ['label' => 'მშრალი წითელი'],
        'locale:ka|market:russia' => ['label' => 'Сухое красное'],
    ]);

    (new RecordEditor(BottleResource::getTranslationEditor(), $bottle, ['market' => 'russia']))->deleteTranslation('ka');

    expect(at($bottle, 'locale:ka|market:russia', 'label'))->toBeNull()
        ->and(at($bottle, 'locale:ka|market:default', 'label'))->toBe('მშრალი წითელი')
        ->and(at($bottle, 'locale:ka', 'name'))->toBe('საფერავი');
});

it('edits models without other dimensions as before', function (): void {
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $editor = openEditor('page', $wine, 'ka');

    expect($editor->state('position'))->toBe([])
        ->and($editor->html())->not->toContain('data-dimension=');
});
