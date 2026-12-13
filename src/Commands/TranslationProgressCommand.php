<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Commands;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Console\Command;
use Tipi\Translations\Filament\Support\Introspection;
use Tipi\Translations\Filament\Support\ProgressReport;

/**
 * Prints each translatable resource's progress per locale, and with
 * --warm stores it for TranslationProgressWidget, so the dashboard never
 * counts while someone waits:
 *
 *     Schedule::command('translations:progress --warm')->everyTenMinutes();
 *
 * The command (translations:progress) is the public API, not the class.
 *
 * @internal
 */
final class TranslationProgressCommand extends Command
{
    protected $signature = 'translations:progress
        {--warm : Store the counts for the dashboard widget}
        {--cache-for=600 : Seconds the stored counts are kept}
        {--resource=* : Only these resources (class names)}
        {--position=* : A position, as dimension:value (market:russia)}';

    protected $description = 'Count translation progress per resource and locale, and store it for the dashboard widget';

    public function handle(): int
    {
        $position = [];

        foreach ((array) $this->option('position') as $option) {
            [$dimension, $value] = array_pad(explode(':', (string) $option, 2), 2, '');

            if ($dimension !== '' && $value !== '') {
                $position[$dimension] = $value;
            }
        }

        $resources = $this->resources();

        if ($resources === []) {
            $this->components->info('No translatable resources.');

            return self::SUCCESS;
        }

        foreach ($resources as $resource) {
            $report = $this->option('warm')
                ? ProgressReport::of($resource, $position, max(1, (int) $this->option('cache-for')), fresh: true)
                : ProgressReport::compute($resource, $position);

            $this->components->twoColumnDetail("<fg=green;options=bold>{$resource}</>", $report['total'].' records');

            foreach ($report['locales'] as $locale => $counts) {
                $this->components->twoColumnDetail($locale, "{$counts['complete']} complete, {$counts['outdated']} outdated");
            }
        }

        if ($this->option('warm')) {
            $this->components->info('Stored for the dashboard widget.');
        }

        return self::SUCCESS;
    }

    /**
     * @return list<class-string<resource>>
     */
    private function resources(): array
    {
        $only = array_filter((array) $this->option('resource'), is_string(...));
        $resources = [];

        foreach (Filament::getPanels() as $panel) {
            foreach ($panel->getResources() as $resource) {
                if (Introspection::isTranslatable($resource) && ($only === [] || in_array($resource, $only, true))) {
                    $resources[$resource] = true;
                }
            }
        }

        return array_keys($resources);
    }
}
