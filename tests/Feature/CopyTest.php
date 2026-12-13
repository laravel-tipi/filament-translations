<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\AuthorizationException;
use Tipi\ContentDimensions\Coordinate;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\Tests\Support\Editor;

/*
 * "Copy from…": a locale's fields filled from another locale, or another
 * position, as unsaved changes.
 */

beforeEach(function (): void {
    $this->signIn();
});

function copyInto(Editor $editor, string $locale, array $data): Editor
{
    $editor->livewire->callAction(TestAction::make('copyFrom')->schemaComponent('tipi-translation-panel-'.$locale, schema: 'form'), $data);

    return $editor;
}

it('fills the empty fields from another locale, as unsaved changes', function (): void {
    $wine = makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi', 'description' => '<p>Dry red.</p><p>Ages well.</p>'],
        'de' => ['name' => 'Saperawi', 'description' => '<p>Trocken.</p><p>Lagerfähig.</p>'],
        'ka' => ['name' => 'საფერავი'],
    ]);

    $editor = copyInto(openEditor('page', $wine, 'ka'), 'ka', ['from' => 'de', 'fill' => 'empty']);

    $editor->livewire->assertHasNoActionErrors()->assertNotified('2 texts copied: review them, then save.');

    expect($editor->text('ka', 'name'))->toBe('საფერავი')
        ->and($editor->text('ka', 'description/0~0'))->toBe('Trocken.')
        ->and($editor->text('ka', 'description/1~0'))->toBe('Lagerfähig.')
        // Nothing is saved yet.
        ->and($wine->fresh()->getTranslation('description', 'ka'))->toBeNull();

    $editor->save()->assertSaved();

    expect($wine->fresh()->getTranslation('description', 'ka'))->toBe('<p>Trocken.</p><p>Lagerfähig.</p>');
});

it('replaces every field when asked, and says when there is nothing to copy', function (): void {
    $wine = makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi'],
        'de' => ['name' => 'Saperawi'],
        'ka' => ['name' => 'საფერავი'],
    ]);

    $editor = copyInto(openEditor('page', $wine, 'ka'), 'ka', ['from' => 'de', 'fill' => 'all']);

    expect($editor->text('ka', 'name'))->toBe('Saperawi');

    copyInto($editor, 'ka', ['from' => 'ar', 'fill' => 'all'])->livewire->assertNotified('Nothing to copy');
});

it('copies from another market, what its readers get', function (): void {
    $bottle = new Bottle;

    foreach ([
        'locale:en' => ['name' => 'Saperavi'],
        'locale:en|market:default' => ['label' => 'Dry red'],
        'locale:ka|market:default' => ['label' => 'მშრალი წითელი'],
        'locale:ka|market:eu' => ['label' => 'მშრალი წითელი (EU)'],
    ] as $key => $attributes) {
        foreach ($attributes as $attribute => $value) {
            $bottle->setDimensionalValue($attribute, Coordinate::fromKey($key), $value);
        }
    }

    $bottle->save();

    // Russia's Georgian like Germany's, which falls back to the EU's.
    $editor = copyInto(openEditor('page', $bottle->fresh(), 'ka', ['market' => 'russia']), 'ka', [
        'from' => 'ka',
        'position' => ['market' => 'germany'],
        'fill' => 'empty',
    ]);

    expect($editor->text('ka', 'label'))->toBe('მშრალი წითელი (EU)');

    // The same language at the same position: nothing to copy.
    copyInto($editor, 'ka', ['from' => 'ka', 'position' => ['market' => 'russia'], 'fill' => 'all'])
        ->livewire->assertNotified('Nothing to copy');

    // Another language at another position.
    copyInto($editor, 'ka', ['from' => 'en', 'position' => ['market' => 'germany'], 'fill' => 'all']);

    expect($editor->text('ka', 'label'))->toBe('Dry red')
        ->and($bottle->fresh()->getDimensionalValue('label', Coordinate::fromKey('locale:ka|market:russia')))->toBeNull();
});

it('never copies into a locale the user can’t translate', function (): void {
    $this->signIn(['translator_locales' => ['de']]);

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'ka' => ['name' => 'საფერავი']]);
    $editor = new RecordEditor(WineResource::getTranslationEditor(), $wine);

    expect(fn () => $editor->copyFrom(Schema::make(), 'ka', 'en'))->toThrow(AuthorizationException::class);
});
