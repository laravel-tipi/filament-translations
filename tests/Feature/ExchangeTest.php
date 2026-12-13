<?php

declare(strict_types=1);

use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tipi\ContentDimensions\Coordinate;
use Tipi\Translations\Filament\Actions\ExportTranslationsBulkAction;
use Tipi\Translations\Filament\Exchange\Csv;
use Tipi\Translations\Filament\Exchange\ExchangeUnit;
use Tipi\Translations\Filament\Exchange\InvalidExchangeFile;
use Tipi\Translations\Filament\Exchange\TranslationExchange;
use Tipi\Translations\Filament\Exchange\Xliff;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\BottleResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\WineResource;
use Tipi\Translations\Filament\Tests\Fixtures\Resources\Wines\ListWines;

/*
 * Exchange files (XLIFF 1.2, CSV): exported as the editor shows texts,
 * imported as the editor saves them, with conflicts for what changed
 * since the export.
 */

beforeEach(function (): void {
    $this->signIn();
});

function exchangeWine(): Wine
{
    return makeRecord(Wine::class, [
        'en' => ['name' => 'Saperavi', 'description' => '<p>A <strong>dry red</strong> & more.</p><p>Ages well.</p>'],
        'ka' => ['name' => 'საფერავი'],
    ]);
}

function exchange(): TranslationExchange
{
    return new TranslationExchange(WineResource::getTranslationEditor());
}

/**
 * Units by segment id.
 *
 * @param  list<ExchangeUnit>  $units
 * @return array<string, ExchangeUnit>
 */
function byField(array $units): array
{
    return collect($units)->keyBy('field')->all();
}

it('exports what needs work, or every text, with fingerprints', function (): void {
    $wine = exchangeWine();

    $needsWork = byField(exchange()->export([$wine], ['ka']));
    $all = byField(exchange()->export([$wine], ['ka'], onlyNeedsWork: false));

    expect(array_keys($needsWork))->toBe(['description/0~0', 'description/1~0'])
        ->and(array_keys($all))->toBe(['name', 'description/0~0', 'description/1~0'])
        ->and($all['name']->target)->toBe('საფერავი')
        ->and($all['name']->targetHash)->toBe(ExchangeUnit::hashOf('საფერავი'))
        ->and($all['description/0~0']->source)->toBe('A <b1>dry red</b1> & more.')
        ->and($all['description/0~0']->targetHash)->toBe('')
        ->and($all['description/0~0']->context)->toBe('Description › Paragraph')
        ->and($all['description/0~0']->model)->toBe($wine->getMorphClass());
});

it('writes XLIFF 1.2 that CAT tools read, with tags as inline elements, and reads it back', function (): void {
    $wine = exchangeWine();
    $xml = Xliff::write(exchange()->export([$wine], ['ka'], onlyNeedsWork: false));

    expect($xml)->toContain('<xliff xmlns="urn:oasis:names:tc:xliff:document:1.2" version="1.2">')
        ->and($xml)->toContain('source-language="en" target-language="ka"')
        ->and($xml)->toContain('A <g id="b1">dry red</g> &amp; more.')
        ->and($xml)->toContain('<target xml:space="preserve" state="translated">საფერავი</target>')
        ->and($xml)->toContain('state="needs-translation"')
        ->and($xml)->toContain('<note>Description › Paragraph</note>');

    // A translator fills the paragraph, keeping the tag.
    $translated = str_replace(
        '<target xml:space="preserve" state="needs-translation"/>',
        '<target xml:space="preserve" state="translated"><g id="b1">მშრალი წითელი</g> &amp; სხვა.</target>',
        $xml,
    );

    $units = byField(Xliff::read($translated));

    expect($units['description/0~0']->target)->toBe('<b1>მშრალი წითელი</b1> & სხვა.')
        ->and($units['description/1~0']->target)->toBe('<b1>მშრალი წითელი</b1> & სხვა.')
        ->and($units['name']->target)->toBe('საფერავი')
        ->and($units['name']->record)->toBe((string) $wine->getKey())
        ->and($units['name']->locale)->toBe('ka');
});

it('writes CSV with the editor’s tags, and reads it back', function (): void {
    $wine = exchangeWine();
    $csv = Csv::write(exchange()->export([$wine], ['ka', 'de']));

    expect($csv)->toStartWith("\u{FEFF}model,record,position,locale,segment,field,context,source,target,source_hash,target_hash")
        ->and($csv)->toContain('"A <b1>dry red</b1> & more."');

    $units = Csv::read($csv);

    expect($units)->toHaveCount(5)
        ->and(collect($units)->pluck('locale')->unique()->values()->all())->toBe(['ka', 'de'])
        ->and($units[0]->target)->toBeNull();
});

