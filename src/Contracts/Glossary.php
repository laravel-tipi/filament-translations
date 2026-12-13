<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * The terms translations must keep: for a record and a language pair,
 * term => its allowed translations, or false when it must be kept as is.
 * Checked as warnings, never blocking.
 */
interface Glossary
{
    /**
     * @return array<string, list<string>|false>
     */
    public function terms(Model $record, string $from, string $to): array;
}
