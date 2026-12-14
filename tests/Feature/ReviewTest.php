<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Tipi\ContentDimensions\Coordinate;
use Tipi\Translations\Filament\Content\Segment;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Enums\ReviewStatus;
use Tipi\Translations\Filament\Events\TranslationApproved;
use Tipi\Translations\Filament\Events\TranslationChangesRequested;
use Tipi\Translations\Filament\Events\TranslationSubmitted;
use Tipi\Translations\Filament\Tests\Fixtures\Enums\ReviewStatus as ApplicationStatus;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Grape;
use Tipi\Translations\Filament\Tests\Fixtures\Models\User;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\BottleResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\GrapeResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\Tests\Support\Editor;
use Tipi\Translations\Filament\TranslationEditor;
use Tipi\Translations\Filament\Workflow\Models\TranslationAssignment;
use Tipi\Translations\Filament\Workflow\Models\TranslationReview;
use Tipi\Translations\Filament\Workflow\TranslationWorkflow;

/*
 * Review (TranslationEditor::requireReview()): saves are drafts, and a
 * reviewer publishes them for the whole locale.
 */

beforeEach(function (): void {
    $this->useTranslations(['states.status_enum' => ReviewStatus::class]);
    $this->signIn();

    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->requireReview());
});

function reviewStep(Editor $editor, string $action, string $locale, array $data = []): Editor
{
    $editor->livewire->callAction(TestAction::make($action)->schemaComponent('tipi-translation-panel-'.$locale, schema: 'form'), $data);

    return $editor;
}

function reviewedWine(): Wine
{
    return makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi', 'description' => '<p>Dry red.</p><p>Ages well.</p>'],
        'ka' => ['name' => 'საფერავი'],
    ]);
}

function wineEditor(Wine $wine): RecordEditor
{
    return new RecordEditor(WineResource::getTranslationEditor(), $wine->fresh());
}

function status(Wine|Bottle $record, string $locale = 'ka'): mixed
{
    return $record->fresh()->getTranslationState($locale)?->status;
}

it('saves drafts: readers keep the published translation until it is approved', function (): void {
    $wine = reviewedWine();

    openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი'])->save()->assertSaved();

    expect(readerSees($wine, 'name'))->toBe('საფერავი')
        ->and($wine->fresh()->getTranslationDraft('name', 'ka'))->toBe('საფერავი რეზერვი')
        ->and(status($wine))->toBe(ReviewStatus::Draft);
});

it('forgets a draft that has the published text, and discards one that is cleared', function (): void {
    $wine = reviewedWine();
    $editor = openEditor('page', $wine, 'ka');

    $editor->fill('ka', ['description/0~0' => 'მშრალი წითელი.'])->save()->assertSaved();

    expect($wine->fresh()->getTranslationDraft('description', 'ka'))->not->toBeNull();

    // Cleared: the draft goes, nothing published changes.
    $editor->fill('ka', ['description/0~0' => null])->save()->assertSaved();

    expect($wine->fresh()->getTranslationDraft('description', 'ka'))->toBeNull()
        ->and(readerSees($wine, 'name'))->toBe('საფერავი');

    // Back to the published text: no draft.
    $editor->fill('ka', ['name' => 'საფერავი ახალი'])->save()->fill('ka', ['name' => 'საფერავი'])->save()->assertSaved();

    expect($wine->fresh()->getTranslationDraft('name', 'ka'))->toBeNull()
        ->and(readerSees($wine, 'name'))->toBe('საფერავი');
});

