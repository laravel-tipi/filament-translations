<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Exchange;

/**
 * What an import would do (see TranslationExchange::plan()).
 *
 * @internal
 */
final class ImportPlan
{
    /**
     * @var array<string, ImportEntry> by record, locale and position
     */
    public array $entries = [];

    /**
     * Units left out before reaching a record: reason => count. Reasons:
     * "model" (another model's), "record" (not found, or not in the
     * table), "position" (not offered), "locale" (not translatable here).
     *
     * @var array<string, int>
     */
    public array $skipped = [];

    /**
     * @param  array<string, string>  $position
     */
    public function entry(string $record, string $title, string $locale, array $position, string $positionLabel): ImportEntry
    {
        return $this->entries[$record."\0".$locale."\0".ExchangeUnit::positionKey($position)] ??= new ImportEntry($record, $title, $locale, $position, $positionLabel);
    }

    public function skip(string $reason, ExchangeUnit ...$units): void
    {
        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + count($units);
    }

    public function count(string $what): int
    {
        return array_sum(array_map(fn (ImportEntry $entry): int => match ($what) {
            'added' => $entry->added,
            'changed' => $entry->changed,
            'unchanged' => $entry->unchanged,
            'conflicts' => count($entry->conflicts),
            'invalid' => count($entry->invalid),
            default => 0,
        }, $this->entries));
    }

    public function writes(): int
    {
        return $this->count('added') + $this->count('changed');
    }
}
