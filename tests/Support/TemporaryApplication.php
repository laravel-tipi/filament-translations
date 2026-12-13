<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests\Support;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Support\Facades\File;
use Livewire\LivewireServiceProvider;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;
use Symfony\Component\Process\Process;
use Tipi\ContentDimensions\ContentDimensionsServiceProvider;
use Tipi\DbSchema\DbSchemaServiceProvider;
use Tipi\Localization\Config\LocalizationConfig;
use Tipi\Localization\LocaleContexts;
use Tipi\Localization\LocaleRegistry;
use Tipi\Localization\Localization;
use Tipi\Localization\LocalizationServiceProvider;
use Tipi\Translations\Config\TranslationsConfig;
use Tipi\Translations\Contracts\FallbackPolicy;
use Tipi\Translations\Filament\FilamentTranslationsServiceProvider;
use Tipi\Translations\Filament\Tests\Fixtures\AdminPanelProvider;
use Tipi\Translations\Filament\Tests\Fixtures\FixturesServiceProvider;
use Tipi\Translations\Filament\Tests\Fixtures\PartnersPanelProvider;
use Tipi\Translations\Filament\Tests\TestCase;
use Tipi\Translations\TranslationsServiceProvider;

/**
 * A minimal Laravel application in a temporary directory, with Filament,
 * DB Schema, Localization, content-dimensions, Translations and this package, and two panels
 * of the test fixtures ("admin" and "partners"). It runs in separate
 * processes: "php artisan" (so config:cache and route:cache are real) and
 * a probe that handles one HTTP request and reports what it loaded and
 * queried.
 */
final class TemporaryApplication
{
    private const array PROVIDERS = [
        BladeCaptureDirectiveServiceProvider::class,
        BladeHeroiconsServiceProvider::class,
        BladeIconsServiceProvider::class,
        SupportServiceProvider::class,
        ActionsServiceProvider::class,
        FormsServiceProvider::class,
        InfolistsServiceProvider::class,
        NotificationsServiceProvider::class,
        SchemasServiceProvider::class,
        TablesServiceProvider::class,
        WidgetsServiceProvider::class,
        FilamentServiceProvider::class,
        LivewireServiceProvider::class,
        DbSchemaServiceProvider::class,
        LocalizationServiceProvider::class,
        ContentDimensionsServiceProvider::class,
        TranslationsServiceProvider::class,
        FilamentTranslationsServiceProvider::class,
        FixturesServiceProvider::class,
        AdminPanelProvider::class,
        PartnersPanelProvider::class,
    ];

    /**
     * Services of Localization and Translations a request may resolve.
     */
    public const array SERVICES = [
        LocalizationConfig::class,
        LocaleRegistry::class,
        LocaleContexts::class,
        Localization::class,
        TranslationsConfig::class,
        FallbackPolicy::class,
    ];

    private function __construct(public readonly string $path) {}

    /**
     * An application with database locales, configured contexts ("web":
     * every locale; "admin": en and ka), both Translations tables and the
     * fixture tables, created with schema:generate and migrate, and seeded
     * with en (default), ka and de, a user and a wine.
     */
    public static function prepared(): self
    {
        $app = self::create();

        foreach ([['artisan', 'schema:generate'], ['artisan', 'migrate', '--force'], ['seed.php']] as $command) {
            [$status, $output] = $command[0] === 'artisan' ? $app->artisan(...array_slice($command, 1)) : $app->php(...$command);

            if ($status !== 0) {
                throw new \RuntimeException(implode(' ', $command).' failed: '.$output);
            }
        }

        return $app;
    }

    public static function create(): self
    {
        $app = new self(TestCase::temporaryDirectory().'/app');
        $vendor = dirname(__DIR__, 2).'/vendor/autoload.php';
        $fixtures = dirname(__DIR__).'/Fixtures/Schemas';
        $providers = implode(', ', array_map(fn (string $provider): string => '\\'.$provider.'::class', self::PROVIDERS));
        $services = implode(', ', array_map(fn (string $service): string => '\\'.$service.'::class', self::SERVICES));

        foreach (['bootstrap/cache', 'config/tipi', 'database/migrations', 'database/schemas', 'routes', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $directory) {
            File::ensureDirectoryExists("{$app->path}/{$directory}");
        }

        $app->put('bootstrap/app.php', <<<PHP
            <?php

            require '{$vendor}';

            return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))
                ->withRouting(web: __DIR__.'/../routes/web.php')
                ->withProviders([{$providers}], withBootstrapProviders: false)
                ->withMiddleware()
                ->withExceptions()
                ->create();
            PHP);

        $app->put('artisan', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';

            exit($app->handleCommand(new Symfony\Component\Console\Input\ArgvInput));
            PHP);

        $app->put('routes/web.php', <<<'PHP'
            <?php

            Illuminate\Support\Facades\Route::middleware('web')->get('/plain', Tipi\Translations\Filament\Tests\Fixtures\PlainController::class);
            PHP);