it('submits for review, and notifies the reviewers', function (): void {
    Event::fake([TranslationSubmitted::class]);

    $reviewer = User::query()->create(['name' => 'Nino Reviewer', 'email' => 'nino@example.com', 'password' => 'secret', 'can_review' => true]);
    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->requireReview()->reviewers(fn (): array => [$reviewer]));

    $wine = reviewedWine();
    $editor = openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი'])->save();

    reviewStep($editor, 'submitForReview', 'ka', ['comment' => 'Ready, please check.'])->livewire->assertHasNoActionErrors();

    expect(status($wine))->toBe(ReviewStatus::InReview)
        ->and(TranslationReview::query()->sole()->only(['locale_code', 'event', 'comment']))->toBe(['locale_code' => 'ka', 'event' => 'submitted', 'comment' => 'Ready, please check.'])
        ->and($reviewer->notifications()->count())->toBe(1)
        ->and($reviewer->notifications()->sole()->data['title'])->toBe('Editor submitted Georgian of “saperavi” for review');

    Event::assertDispatched(TranslationSubmitted::class, fn (TranslationSubmitted $event): bool => $event->locale === 'ka' && $event->comment === 'Ready, please check.');

    // Nothing more to submit while it is in review.
    expect(wineEditor($wine)->canSubmitForReview('ka'))->toBeFalse();
});

it('approves: publishes the drafts, ends the assignments and notifies the translator', function (): void {
    Event::fake([TranslationApproved::class]);

    $translator = $this->signIn(['name' => 'Ana Translator']);
    $wine = reviewedWine();
    $editor = openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი', 'description/0~0' => 'მშრალი წითელი.', 'description/1~0' => 'კარგად ძველდება.'])->save();
    reviewStep($editor, 'submitForReview', 'ka');

    TranslationAssignment::query()->create(['translatable_type' => $wine->getMorphClass(), 'translatable_id' => $wine->getKey(), 'locale_code' => 'ka', 'assignee_id' => (string) $translator->getKey()]);

    // A translator can't approve.
    expect(wineEditor($wine)->canApprove('ka'))->toBeFalse()
        ->and(fn () => wineEditor($wine)->approve('ka'))->toThrow(AuthorizationException::class);

    $this->signIn(['name' => 'Nino Reviewer', 'can_review' => true]);
    $editor = openEditor('page', $wine, 'ka');

    $editor->livewire->assertSeeHtml('data-review="in_review"')->assertSee('Ana Translator submitted it');

    reviewStep($editor, 'approveTranslation', 'ka', ['comment' => 'Lovely.'])->livewire
        ->assertHasNoActionErrors()
        ->assertNotified('Georgian approved and published');

    $wine = $wine->fresh();

    expect(readerSees($wine, 'name'))->toBe('საფერავი რეზერვი')
        ->and($wine->getTranslation('description', 'ka'))->toBe('<p>მშრალი წითელი.</p><p>კარგად ძველდება.</p>')
        ->and($wine->getTranslationDrafts('ka'))->toBe([])
        ->and(status($wine))->toBe(ReviewStatus::Approved)
        ->and(TranslationAssignment::query()->count())->toBe(0)
        ->and(TranslationReview::query()->latest('id')->first()->only(['event', 'comment']))->toBe(['event' => 'approved', 'comment' => 'Lovely.'])
        ->and($translator->notifications()->sole()->data['title'])->toBe('Nino Reviewer approved Georgian of “saperavi”');

    Event::assertDispatched(TranslationApproved::class);

    // The next change is a draft again.
    $this->actingAs($translator);
    openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი 2024'])->save();

    expect(status($wine))->toBe(ReviewStatus::Draft)
        ->and(readerSees($wine, 'name'))->toBe('საფერავი რეზერვი');
});

it('keeps drafts that may not be published yet, and says which', function (): void {
    $wine = reviewedWine();
    // One of the description's two texts.
    openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი', 'description/0~0' => 'მშრალი წითელი.'])->save();

    $this->signIn(['can_review' => true]);

    reviewStep(openEditor('page', $wine, 'ka'), 'approveTranslation', 'ka')->livewire
        ->assertNotified('Georgian approved and published');

    $wine = $wine->fresh();

    expect(readerSees($wine, 'name'))->toBe('საფერავი რეზერვი')
        ->and($wine->getTranslation('description', 'ka'))->toBeNull()
        ->and($wine->getTranslationDraft('description', 'ka'))->toBe('<p>მშრალი წითელი.</p><p></p>')
        ->and(status($wine))->toBe(ReviewStatus::Approved);

    expect(wineEditor($wine)->approve('ka'))->toBe(['published' => [], 'kept' => ['Description']]);
});

