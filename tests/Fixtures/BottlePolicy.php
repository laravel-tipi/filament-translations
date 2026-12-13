<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures;

use Tipi\ContentDimensions\Coordinate;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\User;

/**
 * Only editors translate for Russia.
 */
final class BottlePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function update(User $user, Bottle $bottle): bool
    {
        return true;
    }

    public function translate(User $user, Bottle $bottle, string $locale, ?Coordinate $position = null): bool
    {
        return $position?->has('market') && $position->get('market') === 'russia' ? $user->can_edit : true;
    }
}
