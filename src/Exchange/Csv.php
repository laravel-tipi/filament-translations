<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Exchange;

/**
 * One table for any number of locales, records and positions: a row per
 * segment, tags as the editor writes them (<b1>…</b1>).
 *
 * @internal
 */
final class Csv
{
    public const array COLUMNS = ['model', 'record', 'position', 'locale', 'segment', 'field', 'context', 'source', 'target', 'source_hash', 'target_hash'];

    /**
     * @param  list<ExchangeUnit>  $units
     */
    public static function write(array $units): string
    {
        $handle = fopen('php://temp', 'r+');
        // A byte order mark, so spreadsheets read UTF-8.
        fwrite($handle, "\u{FEFF}");
        fputcsv($handle, self::COLUMNS, escape: '');

        foreach ($units as $unit) {
            fputcsv($handle, [
                $unit->model,
                $unit->record,
                ExchangeUnit::positionKey($unit->position),
                $unit->locale,
                $unit->segment,
                $unit->field,
                $unit->context,
                $unit->source,
                $unit->target ?? '',
                $unit->sourceHash,
                $unit->targetHash,
            ], escape: '');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * @return list<ExchangeUnit>
     *
     * @throws InvalidExchangeFile
     */
    public static function read(string $csv): array
    {
        $csv = preg_replace('/^\x{FEFF}/u', '', $csv) ?? $csv;
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);

        $header = fgetcsv($handle, escape: '');

        if (! is_array($header) || array_diff(['model', 'record', 'locale', 'segment', 'target', 'source_hash', 'target_hash'], $header) !== []) {
            fclose($handle);

            throw new InvalidExchangeFile('csv');
        }

        $columns = array_flip($header);
        $units = [];

        while (($row = fgetcsv($handle, escape: '')) !== false) {
            if ($row === [null]) {
                continue;
            }

            $value = fn (string $column): string => (string) ($row[$columns[$column] ?? -1] ?? '');

            $units[] = new ExchangeUnit(
                model: $value('model'),
                record: $value('record'),
                locale: $value('locale'),
                position: ExchangeUnit::positionFromKey($value('position')),
                segment: $value('segment'),
                source: $value('source'),
                target: $value('target') === '' ? null : $value('target'),
                sourceHash: $value('source_hash'),
                targetHash: $value('target_hash'),
                field: $value('field'),
            );
        }

        fclose($handle);

        return $units;
    }
}
