<?php

declare(strict_types=1);

use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Schema as FilamentSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tipi\Translations\Filament\Editor\RecordEditor;
use Tipi\Translations\Filament\Tables\Filters\TranslationStatusFilter;
use Tipi\Translations\Filament\Tests\Fixtures\Models\ContentTranslation;
use Tipi\Translations\Filament\Tests\Fixtures\Models\ContentTranslationState;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Cork;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Estate;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\CorkResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Corks\ListCorks;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Estates\ListEstates;
use Tipi\Translations\Filament\TranslationEditor;

/*
 | Storages beyond the three of the main fixtures: a model without
 | translation states, and custom translation models with their own
 | tables on another connection.
 */

beforeEach(function (): void {
    $this->signIn();
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());
});

describe('without translation states', function (): void {
    it('publishes every save, keeps other locales and stores no empty values', function (): void {
        $cork = makeRecord(Cork::class, [
            'en' => ['name' => 'Natural', 'description' => 'Bark.'],
            'de' => ['name' => 'Naturkork'],
        ]);

        openEditor('page', $cork, 'ka')
            ->fill('ka', ['name' => 'ბუნებრივი', 'description' => '   '])
            ->save()
            ->assertSaved();

        $cork = $cork->fresh();

        expect($cork->getTranslations('ka'))->toBe(['name' => 'ბუნებრივი'])
            ->and($cork->getTranslations('de'))->toBe(['name' => 'Naturkork'])
            ->and($cork->resolveTranslation('description', 'ka')->isFallback())->toBeTrue();

        // Clearing removes the translation: readers get the fallback.
        openEditor('page', $cork, 'ka')->fill('ka', ['name' => ''])->save()->assertSaved();

        expect($cork->fresh()->getTranslations('ka'))->toBe([]);
    });

    it('offers no statuses that need translation states, and queries no states', function (): void {
        makeRecord(Cork::class, ['en' => ['name' => 'Natural']]);

        DB::enableQueryLog();
        $list = Livewire::test(ListCorks::class);
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        expect($queries->filter(fn (string $sql): bool => str_contains($sql, 'translation_states')))->toBeEmpty();

        $filter = $list->instance()->getTable()->getFilter(TranslationStatusFilter::getDefaultName());

        expect(array_keys($filter->getStatusOptions()))->toBe([
            TranslationStatusFilter::MISSING,
            TranslationStatusFilter::INCOMPLETE,
            TranslationStatusFilter::COMPLETE,
        ]);
    });

    it('requires translation states for fields with several texts, and says how to enable them', function (): void {
        $cork = makeRecord(Cork::class, ['en' => ['name' => 'Natural', 'description' => '<p>Bark.</p>']]);

        $config = CorkResource::getTranslationEditor()
            ->form(fn (FilamentSchema $schema): FilamentSchema => $schema->components([RichEditor::make('description')]));

        expect(fn () => (new RecordEditor($config, $cork))->schema())
            ->toThrow(LogicException::class, 'tipi.translations.states.register_schema');
    });
});

describe('custom translation models, tables and connection', function (): void {
    beforeEach(function (): void {
        $this->useTranslations([
            'shared.model' => ContentTranslation::class,
            'states.model' => ContentTranslationState::class,
        ]);
        $this->signIn();
        configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());
    });

    it('declares and writes the configured tables on their connection', function (): void {
        $estate = makeRecord(Estate::class, ['en' => ['name' => 'Tsinandali', 'description' => '<p>Old.</p><p>Famous.</p>']]);

        openEditor('page', $estate, 'ka')
            ->fill('ka', ['name' => 'წინანდალი', 'description/0~0' => 'ძველი.'])
            ->save()
            ->assertSaved();

        $estate = $estate->fresh();

        expect($estate->getTranslation('name', 'ka'))->toBe('წინანდალი')
            // A partial document is a draft in the custom states table.
            ->and($estate->getTranslation('description', 'ka'))->toBeNull()
            ->and($estate->getTranslationDraft('description', 'ka'))->toBe('<p>ძველი.</p><p></p>')
            ->and(DB::connection('secondary')->table('content_translations')->where('coordinate', 'locale:ka')->count())->toBe(1)
            ->and(DB::connection('secondary')->table('content_translation_states')->whereNotNull('drafts')->count())->toBe(1)
            // Only the configured tables exist: nothing assumes the defaults.
            ->and(Schema::connection('testing')->hasTable('dimensional_values'))->toBeFalse()
            ->and(Schema::connection('testing')->hasTable('translation_states'))->toBeFalse()
            ->and(Schema::connection('secondary')->hasTable('dimensional_values'))->toBeFalse();
    });

    it('reports and filters progress from the configured tables', function (): void {
        $drafted = makeRecord(Estate::class, ['en' => ['name' => 'Tsinandali', 'description' => '<p>Old.</p><p>Famous.</p>']]);
        $done = makeRecord(Estate::class, ['en' => ['name' => 'Kvareli'], 'ka' => ['name' => 'ყვარელი']]);

        openEditor('page', $drafted, 'ka')->fill('ka', ['description/0~0' => 'ძველი.'])->save()->assertSaved();

        $filter = fn (string $status) => Livewire::test(ListEstates::class)
            ->filterTable(TranslationStatusFilter::getDefaultName(), ['locale' => 'ka', 'status' => $status]);

        $filter(TranslationStatusFilter::DRAFTS)->assertCanSeeTableRecords([$drafted])->assertCanNotSeeTableRecords([$done]);
        $filter(TranslationStatusFilter::COMPLETE)->assertCanSeeTableRecords([$done])->assertCanNotSeeTableRecords([$drafted]);

        expect(Livewire::test(ListEstates::class)->html())->toContain('fi-tipi-tr-column');
    });
});
