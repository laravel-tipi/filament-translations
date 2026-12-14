<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * A locale of a record was submitted for review.
 */
final readonly class TranslationSubmitted
{
    public function __construct(
        public Model $record,
        public string $locale,
        public ?Model $user,
        public ?string $comment,
    ) {}
}