        $app->put('seed.php', <<<'PHP'
            <?php

            $app = require __DIR__.'/bootstrap/app.php';
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

            $create = $app->make(Tipi\Localization\Actions\CreateLocale::class);
            $create->execute(new Tipi\Localization\Data\CreateLocaleData(code: 'en', name: 'English', nativeName: 'English'));
            $create->execute(new Tipi\Localization\Data\CreateLocaleData(code: 'ka', name: 'Georgian', nativeName: 'ქართული', active: true));
            $create->execute(new Tipi\Localization\Data\CreateLocaleData(code: 'de', name: 'German', nativeName: 'Deutsch', active: true));

            Tipi\Translations\Filament\Tests\Fixtures\Models\User::query()->create(['name' => 'Editor', 'email' => 'editor@example.com', 'password' => 'secret']);

            $wine = new Tipi\Translations\Filament\Tests\Fixtures\Models\Wine(['slug' => 'saperavi']);
            $wine->fillTranslations(['en' => ['name' => 'Saperavi', 'description' => '<p>Dry red.</p>'], 'ka' => ['name' => 'საფერავი']])->save();
            PHP);

        // php probe.php {uri} [{accept-language}] [{user id}]
        $app->put('probe.php', <<<PHP
            <?php

            \$app = require __DIR__.'/bootstrap/app.php';

            \$queries = [];
            \$app->make('events')->listen(Illuminate\Database\Events\QueryExecuted::class, function (\$event) use (&\$queries): void {
                \$queries[] = \$event->sql;
            });

            if (isset(\$argv[3])) {
                \$app->booted(fn (\$app) => \$app['auth']->guard('web')->setUser(Tipi\Translations\Filament\Tests\Fixtures\Models\User::query()->findOrFail(\$argv[3])));
            }

            \$kernel = \$app->make(Illuminate\Contracts\Http\Kernel::class);
            \$response = \$kernel->handle(Illuminate\Http\Request::create(\$argv[1], 'GET', server: ['HTTP_ACCEPT_LANGUAGE' => \$argv[2] ?? 'en']));
            \$content = (string) \$response->getContent();

            preg_match('/<html\s+lang="([^"]*)"/', \$content, \$lang);

            echo json_encode([
                'config_cached' => \$app->configurationIsCached(),
                'routes_cached' => \$app->routesAreCached(),
                'status' => \$response->getStatusCode(),
                'lang' => \$lang[1] ?? null,
                'content' => \$content,
                'error' => isset(\$response->exception) ? get_class(\$response->exception).': '.\$response->exception->getMessage() : null,
                'queries' => \$queries,
                'connections' => array_keys(\$app['db']->getConnections()),
                'resolved' => array_values(array_filter([{$services}], fn (string \$abstract): bool => \$app->resolved(\$abstract))),
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
            PHP);

        $app->put('config/app.php', "<?php\n\nreturn ['key' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=', 'env' => 'production', 'debug' => true];\n");
        $app->put('config/auth.php', "<?php\n\nreturn ['providers' => ['users' => ['driver' => 'eloquent', 'model' => Tipi\\Translations\\Filament\\Tests\\Fixtures\\Models\\User::class]]];\n");
        $app->put('config/cache.php', "<?php\n\nreturn ['default' => 'array'];\n");
        $app->put('config/database.php', "<?php\n\nreturn ['default' => 'sqlite', 'connections' => ['sqlite' => ['driver' => 'sqlite', 'database' => database_path('database.sqlite'), 'prefix' => '', 'foreign_key_constraints' => true], 'secondary' => ['driver' => 'sqlite', 'database' => database_path('secondary.sqlite'), 'prefix' => '', 'foreign_key_constraints' => true]], 'migrations' => ['table' => 'migrations']];\n");
        $app->put('config/session.php', "<?php\n\nreturn ['driver' => 'array'];\n");
        $app->put('config/tipi/localization.php', '<?php return '.var_export([
            'locales' => ['driver' => 'database'],
            'contexts' => [
                'driver' => 'config',
                'default' => 'web',
                'definitions' => [
                    'web' => ['locales' => '*'],
                    'admin' => ['locales' => ['en', 'ka'], 'default' => 'ka'],
                ],
            ],
        ], true).";\n");
        $app->put('config/tipi/content-dimensions.php', '<?php return '.var_export([
            'shared' => ['register_schema' => true],
        ], true).";\n");
        $app->put('config/tipi/translations.php', '<?php return '.var_export([
            'states' => ['register_schema' => true],
        ], true).";\n");
        $app->put('config/tipi/db-schema.php', '<?php return '.var_export([
            'discover' => [$fixtures => 'Tipi\\Translations\\Filament\\Tests\\Fixtures\\Schemas'],
        ], true).";\n");
        $app->put('database/database.sqlite', '');
        $app->put('database/secondary.sqlite', '');
        $app->put('composer.json', '{"autoload": {"psr-4": {"App\\\\": "app/"}}}');

        return $app;
    }

    /**
     * @return array{0: int, 1: string} The exit code and the output.
     */
    public function artisan(string ...$arguments): array
    {
        return $this->php('artisan', ...$arguments, ...['--no-interaction']);
    }

    /**
     * @return array{0: int, 1: string} The exit code and the output.
     */
    public function php(string ...$arguments): array
    {
        $process = new Process([PHP_BINARY, ...$arguments], $this->path);
        $process->setTimeout(120);
        $process->run();

        return [(int) $process->getExitCode(), $process->getOutput().$process->getErrorOutput()];
    }

    /**
     * Handle one GET request in a new process, as the given user.
     *
     * @return array<string, mixed>
     */
    public function probe(string $uri, string $acceptLanguage = 'en', ?int $user = null): array
    {
        $process = new Process([PHP_BINARY, 'probe.php', $uri, $acceptLanguage, ...($user === null ? [] : [(string) $user])], $this->path);
        $process->setTimeout(120);
        $process->mustRun();

        return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    }

    public function put(string $file, string $contents): void
    {
        File::put("{$this->path}/{$file}", $contents);
    }
}
