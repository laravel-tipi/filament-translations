<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tipi\DbSchema\SchemaRegistry;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Events\TranslationAssigned;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\User;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Bottles\ListBottles;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Wines\ListWines;
use Tipi\Translations\Filament\TranslationEditor;
use Tipi\Translations\Filament\Widgets\TranslationProgressWidget;
use Tipi\Translations\Filament\Workflow\Models\TranslationAssignment;
use Tipi\Translations\Filament\Workflow\Schemas\IntegerKeyTranslationAssignmentSchema;
use Tipi\Translations\Filament\Workflow\Schemas\IntegerKeyTranslationReviewSchema;
use Tipi\Translations\Filament\Workflow\Schemas\UuidKeyTranslationAssignmentSchema;
use Tipi\Translations\Filament\Workflow\Schemas\WorkflowTables;
use Tipi\Translations\Filament\Workflow\TranslationWorkflow;
use Tipi\Translations\Filament\Workflow\WorkflowConfig;
use Tipi\Translations\Support\MorphKeyType;

/*
 * Assignment: who translates which locale of a record, until when
 * (the workflow tables).
 */

beforeEach(function (): void {
    $this->signIn(['name' => 'Editor Lead']);
});

function translator(string $name): User
{
    return User::query()->create(['name' => $name, 'email' => str($name)->slug().'@example.com', 'password' => 'secret']);
}

function assignIn(Wine $wine, string $locale, array $data)
{
    return openEditor('page', $wine, $locale)->livewire
        ->callAction(TestAction::make('assignTranslation')->schemaComponent('tipi-translation-panel-'.$locale, schema: 'form'), $data);
}

function assignees(Wine|Bottle $record, string $locale): array
{
    return TranslationWorkflow::assignments($record, $locale)->pluck('assignee.name')->all();
}

it('assigns a locale, syncing its assignees and notifying the new ones', function (): void {
    Event::fake([TranslationAssigned::class]);

    $ana = translator('Ana Beridze');
    $giorgi = translator('Giorgi Kapanadze');
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    assignIn($wine, 'ka', ['assignees' => [$ana->id, $giorgi->id], 'due_at' => '2027-01-15', 'comment' => 'For the spring catalogue.'])
        ->assertHasNoActionErrors()
        ->assertNotified('Assignees of Georgian saved');

    expect(assignees($wine, 'ka'))->toBe(['Ana Beridze', 'Giorgi Kapanadze'])
        ->and(TranslationAssignment::query()->first()->only(['assigned_by_id', 'comment']))->toBe(['assigned_by_id' => (string) auth()->id(), 'comment' => 'For the spring catalogue.'])
        ->and(TranslationAssignment::query()->first()->due_at->toDateString())->toBe('2027-01-15')
        ->and($ana->notifications()->sole()->data['title'])->toBe('Editor Lead assigned you Georgian of “saperavi”')
        ->and($ana->notifications()->sole()->data['body'])->toBe("Due January 15, 2027\nFor the spring catalogue.");

    Event::assertDispatchedTimes(TranslationAssigned::class, 2);

    // The form opens with them; saving without Giorgi unassigns him, and
    // Ana isn't notified again.
    openEditor('page', $wine, 'ka')->livewire
        ->mountAction(TestAction::make('assignTranslation')->schemaComponent('tipi-translation-panel-ka', schema: 'form'))
        ->assertSchemaStateSet(['assignees' => [(string) $ana->id, (string) $giorgi->id], 'due_at' => '2027-01-15']);

    assignIn($wine, 'ka', ['assignees' => [$ana->id], 'due_at' => null]);

    expect(assignees($wine, 'ka'))->toBe(['Ana Beridze'])
        ->and(TranslationAssignment::query()->sole()->due_at)->toBeNull()
        ->and($ana->notifications()->count())->toBe(1);

    openEditor('page', $wine, 'ka')->livewire
        ->assertSeeHtml('data-assignee="'.$ana->id.'"')
        ->assertSee('Ana Beridze');
});

it('assigns only users the editor offers', function (): void {
    $ana = translator('Ana Beridze');
    $outsider = translator('Outsider');

    configureEditor(fn (TranslationEditor $editor): TranslationEditor => $editor->assignableUsers(fn () => User::query()->where('name', 'like', 'Ana%')));

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $editor = new RecordEditor(WineResource::getTranslationEditor(), $wine);

    expect(TranslationWorkflow::assign($editor, 'ka', [$ana->id, $outsider->id]))->toBe([(string) $ana->id])
        ->and(assignees($wine, 'ka'))->toBe(['Ana Beridze']);
});

it('lets editors of the record assign, without an assignTranslation ability', function (): void {
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $config = WineResource::getTranslationEditor();

    expect((new RecordEditor($config, $wine))->canAssign('ka'))->toBeTrue()
        // Not the source.
        ->and((new RecordEditor($config, $wine))->canAssign('en'))->toBeFalse();

    $this->signIn(['can_edit' => false, 'translator_locales' => ['ka']]);

    expect((new RecordEditor($config, $wine))->canAssign('ka'))->toBeFalse();
});

it('lets the assignee mark it done', function (): void {
    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $me = auth()->user();
    TranslationWorkflow::assign(new RecordEditor(WineResource::getTranslationEditor(), $wine), 'ka', [$me->id]);

    openEditor('page', $wine, 'ka')->livewire
        ->callAction(TestAction::make('markAssignmentDone')->schemaComponent('tipi-translation-panel-ka', schema: 'form'))
        ->assertNotified('Your assignment for Georgian is done');

    expect(assignees($wine, 'ka'))->toBe([]);
});

