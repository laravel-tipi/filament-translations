<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Exchange;

use RuntimeException;

/**
 * A file that isn't an exchange file of the expected format.
 *
 * @internal
 */
final class InvalidExchangeFile extends RuntimeException
{
    public function __construct(public readonly string $format)
    {
        parent::__construct(__('tipi-filament-translations::editor.exchange.invalid_file', ['format' => strtoupper($format)]));
    }
}
