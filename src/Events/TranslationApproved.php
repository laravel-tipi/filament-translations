<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Events;

use Illuminate\Database\Eloquent\Model;

/**
 * A reviewer approved a locale of a record: its drafts were published.
 */
final readonly class TranslationApproved
{
    public function __construct(
        public Model $record,
        public string $locale,
        public ?Model $user,
        public ?string $comment,
    ) {}
}