it('publishes what may be published, when publishing partially', function (): void {
    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->requireReview()->partialPublishing());

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi', 'notes' => [['id' => 'a', 'note' => 'Cherry'], ['id' => 'b', 'note' => 'Plum']]]]);
    openEditor('page', $wine, 'ka')->fill('ka', ['notes/a/note' => 'ალუბალი'])->save()->assertSaved();

    // The draft waits for review, though it could be published partially.
    expect($wine->fresh()->getTranslation('notes', 'ka'))->toBeNull();

    $this->signIn(['can_review' => true]);

    expect(wineEditor($wine)->approve('ka'))->toBe(['published' => ['Notes'], 'kept' => []])
        ->and($wine->fresh()->getTranslation('notes', 'ka'))->toBe([['id' => 'a', 'note' => 'ალუბალი'], ['id' => 'b', 'note' => null]]);
});

it('requests changes with a comment the translator sees', function (): void {
    Event::fake([TranslationChangesRequested::class]);

    $translator = $this->signIn(['name' => 'Ana Translator']);
    $wine = reviewedWine();
    $editor = openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი'])->save();
    reviewStep($editor, 'submitForReview', 'ka');

    $this->signIn(['name' => 'Nino Reviewer', 'can_review' => true]);
    $editor = openEditor('page', $wine, 'ka');

    reviewStep($editor, 'requestChanges', 'ka', ['comment' => null])->livewire->assertHasActionErrors(['comment' => 'required']);
    reviewStep($editor, 'requestChanges', 'ka', ['comment' => 'Use the reserve’s full name.'])->livewire->assertHasNoActionErrors();

    expect(status($wine))->toBe(ReviewStatus::ChangesRequested)
        ->and(readerSees($wine, 'name'))->toBe('საფერავი')
        ->and($translator->notifications()->sole()->data['body'])->toBe('Use the reserve’s full name.');

    Event::assertDispatched(TranslationChangesRequested::class);

    $this->actingAs($translator);

    openEditor('page', $wine, 'ka')->livewire
        ->assertSeeHtml('data-review="changes_requested"')
        ->assertSee('Use the reserve’s full name.');

    // Saving keeps "changes requested"; submitting again puts it in review.
    $editor = openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი სარეზერვო'])->save();

    expect(status($wine))->toBe(ReviewStatus::ChangesRequested);

    reviewStep($editor, 'submitForReview', 'ka');

    expect(status($wine))->toBe(ReviewStatus::InReview);
});

it('approves only what was saved', function (): void {
    $wine = reviewedWine();
    openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი'])->save();

    $this->signIn(['can_review' => true]);
    $editor = openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი (unsaved)']);

    reviewStep($editor, 'approveTranslation', 'ka')->livewire->assertNotified('Save your changes first: review covers what is saved.');

    expect(readerSees($wine, 'name'))->toBe('საფერავი')
        ->and(status($wine))->toBe(ReviewStatus::Draft);
});

it('shows reviewers what changed, and filters the changed texts', function (): void {
    $wine = reviewedWine();
    openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი', 'description/0~0' => 'მშრალი.'])->save();

    $this->signIn(['can_review' => true]);

    openEditor('page', $wine, 'ka')->livewire
        ->assertSeeHtml('<div class="fi-tipi-tr-diff" lang="ka" dir="ltr">საფერავი<ins> რეზერვი</ins></div>')
        ->assertSee('Not published yet')
        ->assertSeeHtml('data-filter-option="changes"');

    expect(substr_count(openEditor('page', $wine, 'ka')->livewire->html(), 'data-changed="1"'))->toBe(2);
});

