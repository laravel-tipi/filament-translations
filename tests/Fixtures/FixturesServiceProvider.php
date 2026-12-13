<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Fixtures;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Bottle;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Region;
use Tipi\Translations\Filament\Tests\Fixtures\Models\Wine;

/**
 * What an application adds around the panels: the fixture policies and
 * the public site. Configuration stays with the application.
 */
final class FixturesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Wine::class, WinePolicy::class);
        Gate::policy(Bottle::class, BottlePolicy::class);
        Gate::policy(Region::class, RegionPolicy::class);

        PublicSite::routes();
    }
}
