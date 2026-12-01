<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tipi\Translations\Filament\Tests\Fixtures\Enums\ReviewStatus;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Wines\ListWines;
use Tipi\Translations\Filament\TranslationEditor;

/*
 | Requests a browser would never send: actions called directly, forged
 | component state and filter values. The server decides; the UI only
 | reflects its decisions.
 */

/**
 * Mount and run an action of a locale panel the way a forged client
 * would: raw Livewire calls, without the checks of Filament's test
 * helpers.
 *
 * @param  array<string, mixed>  $data
 */
function forgeLocaleAction(Testable $livewire, string $locale, string $action, array $data = []): Testable
{
    $livewire->call('mountAction', $action, [], ['schemaComponent' => 'form.tipi-translation-panel-'.$locale]);

    if ($data !== []) {
        $livewire->set('mountedActions.0.data', $data);
    }

    return $livewire->call('callMountedAction');
}

beforeEach(function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());
});

it('runs locale actions sent as raw requests when allowed', function (): void {
    $this->signIn();
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'ka' => ['name' => 'საფერავი']]);

    // The control for the refusals below: the same requests do reach the
    // actions.
    forgeLocaleAction(openEditor('page', $wine, 'ka')->livewire, 'ka', 'markOutdated');
    expect($wine->fresh()->isTranslationOutdated('ka'))->toBeTrue();

    forgeLocaleAction(openEditor('page', $wine->fresh(), 'ka')->livewire, 'ka', 'deleteTranslation');
    expect($wine->fresh()->hasTranslation('name', 'ka'))->toBeFalse();
});

it('refuses to delete a translation the policy protects, called directly', function (): void {
    $this->signIn();
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'de' => ['name' => 'Saperawi']]);

    $editor = openEditor('page', $wine, 'de');

    forgeLocaleAction($editor->livewire, 'de', 'deleteTranslation');

    expect($wine->fresh()->getTranslation('name', 'de'))->toBe('Saperawi');
});

it('refuses locale actions after the permission is revoked', function (string $action): void {
    $user = $this->signIn();
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'ka' => ['name' => 'საფერავი']]);

    if ($action === 'markCurrent') {
        $wine->markTranslationOutdated('ka');
    }

    $editor = openEditor('page', $wine->fresh(), 'ka');

    $user->forceFill(['translator_locales' => []])->save();

    forgeLocaleAction($editor->livewire, 'ka', $action);

    $wine = $wine->fresh();

    expect($wine->getTranslation('name', 'ka'))->toBe('საფერავი')
        ->and($wine->isTranslationOutdated('ka'))->toBe($action === 'markCurrent');
})->with(['deleteTranslation', 'markOutdated', 'markCurrent']);

it('sets workflow statuses of the configured enum only', function (): void {
    $this->useTranslations(['states.status_enum' => ReviewStatus::class]);
    $this->signIn();
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'ka' => ['name' => 'საფერავი']]);
    $editor = openEditor('page', $wine, 'ka');

    $editor->livewire
        ->callAction(TestAction::make('setWorkflowStatus')->schemaComponent('tipi-translation-panel-ka', schema: 'form'), ['status' => 'in_review'])
        ->assertHasNoFormErrors();

    expect($wine->fresh()->getTranslationState('ka')->status)->toBe(ReviewStatus::InReview);

    // A value outside the enum is a validation error, not a server error.
    $editor->livewire
        ->callAction(TestAction::make('setWorkflowStatus')->schemaComponent('tipi-translation-panel-ka', schema: 'form'), ['status' => 'published'])
        ->assertHasActionErrors(['status']);

    expect($wine->fresh()->getTranslationState('ka')->status)->toBe(ReviewStatus::InReview);
});

it('refuses workflow statuses after the permission is revoked', function (): void {
    $this->useTranslations(['states.status_enum' => ReviewStatus::class]);
    $user = $this->signIn();
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'ka' => ['name' => 'საფერავი']]);
    $editor = openEditor('page', $wine, 'ka');

    $user->forceFill(['translator_locales' => []])->save();

    forgeLocaleAction($editor->livewire, 'ka', 'setWorkflowStatus', ['status' => 'approved']);

    expect($wine->fresh()->getTranslationState('ka')?->status)->toBeNull();
});

it('keeps the reference and the target among the offered locales', function (): void {
    $this->signIn(['translator_locales' => ['ka']]);
    configureEditor(fn (TranslationEditor $e) => $e->page()->comparison());

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $editor = openEditor('page', $wine, 'ka');

    // Inactive and unknown locales aren't references; German isn't theirs.
    $editor->reference('fr');
    expect($editor->state('reference'))->toBe('en');

    $editor->reference('xx');
    expect($editor->state('reference'))->toBe('en');

    $editor->switchTo('de');
    expect($editor->state('locale'))->toBe('ka')
        ->and($editor->state('loaded'))->not->toHaveKey('de');
});

it('ignores forged filter values', function (mixed $locale, mixed $status): void {
    $this->signIn();
    $translated = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi'], 'ka' => ['name' => 'საფერავი']]);
    $untranslated = makeRecord(Wine::class, ['en' => ['name' => 'Rkatsiteli']]);

    Livewire::test(ListWines::class)
        ->set('tableFilters.translation_status', ['locale' => $locale, 'status' => $status])
        ->assertCanSeeTableRecords([$translated, $untranslated]);
})->with([
    'unknown locale' => ['xx', 'complete'],
    'source locale' => ['en', 'complete'],
    'inactive locale' => ['fr', 'missing'],
    'unknown status' => ['ka', 'hacked'],
    'array values' => [['ka'], ['complete']],
]);