it('assigns many records at once, keeping their other assignees', function (): void {
    $ana = translator('Ana Beridze');
    $giorgi = translator('Giorgi Kapanadze');
    $first = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $second = (new Wine(['slug' => 'rkatsiteli']))->fillTranslations(['en' => ['name' => 'Rkatsiteli']]);
    $second->save();

    TranslationWorkflow::assign(new RecordEditor(WineResource::getTranslationEditor(), $first), 'ka', [$giorgi->id]);

    Livewire::test(ListWines::class)
        ->selectTableRecords([$first->getKey(), $second->getKey()])
        ->callAction(TestAction::make('assignTranslations')->table()->bulk(), ['locales' => ['ka', 'de'], 'assignees' => [$ana->id], 'due_at' => null, 'comment' => null])
        ->assertHasNoActionErrors()
        ->assertNotified('4 assignments saved');

    expect(assignees($first, 'ka'))->toBe(['Giorgi Kapanadze', 'Ana Beridze'])
        ->and(assignees($second, 'de'))->toBe(['Ana Beridze'])
        // One notification per new assignment.
        ->and($ana->notifications()->count())->toBe(4);
});

it('skips the locales the user may not assign', function (): void {
    $ana = translator('Ana Beridze');
    $bottle = (new Bottle)->fillTranslations(['en' => ['name' => 'Saperavi']]);
    $bottle->save();

    // Bottles: only reviewers assign.
    Livewire::test(ListBottles::class)
        ->selectTableRecords([$bottle->getKey()])
        ->callAction(TestAction::make('assignTranslations')->table()->bulk(), ['locales' => ['ka'], 'assignees' => [$ana->id]])
        ->assertNotified('Nothing assigned: you may not assign these languages');

    expect(assignees($bottle, 'ka'))->toBe([]);
});

it('filters the records assigned to me, and shows initials in the column with one query', function (): void {
    $me = auth()->user();
    $ana = translator('Ana Beridze');
    $mine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $other = (new Wine(['slug' => 'rkatsiteli']))->fillTranslations(['en' => ['name' => 'Rkatsiteli']]);
    $other->save();
    $config = WineResource::getTranslationEditor();

    TranslationWorkflow::assign(new RecordEditor($config, $mine), 'ka', [$me->id, $ana->id]);
    TranslationWorkflow::assign(new RecordEditor($config, $other), 'de', [$ana->id]);

    Livewire::test(ListWines::class)
        ->filterTable('translation_assignment', true)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$other]);

    DB::enableQueryLog();

    $html = Livewire::test(ListWines::class)->html();

    $assignmentQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'translation_assignments'));

    expect(substr_count($html, 'data-assignee-initials'))->toBe(3)
        ->and($html)->toContain('>AB</span>')->toContain('>EL</span>')
        ->and($assignmentQueries)->toHaveCount(1);
});

it('lists my assignments in the widget, soonest due first', function (): void {
    $me = auth()->user();
    $config = WineResource::getTranslationEditor();
    $later = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);
    $sooner = (new Wine(['slug' => 'rkatsiteli']))->fillTranslations(['en' => ['name' => 'Rkatsiteli']]);
    $sooner->save();

    TranslationWorkflow::assign(new RecordEditor($config, $later), 'ka', [$me->id], now()->addWeek()->toImmutable());
    TranslationWorkflow::assign(new RecordEditor($config, $sooner), 'de', [$me->id], now()->subDay()->toImmutable());

    $items = (new TranslationProgressWidget)->getMyAssignments();

    expect(array_column($items, 'record'))->toBe(['rkatsiteli', 'saperavi'])
        ->and($items[0])->toMatchArray(['resource' => 'Wine', 'locale' => 'German', 'overdue' => true])
        ->and($items[0]['url'])->toEndWith('/admin/wines/'.$sooner->getKey().'/translations?locale=de');

    Livewire::test(TranslationProgressWidget::class)
        ->assertSeeHtml('data-my-assignments')
        ->assertSee('rkatsiteli')
        ->assertSee('Overdue');
});

it('has no assignments without the workflow tables', function (): void {
    $this->useTranslations(['workflow.tables' => false]);
    $this->signIn();

    $wine = makeRecord(Wine::class, ['en' => ['name' => 'Saperavi']]);

    expect((new RecordEditor(WineResource::getTranslationEditor(), $wine))->canAssign('ka'))->toBeFalse()
        ->and((new TranslationProgressWidget)->getMyAssignments())->toBeNull()
        ->and(app(SchemaRegistry::class)->classes())->not->toContain(IntegerKeyTranslationAssignmentSchema::class);

    openEditor('page', $wine, 'ka')->livewire->assertActionDoesNotExist(TestAction::make('assignTranslation')->schemaComponent('tipi-translation-panel-ka', schema: 'form'));
});

it('declares its tables for the configured key type', function (): void {
    expect(app(SchemaRegistry::class)->classes())->toContain(IntegerKeyTranslationAssignmentSchema::class, IntegerKeyTranslationReviewSchema::class)
        ->and(WorkflowTables::schemas(MorphKeyType::Uuid)[0])->toBe(UuidKeyTranslationAssignmentSchema::class)
        ->and(WorkflowTables::assignments()->table)->toBe('translation_assignments');
});

it('checks its configuration', function (): void {
    config()->set(WorkflowConfig::KEY.'.unknown', true);

    expect(fn () => WorkflowConfig::current())->toThrow(InvalidArgumentException::class, 'Unknown option [tipi.filament-translations.workflow.unknown].');

    config()->set(WorkflowConfig::KEY, ['tables' => true, 'assignment_model' => User::class]);

    expect(fn () => WorkflowConfig::current())->toThrow(InvalidArgumentException::class, 'must be a subclass of ['.TranslationAssignment::class.']');
});
