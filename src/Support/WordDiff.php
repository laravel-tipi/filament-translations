<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Support;

use Illuminate\Support\HtmlString;

/**
 * A word-level difference between two texts, as HTML: removed words in
 * <del>, added ones in <ins>, whitespace kept. Long texts whose
 * comparison would be costly show as one removal and one addition.
 *
 * @internal
 */
final class WordDiff
{
    private const int MAX_CELLS = 250_000;

    public static function html(string $old, string $new): HtmlString
    {
        $a = self::tokens($old);
        $b = self::tokens($new);

        if (count($a) * count($b) > self::MAX_CELLS) {
            return new HtmlString(self::wrap('del', $old).self::wrap('ins', $new));
        }

        $html = '';
        $run = ['type' => null, 'text' => ''];

        foreach (self::operations($a, $b) as [$type, $token]) {
            if ($type !== $run['type']) {
                $html .= self::flush($run);
                $run = ['type' => $type, 'text' => ''];
            }

            $run['text'] .= $token;
        }

        return new HtmlString($html.self::flush($run));
    }

    /**
     * @return list<string> words and the whitespace between them
     */
    private static function tokens(string $text): array
    {
        return preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * The longest common subsequence, as keep, del and ins operations.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{0: string, 1: string}>
     */
    private static function operations(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $lengths = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lengths[$i][$j] = $a[$i] === $b[$j] ? $lengths[$i + 1][$j + 1] + 1 : max($lengths[$i + 1][$j], $lengths[$i][$j + 1]);
            }
        }

        $operations = [];
        $i = 0;
        $j = 0;

        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $operations[] = ['keep', $a[$i++]];
                $j++;
            } elseif ($lengths[$i + 1][$j] >= $lengths[$i][$j + 1]) {
                $operations[] = ['del', $a[$i++]];
            } else {
                $operations[] = ['ins', $b[$j++]];
            }
        }

        while ($i < $n) {
            $operations[] = ['del', $a[$i++]];
        }

        while ($j < $m) {
            $operations[] = ['ins', $b[$j++]];
        }

        return $operations;
    }

    /**
     * @param  array{type: string|null, text: string}  $run
     */
    private static function flush(array $run): string
    {
        return match ($run['type']) {
            null => '',
            'keep' => nl2br(e($run['text']), false),
            default => self::wrap($run['type'], $run['text']),
        };
    }

    private static function wrap(string $tag, string $text): string
    {
        return $text === '' ? '' : "<{$tag}>".nl2br(e($text), false)."</{$tag}>";
    }
}
