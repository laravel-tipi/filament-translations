<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\MachineTranslation;

use Closure;
use Tipi\Translations\Filament\Contracts\TranslationProvider;

/**
 * A provider from a closure:
 *
 *     $editor->machineTranslation(fn (array $texts, string $from, string $to): array => ...);
 */
final readonly class CallbackProvider implements TranslationProvider
{
    /**
     * @param  Closure(list<string>, string, string): list<string|null>  $callback
     */
    public function __construct(
        private Closure $callback,
    ) {}

    public function translate(array $texts, string $from, string $to): array
    {
        return array_values(($this->callback)($texts, $from, $to));
    }
}
