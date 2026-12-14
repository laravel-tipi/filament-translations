<?php

declare(strict_types=1);

use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Enums\ReviewStatus;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\TranslationEditor;

beforeEach(function (): void {
    $this->useTranslations(['states.status_enum' => ReviewStatus::class]);
});

function reviewRow(string $id): string
{
    return '[data-locale="ka"] [data-segment="'.Segment::keyOf($id).'"]';
}

it('shows reviewers what changed, and approves it', function (): void {
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs()->requireReview());

    $this->signIn(['name' => 'Ana Translator']);
    $wine = makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi', 'description' => '<p>Dry red.</p>'],
        'ka' => ['name' => 'საფერავი'],
    ]);
    (new RecordEditor(WineResource::getTranslationEditor(), $wine))->importTexts('ka', [Segment::keyOf('name') => 'საფერავი რეზერვი']);

    $this->signIn(['name' => 'Nino Reviewer', 'can_review' => true]);

    $page = visit('/admin/wines/'.$wine->getKey().'/translations?locale=ka')
        ->assertSeeIn('[data-locale="ka"] [data-review] .fi-badge', 'Draft')
        ->assertSeeIn(reviewRow('name').' .fi-tipi-tr-diff ins', 'რეზერვი')
        ->click('[data-locale="ka"] [data-filter-option="changes"]')
        ->assertVisible(reviewRow('name'))
        ->assertMissing(reviewRow('description/0~0'));

    $page->click('[data-locale="ka"] .fi-tipi-tr-heading-actions .fi-icon-btn')
        ->wait(0.5)
        ->click('[data-locale="ka"] .fi-dropdown-list-item:has-text("Approve")');
    $page->wait(0.5)->assertSee('Approve Georgian');
    $page->script("[...document.querySelectorAll('.fi-modal-window button[type=\"submit\"]')].pop().click()");

    $page->wait(1)
        ->assertSee('Georgian approved and published')
        ->assertSeeIn('[data-locale="ka"] [data-review] .fi-badge', 'Approved')
        ->assertMissing(reviewRow('name').' .fi-tipi-tr-diff')
        ->assertNoJavaScriptErrors();

    expect($wine->fresh()->getTranslation('name', 'ka'))->toBe('საფერავი რეზერვი');
});