it('publishes the drafts of every market', function (): void {
    $bottle = new Bottle;

    foreach ([
        'locale:en' => ['name' => 'Saperavi'],
        'locale:en|market:default' => ['label' => 'Dry red'],
    ] as $key => $attributes) {
        foreach ($attributes as $attribute => $value) {
            $bottle->setDimensionalValue($attribute, Coordinate::fromKey($key), $value);
        }
    }

    $bottle->save();

    $config = BottleResource::getTranslationEditor();
    (new RecordEditor($config, $bottle->fresh()))->importTexts('ka', [Segment::keyOf('name') => 'საფერავი', Segment::keyOf('label') => 'მშრალი წითელი']);
    (new RecordEditor($config, $bottle->fresh(), ['market' => 'russia']))->importTexts('ka', [Segment::keyOf('label') => 'მშრალი წითელი (რუსეთი)']);

    $bottle = $bottle->fresh();

    expect($bottle->getTranslation('name', 'ka'))->toBeNull()
        ->and((new RecordEditor($config, $bottle))->draftPositions('ka'))->toBe(['' => ['market' => 'default'], 'market:russia' => ['market' => 'russia']]);

    $this->signIn(['can_review' => true]);

    expect((new RecordEditor($config, $bottle))->approve('ka'))->toBe(['published' => ['Name', 'Label', 'Label (Russia)'], 'kept' => []]);

    $bottle = $bottle->fresh();

    expect($bottle->getDimensionalValue('label', Coordinate::fromKey('locale:ka|market:default')))->toBe('მშრალი წითელი')
        ->and($bottle->getDimensionalValue('label', Coordinate::fromKey('locale:ka|market:russia')))->toBe('მშრალი წითელი (რუსეთი)')
        ->and($bottle->getTranslation('name', 'ka'))->toBe('საფერავი')
        ->and(status($bottle))->toBe(ReviewStatus::Approved);
});

it('turns imports into drafts', function (): void {
    $wine = reviewedWine();

    expect(wineEditor($wine)->importTexts('ka', [Segment::keyOf('name') => 'საფერავი რეზერვი']))->toBeTrue()
        ->and(readerSees($wine, 'name'))->toBe('საფერავი')
        ->and($wine->fresh()->getTranslationDraft('name', 'ka'))->toBe('საფერავი რეზერვი');
});

it('is off without a reviewTranslation ability', function (): void {
    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->requireReview());

    $grape = makeRecord(Grape::class, ['en' => ['name' => 'Saperavi']]);

    expect((new RecordEditor(GrapeResource::getTranslationEditor(), $grape))->requiresReview())->toBeFalse();

    openEditor('page', $grape, 'ka')->fill('ka', ['name' => 'საფერავი'])->save()->assertSaved();

    expect(readerSees($grape, 'name'))->toBe('საფერავი');
});

it('maps the application’s own status enum', function (): void {
    $this->useTranslations(['states.status_enum' => ApplicationStatus::class]);
    $this->signIn();

    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->requireReview()->reviewStatuses(
        inReview: ApplicationStatus::InReview,
        approved: ApplicationStatus::Approved,
        draft: ApplicationStatus::Drafting,
    ));

    $wine = reviewedWine();
    $editor = openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი'])->save();

    expect(status($wine))->toBe(ApplicationStatus::Drafting);

    reviewStep($editor, 'submitForReview', 'ka');
    $this->signIn(['can_review' => true]);

    // Without "changes requested", back to drafting.
    wineEditor($wine)->requestChanges('ka', 'Again, please.');

    expect(status($wine))->toBe(ApplicationStatus::Drafting);
});

it('says what review needs', function (): void {
    $this->useTranslations([]);
    $this->signIn();

    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->requireReview());

    expect(fn () => wineEditor(reviewedWine())->requiresReview())
        ->toThrow(InvalidArgumentException::class, 'Review needs a status enum');

    $this->useTranslations(['states.status_enum' => ApplicationStatus::class]);
    $this->signIn();
    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->requireReview());

    expect(fn () => wineEditor(reviewedWine())->requiresReview())
        ->toThrow(InvalidArgumentException::class, 'Map the cases of ['.ApplicationStatus::class.'] that review sets');
});

it('keeps no history without the workflow tables', function (): void {
    $this->useTranslations(['states.status_enum' => ReviewStatus::class, 'workflow.tables' => false]);
    $this->signIn();
    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->requireReview());

    $wine = reviewedWine();
    $editor = openEditor('page', $wine, 'ka')->fill('ka', ['name' => 'საფერავი რეზერვი'])->save();
    reviewStep($editor, 'submitForReview', 'ka');

    expect(status($wine))->toBe(ReviewStatus::InReview)
        ->and(TranslationWorkflow::history($wine, 'ka'))->toHaveCount(0);
});
