<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament;

use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Tipi\DbSchema\SchemaRegistry;
use Tipi\Translations\Config\PolymorphicConfig;
use Tipi\Translations\Filament\Commands\TranslationProgressCommand;
use Tipi\Translations\Filament\Workflow\Schemas\WorkflowTables;
use Tipi\Translations\Filament\Workflow\WorkflowConfig;

/**
 * The package's configuration covers its own tables only (workflow):
 * editor settings belong to a panel (FilamentTranslationsPlugin), a
 * resource (Translatable) or an action (TranslateAction), and the other
 * storage belongs to Translations and Localization.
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
            ->hasConfigFile('tipi/filament-translations')
            ->hasTranslations()
            ->hasCommand(TranslationProgressCommand::class);
    }

    public function packageRegistered(): void
    {
        // The workflow tables, registered with DB Schema when one of its
        // commands resolves the registry; ordinary requests never run this.
        $this->callAfterResolving(SchemaRegistry::class, static function (SchemaRegistry $registry): void {
            if (WorkflowConfig::current()->tables) {
                foreach (WorkflowTables::schemas(resolve(PolymorphicConfig::class)->resolvedKeyType()) as $schema) {
                    $registry->register($schema);
                }
            }
        });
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
