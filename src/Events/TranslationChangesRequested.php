<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * A reviewer requested changes to a locale of a record.
 */
final readonly class TranslationChangesRequested
{
    public function __construct(
        public Model $record,
        public string $locale,
        public ?Model $user,
        public ?string $comment,
    ) {}
}
