<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\TranslationEditor;

/*
 * Machine-translation suggestions (unsaved, marked), and glossary
 * warnings (never blocking).
 */

beforeEach(function (): void {
    $this->signIn();
    $this->calls = [];
});

function mtWine(): Wine
{
    return makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi', 'description' => '<p>A <strong>dry red</strong> from Kakheti.</p><p>Aged in qvevri.</p>'],
        'de' => ['name' => 'Saperawi', 'description' => '<p>Ein <strong>trockener Roter</strong> aus Kachetien.</p><p></p>'],
        'ka' => ['name' => 'საფერავი'],
    ]);
}

/**
 * A provider that records its calls and "translates" by uppercasing.
 */
function recordingProvider(object $test): Closure
{
    return function (array $texts, string $from, string $to) use ($test): array {
        $test->calls[] = [$texts, $from, $to];

        return array_map(fn (string $text): string => '['.$to.'] '.$text, $texts);
    };
}

it('suggests one row from the source, with its tags, as an unsaved change', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->machineTranslation(recordingProvider($this)));
    $wine = mtWine();

    $editor = openEditor('page', $wine, 'ka');

    expect($editor->html())->toContain('data-suggest');

    $editor->set('suggest', 'ka|'.Segment::keyOf('description/0~0').'|1');

    expect($this->calls)->toBe([[['A <b1>dry red</b1> from Kakheti.'], 'en', 'ka']])
        ->and($editor->text('ka', 'description/0~0'))->toBe('[ka] A <b1>dry red</b1> from Kakheti.')
        ->and($editor->state('suggest'))->toBeNull()
        ->and($editor->html())->toContain('Suggested')
        // Nothing is saved.
        ->and($wine->fresh()->getTranslation('description', 'ka'))->toBeNull();

    $editor->livewire->assertNotified('1 suggestion: review it, then save.');

    // Edited: no longer marked.
    $editor->fill('ka', ['description/0~0' => 'მშრალი <b1>წითელი</b1>.']);

    expect($editor->html())->not->toContain('>Suggested<');
});

it('suggests every empty field, from the reference shown beside, in one call per language', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->comparison()->machineTranslation(recordingProvider($this)));
    $wine = mtWine();

    $editor = openEditor('page', $wine, 'ka')->reference('de');

    $editor->livewire->callAction(TestAction::make('suggestEmpty')->schemaComponent('tipi-translation-panel-ka', schema: 'form'));

    // German where it has a text, English where it hasn't; the name is translated already.
    expect($this->calls)->toBe([
        [['Ein <b1>trockener Roter</b1> aus Kachetien.'], 'de', 'ka'],
        [['Aged in qvevri.'], 'en', 'ka'],
    ])
        ->and($editor->text('ka', 'name'))->toBe('საფერავი')
        ->and($editor->text('ka', 'description/1~0'))->toBe('[ka] Aged in qvevri.');

    $editor->livewire->assertNotified('2 suggestions: review them, then save.');

    // Saving keeps the texts and forgets the marks.
    $editor->fill('ka', ['description/0~0' => '<b1>მშრალი</b1>.'])->save()->assertSaved();

    expect($editor->state('suggested'))->toBe([])
        ->and($wine->fresh()->getTranslation('description', 'ka'))->toBe('<p><strong>მშრალი</strong>.</p><p>[ka] Aged in qvevri.</p>');
});

it('changes nothing when the provider fails', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->machineTranslation(fn () => throw new RuntimeException('timeout')));
    $wine = mtWine();

    $editor = openEditor('page', $wine, 'ka')->set('suggest', 'ka|'.Segment::keyOf('description/0~0').'|1');

    expect($editor->text('ka', 'description/0~0'))->toBeNull();

    $editor->livewire->assertNotified('Machine translation failed: nothing was changed. Try again later.');
});

it('offers suggestions only with a provider, in locales the user can translate', function (): void {
    $wine = mtWine();

    expect(openEditor('page', $wine, 'ka')->html())->not->toContain('data-suggest');

    configureEditor(fn (TranslationEditor $e) => $e->page()->machineTranslation(recordingProvider($this)));
    $this->signIn(['translator_locales' => ['de']]);

    $editor = openEditor('page', $wine, 'de')->set('suggest', 'ka|'.Segment::keyOf('description/0~0').'|1');

    expect($this->calls)->toBe([]);
});

it('warns when a translation doesn’t render glossary terms, without blocking', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->glossary(fn (Model $record, string $from, string $to): array => $to === 'ka' ? [
        'Kakheti' => ['კახეთი'],
        'qvevri' => false,
        'Saperavi' => ['საფერავი'],
    ] : []));
    $wine = mtWine();

    $editor = openEditor('page', $wine, 'ka')
        ->fill('ka', ['description/0~0' => '<b1>მშრალი წითელი</b1> კახეთში.', 'description/1~0' => 'დავარგებული ქვევრში.']);

    $html = $editor->html();

    // "კახეთში" (in Kakheti) isn't "კახეთი": a warning, as glossaries can't know grammar.
    expect($html)->toContain('Glossary: “Kakheti” should be translated as “კახეთი”.')
        ->and($html)->toContain('Glossary: “qvevri” should be kept as it is.')
        ->and($html)->not->toContain('“Saperavi”')
        ->and($html)->toMatch('/data-filter-option="glossary"[^>]*>\s*Glossary\s*<span class="fi-tipi-tr-filter-count">2</');

    $editor->save()->assertSaved();

    expect($wine->fresh()->getTranslation('description', 'ka'))->not->toBeNull()
        ->and(openEditor('page', $wine, 'de')->html())->not->toContain('Glossary: ');
});
