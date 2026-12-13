<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament;

use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Tipi\Translations\Filament\Commands\TranslationProgressCommand;

/**
 * The package has no configuration of its own: editor settings belong to
 * a panel (FilamentTranslationsPlugin), a resource (Translatable) or an
 * action (TranslateAction), and storage belongs to Translations and
 * Localization.
 *
 * Nothing here resolves a Localization or Translations service, so
 * requests outside Filament panels never load or query anything of this
 * package.
 */
final class FilamentTranslationsServiceProvider extends PackageServiceProvider
{
    public const string NAMESPACE = 'tipi-filament-translations';

    public function configurePackage(Package $package): void
    {
        // The name is also the view and translation namespace and the
        // prefix of the publish tags (tipi-filament-translations-views,
        // tipi-filament-translations-translations).
        $package
            ->name(self::NAMESPACE)
            ->hasViews()
            ->hasTranslations()
            ->hasCommand(TranslationProgressCommand::class);
    }

    public function packageBooted(): void
    {
        // Filament publishes it with filament:assets and loads it on panel
        // pages only.
        FilamentAsset::register([
            Css::make(self::NAMESPACE, __DIR__.'/../resources/css/translations.css'),
        ], package: 'laravel-tipi/filament-translations');
    }
}
