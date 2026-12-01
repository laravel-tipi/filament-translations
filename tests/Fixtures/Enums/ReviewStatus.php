<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures\Enums;

/**
 * A workflow status enum (tipi.translations.states.status_enum).
 */
enum ReviewStatus: string
{
    case Drafting = 'drafting';

    case InReview = 'in_review';

    case Approved = 'approved';
}