it('imports translated texts through the editor, and leaves the rest alone', function (string $format): void {
    $wine = exchangeWine();
    $units = exchange()->export([$wine], ['ka'], onlyNeedsWork: false);

    $translated = array_map(fn (ExchangeUnit $unit): ExchangeUnit => new ExchangeUnit(
        model: $unit->model, record: $unit->record, locale: $unit->locale, position: $unit->position, segment: $unit->segment,
        source: $unit->source, sourceHash: $unit->sourceHash, targetHash: $unit->targetHash, field: $unit->field,
        target: match ($unit->field) {
            'description/0~0' => '<b1>მშრალი წითელი</b1> და სხვა.',
            'description/1~0' => 'კარგად ძველდება.',
            default => $unit->target,
        },
    ), $units);

    $file = $format === 'xliff' ? Xliff::write($translated) : Csv::write($translated);
    $read = TranslationExchange::read($format === 'xliff' ? 'ka.xlf' : 'all.csv', $file);
    $plan = exchange()->plan(Wine::query(), $read);

    expect($plan->count('added'))->toBe(2)
        ->and($plan->count('unchanged'))->toBe(1)
        ->and($plan->count('conflicts'))->toBe(0)
        // Planning writes nothing.
        ->and($wine->fresh()->getTranslation('description', 'ka'))->toBeNull();

    expect(exchange()->apply(Wine::query(), $plan))->toBe(['written' => 2, 'failed' => []])
        ->and($wine->fresh()->getTranslation('description', 'ka'))->toBe('<p><strong>მშრალი წითელი</strong> და სხვა.</p><p>კარგად ძველდება.</p>')
        // Recorded as translated from the source it was exported with.
        ->and($wine->fresh()->getTranslationSource('description', 'ka'))->toHaveCount(2);
})->with(['xliff', 'csv']);

it('reports conflicts and invalid texts instead of writing them', function (): void {
    $wine = exchangeWine();
    $units = byField(exchange()->export([$wine], ['ka'], onlyNeedsWork: false));

    $with = fn (ExchangeUnit $unit, string $target): ExchangeUnit => new ExchangeUnit(
        model: $unit->model, record: $unit->record, locale: $unit->locale, position: $unit->position, segment: $unit->segment,
        source: $unit->source, sourceHash: $unit->sourceHash, targetHash: $unit->targetHash, field: $unit->field, target: $target,
    );

    // Since the export: the name changed here, the second paragraph's source changed.
    $wine->setTranslation('name', 'ka', 'საფერავი!')
        ->setTranslation('description', 'en', '<p>A <strong>dry red</strong> & more.</p><p>Ages very well.</p>')
        ->save();

    $plan = exchange()->plan(Wine::query(), [
        $with($units['name'], 'საფერავი?'),
        $with($units['description/0~0'], 'მშრალი წითელი'),
        $with($units['description/1~0'], 'კარგად ძველდება.'),
    ]);

    $entry = array_values($plan->entries)[0];

    expect($entry->conflicts)->toBe([
        ['field' => 'Name', 'reason' => 'changed'],
        ['field' => 'Description › Paragraph', 'reason' => 'source'],
    ])
        // The tag was dropped.
        ->and($entry->invalid)->toHaveCount(1)
        ->and($entry->invalid[0]['field'])->toBe('Description › Paragraph')
        ->and($plan->writes())->toBe(0);
});

it('skips other models, unknown records, and locales the user can’t translate', function (): void {
    $wine = exchangeWine();
    $units = exchange()->export([$wine], ['ka', 'de']);

    $this->signIn(['translator_locales' => ['de']]);

    $plan = exchange()->plan(Wine::query(), [
        ...$units,
        new ExchangeUnit(model: 'App\\Models\\Other', record: '1', locale: 'ka', position: [], segment: 'x', source: '', target: 'x', sourceHash: '', targetHash: ''),
        new ExchangeUnit(model: $wine->getMorphClass(), record: '999', locale: 'de', position: [], segment: 'x', source: '', target: 'x', sourceHash: '', targetHash: ''),
    ]);

    expect($plan->skipped)->toBe(['model' => 1, 'locale' => 2, 'record' => 1])
        ->and(array_values($plan->entries)[0]->locale)->toBe('de');
});

it('exports and imports at a position', function (): void {
    $bottle = new Bottle;
    $bottle->setDimensionalValue('label', Coordinate::fromKey('locale:en|market:default'), 'Dry red');
    $bottle->setDimensionalValue('label', Coordinate::fromKey('locale:en|market:russia'), 'Dry red, imported');
    $bottle->save();

    $exchange = new TranslationExchange(BottleResource::getTranslationEditor());
    $units = $exchange->export([$bottle->fresh()], ['ka'], ['market' => 'russia']);

    expect($units)->toHaveCount(1)
        ->and($units[0]->position)->toBe(['market' => 'russia'])
        ->and($units[0]->source)->toBe('Dry red, imported');

    $xml = str_replace('state="needs-translation"/>', 'state="translated">Сухое</target>', Xliff::write($units));

    expect($xml)->toContain('original="'.$bottle->getMorphClass().'#market:russia"');

    $exchange->apply(Bottle::query(), $exchange->plan(Bottle::query(), Xliff::read($xml)));

    expect($bottle->fresh()->getDimensionalValue('label', Coordinate::fromKey('locale:ka|market:russia')))->toBe('Сухое')
        ->and($bottle->fresh()->getDimensionalValue('label', Coordinate::fromKey('locale:ka|market:default')))->toBeNull();
});

