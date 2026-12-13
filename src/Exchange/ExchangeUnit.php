<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Exchange;

/**
 * One text to translate in an exchange file (XLIFF, CSV): a segment of a
 * record in a target locale, at a position, with fingerprints of its
 * source text and of the stored translation when it was exported, so an
 * import can tell what changed since.
 *
 * @internal
 */
final readonly class ExchangeUnit
{
    /**
     * @param  array<string, string>  $position  dimension => value, besides the locale
     */
    public function __construct(
        public string $model,
        public string $record,
        public string $locale,
        public array $position,
        public string $segment,
        public string $source,
        public ?string $target,
        public string $sourceHash,
        public string $targetHash,
        public string $sourceLocale = '',
        public string $field = '',
        public string $context = '',
        public string $status = '',
        public string $recordTitle = '',
    ) {}

    /**
     * The fingerprint of a stored translation, '' for none.
     */
    public static function hashOf(?string $text): string
    {
        $text = $text === null ? '' : trim(str_replace(["\r\n", "\r"], "\n", $text));

        return $text === '' ? '' : substr(md5($text), 0, 16);
    }

    /**
     * A position as "market:russia|channel:web" ('' for none).
     *
     * @param  array<string, string>  $position
     */
    public static function positionKey(array $position): string
    {
        ksort($position);

        return implode('|', array_map(fn (string $key, string $value): string => "{$key}:{$value}", array_keys($position), $position));
    }

    /**
     * @return array<string, string>
     */
    public static function positionFromKey(string $key): array
    {
        $position = [];

        foreach (array_filter(explode('|', $key)) as $part) {
            [$dimension, $value] = array_pad(explode(':', $part, 2), 2, '');

            if ($dimension !== '' && $value !== '') {
                $position[$dimension] = $value;
            }
        }

        return $position;
    }
}
