<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * A locale's review status, for applications without a status enum of
 * their own: set it as [tipi.translations.states.status_enum].
 */
enum ReviewStatus: string implements HasColor, HasIcon, HasLabel
{
    case Draft = 'draft';

    case InReview = 'in_review';

    case ChangesRequested = 'changes_requested';

    case Approved = 'approved';

    public function getLabel(): string
    {
        return __("tipi-filament-translations::editor.review.status.{$this->value}");
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::InReview => 'info',
            self::ChangesRequested => 'warning',
            self::Approved => 'success',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Draft => Heroicon::PencilSquare,
            self::InReview => Heroicon::Eye,
            self::ChangesRequested => Heroicon::ChatBubbleLeftEllipsis,
            self::Approved => Heroicon::CheckBadge,
        };
    }
}
