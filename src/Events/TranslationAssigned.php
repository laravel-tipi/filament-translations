<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Events;

use Illuminate\Database\Eloquent\Model;
use Tipi\Translations\Filament\Workflow\Models\TranslationAssignment;

/**
 * A user was assigned a locale of a record (a new assignment, not an
 * update of one).
 */
final readonly class TranslationAssigned
{
    public function __construct(
        public Model $record,
        public TranslationAssignment $assignment,
        public ?Model $assignedBy,
    ) {}
}
