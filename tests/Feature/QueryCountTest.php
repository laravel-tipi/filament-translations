<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Grape;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Region;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;
use Tipi\Translations\Filament\TranslationEditor;

/*
 | The editor's queries don't grow with the content: opening, switching
 | locales and saving cost the same for a few texts as for many. (Tables
 | and the status filter: CompletenessTest and PublishingTest.)
 */

/**
 * @return array{0: int, 1: mixed}
 */
function countQueries(Closure $callback): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $result = $callback();
    } finally {
        DB::disableQueryLog();
    }

    return [count(DB::getQueryLog()), $result];
}

/**
 * A name and notes, in each fixture's item shape.
 *
 * @return array<string, mixed>
 */
function contentWithNotes(string $model, int $notes): array
{
    $items = match ($model) {
        Wine::class => array_map(fn (int $i): array => ['id' => "n{$i}", 'note' => "Note {$i}"], range(1, $notes)),
        Grape::class => array_map(fn (int $i): array => ['label' => "Note {$i}"], range(1, $notes)),
        default => array_map(fn (int $i): string => "Note {$i}", range(1, $notes)),
    };

    return ['name' => 'Name', 'notes' => $items];
}

beforeEach(function (): void {
    $this->signIn();
    configureEditor(fn (TranslationEditor $e) => $e->page()->localeTabs());
});

it('opens, switches locales and saves with a constant number of queries', function (string $model): void {
    $measure = function (int $notes) use ($model): array {
        $record = makeRecord($model, ['en' => contentWithNotes($model, $notes)]);

        [$open, $editor] = countQueries(fn () => openEditor('page', $record, 'ka'));
        [$switch] = countQueries(fn () => $editor->switchTo('de'));

        $texts = ['name' => 'სახელი'];

        foreach (range(1, $notes) as $i) {
            $texts[match ($model) {
                Wine::class => "notes/n{$i}/note",
                Grape::class => "notes/#{$i}/label",
                default => "notes/#{$i}",
            }] = "შენიშვნა {$i}";
        }

        $editor->switchTo('ka')->fill('ka', $texts);

        // Always a second later than the record was created: a save touches
        // updated_at only when the timestamp changes.
        $this->travel(5)->seconds();

        [$save] = countQueries(fn () => $editor->save()->assertSaved());

        expect($record->fresh()->getTranslation('notes', 'ka'))->toHaveCount($notes);

        return compact('open', 'switch', 'save');
    };

    expect($measure(2))->toBe($measure(12));
})->with([
    'table storage' => [Wine::class],
    'json storage' => [Grape::class],
    'shared storage' => [Region::class],
]);