it('refuses files that aren’t exchange files', function (): void {
    expect(fn () => TranslationExchange::read('a.xlf', 'not xml'))->toThrow(InvalidExchangeFile::class)
        ->and(fn () => TranslationExchange::read('a.csv', "a,b\n1,2"))->toThrow(InvalidExchangeFile::class)
        ->and(fn () => TranslationExchange::read('a.docx', 'PK'))->toThrow(InvalidExchangeFile::class);
});

it('exports from the table and from the editor as downloads', function (): void {
    $wine = exchangeWine();

    Livewire::test(ListWines::class)
        ->selectTableRecords([$wine->getKey()])
        ->callAction(TestAction::make('exportTranslations')->table()->bulk(), ['locales' => ['ka', 'de'], 'format' => 'csv', 'only_needs_work' => true])
        ->assertHasNoActionErrors()
        ->assertFileDownloaded();

    openEditor('page', $wine, 'ka')->livewire
        ->callAction(TestAction::make('exportTranslation')->schemaComponent('tipi-translation-panel-ka', schema: 'form'), ['format' => 'xliff', 'only_needs_work' => true])
        ->assertFileDownloaded();
});

it('refuses to export more records than the limit at once', function (): void {
    exchangeWine();
    makeRecord(Wine::class, ['en' => ['name' => 'Kisi']]);

    ExportTranslationsBulkAction::configureUsing(
        fn (ExportTranslationsBulkAction $action) => $action->limit(1),
        during: fn () => Livewire::test(ListWines::class)
            ->selectTableRecords(Wine::query()->pluck('id')->all())
            ->callAction(TestAction::make('exportTranslations')->table()->bulk(), ['locales' => ['ka'], 'format' => 'csv', 'only_needs_work' => true])
            ->assertNoFileDownloaded()
            ->assertNotified('Select at most 1 records to export at once.'),
    );
});

it('imports files from the table after a preview', function (): void {
    $wine = exchangeWine();
    $csv = Csv::write(exchange()->export([$wine], ['ka']));
    $rows = array_map(str_getcsv(...), array_filter(explode("\n", trim(substr($csv, 3)))));
    $header = array_shift($rows);
    $target = array_search('target', $header, true);
    $field = array_search('field', $header, true);

    $rows = array_map(function (array $row) use ($target, $field): array {
        $row[$target] = $row[$field] === 'description/0~0' ? '<b1>მშრალი წითელი</b1> და სხვა.' : 'კარგად ძველდება.';

        return $row;
    }, $rows);

    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, $header, escape: '');

    foreach ($rows as $row) {
        fputcsv($handle, $row, escape: '');
    }

    rewind($handle);
    $file = UploadedFile::fake()->createWithContent('ka.csv', stream_get_contents($handle));

    $test = Livewire::test(ListWines::class)
        ->mountAction(TestAction::make('importTranslations')->table())
        ->fillForm(['files' => [$file]]);
    $test->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('2 texts imported');

    expect($wine->fresh()->getTranslation('description', 'ka'))->toBe('<p><strong>მშრალი წითელი</strong> და სხვა.</p><p>კარგად ძველდება.</p>');
});

it('previews an import: what changes, what conflicts, what is skipped', function (): void {
    $wine = exchangeWine();
    $units = byField(exchange()->export([$wine], ['ka'], onlyNeedsWork: false));
    $wine->setTranslation('name', 'ka', 'საფერავი!')->save();

    $with = fn (ExchangeUnit $unit, string $target): ExchangeUnit => new ExchangeUnit(
        model: $unit->model, record: $unit->record, locale: $unit->locale, position: $unit->position, segment: $unit->segment,
        source: $unit->source, sourceHash: $unit->sourceHash, targetHash: $unit->targetHash, field: $unit->field, target: $target,
    );

    $plan = exchange()->plan(Wine::query(), [
        $with($units['name'], 'საფერავი?'),
        $with($units['description/1~0'], 'კარგად ძველდება.'),
        new ExchangeUnit(model: $wine->getMorphClass(), record: '999', locale: 'ka', position: [], segment: 'x', source: '', target: 'x', sourceHash: '', targetHash: ''),
    ]);

    $html = view('tipi-filament-translations::exchange.import-preview', ['plan' => $plan, 'errors' => ['b.xlf: This isn’t a translation XLIFF file.']])->render();

    expect($html)->toContain('b.xlf: This isn’t a translation XLIFF file.')
        ->and($html)->toMatch('/data-import="added">\s*<dt>New<\/dt>\s*<dd>1<\/dd>/')
        ->and($html)->toMatch('/data-import="conflicts">\s*<dt>Conflicts<\/dt>\s*<dd>1<\/dd>/')
        ->and($html)->toContain('Name: it was changed here since the export')
        ->and($html)->toContain('1 text is of a record that isn’t here.')
        ->and($html)->toContain('1 text will be saved.');
});
