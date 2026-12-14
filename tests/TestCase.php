<?php

declare(strict_types=1);

namespace Tipi\Translations\Filament\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\Facades\Filament;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Livewire\ComponentHookRegistry;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;
use StijnVanouplines\BladeCountryFlags\BladeCountryFlagsServiceProvider;
use Tipi\ContentDimensions\ContentDimensionsServiceProvider;
use Tipi\DbSchema\DbSchemaServiceProvider;
use Tipi\Localization\Actions\CreateLocale;
use Tipi\Localization\Data\CreateLocaleData;
use Tipi\Localization\Filament\FilamentLocalizationServiceProvider;
use Tipi\Localization\LocalizationServiceProvider;
use Tipi\Localization\Models\Locale;
use Tipi\Localization\Models\LocaleContext;
use Tipi\Support\Enums\TextDirection;
use Tipi\Translations\Filament\FilamentTranslationsServiceProvider;
use Tipi\Translations\Filament\Tests\Fixtures\AdminPanelProvider;
use Tipi\Translations\Filament\Tests\Fixtures\Dimensions\MarketDimension;
use Tipi\Translations\Filament\Tests\Fixtures\EditorSettings;
use Tipi\Translations\Filament\Tests\Fixtures\FixturesServiceProvider;
use Tipi\Translations\Filament\Tests\Fixtures\LockInterceptor;
use Tipi\Translations\Filament\Tests\Fixtures\Models\User;
use Tipi\Translations\Filament\Tests\Fixtures\PartnersPanelProvider;
use Tipi\Translations\Filament\Tests\Fixtures\TranslatorsPanelProvider;
use Tipi\Translations\TranslationsServiceProvider;

/**
 * Locales, in display order (database locales driver, the default):
 *
 * - en English (global default), ka Georgian, de German, ar Arabic (RTL),
 *   all active; fr French, inactive.
 *
 * With the "config" locales driver, which has no inactive locales, French
 * is left out.
 *
 * Contexts (declared in the configuration, whatever the contexts driver):
 * "web" (default context, every active locale) is where content is
 * published; "admin" (en, ka; default ka) is the admin panel's interface
 * context.
 *
 * Panels: "admin" at /admin (context "admin"), "partners" at /partners,
 * "translators" at /translators (context "admin", through the Filament
 * Localization plugin).
 *
 * The engine is SQLite in memory unless FILAMENT_TRANSLATIONS_TEST_DB is
 * "mysql" or "pgsql" (see engine()). Every test starts from empty
 * databases with the tables an application would have: migrations that
 * DB Schema generates (schema:generate) from Localization's schemas,
 * content-dimensions' shared table and Translations' translation states
 * (both enabled) and the fixture schemas (tests/Fixtures/Schemas), then
 * migrate. An unreachable server fails the tests; nothing is skipped.
 */
abstract class TestCase extends Orchestra
{
    public const array ENGINES = ['sqlite', 'mysql', 'pgsql'];

    /**
     * Generated migration directories, by engine and configuration.
     *
     * @var array<string, string>
     */
    private static array $generated = [];

    /**
     * Localization's storage drivers and models. Change them with
     * useLocalization().
     *
     * @var array{locales: 'config'|'database', contexts: 'config'|'database', locale_model: class-string<Locale>, context_model: class-string<LocaleContext>}
     */
    protected array $localization = [
        'locales' => 'database',
        'contexts' => 'config',
        'locale_model' => Locale::class,
        'context_model' => LocaleContext::class,
    ];

    /**
     * Options below tipi.translations, by dotted key, on top of the
     * package tables enabled. "shared.*" options are content-dimensions'
     * (tipi.content-dimensions.shared), "workflow.*" this package's
     * (tipi.filament-translations.workflow). Change them with
     * useTranslations().
     *
     * @var array<string, mixed>
     */
    protected array $translations = [];

    protected function getPackageProviders($app): array
    {
        return [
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
            // After Filament, as package discovery orders them in an app:
            // Livewire wires up the component hooks registered before it
            // boots, Filament's partial rendering among them.
            LivewireServiceProvider::class,
            DbSchemaServiceProvider::class,
            LocalizationServiceProvider::class,
            ContentDimensionsServiceProvider::class,
            TranslationsServiceProvider::class,
            FilamentTranslationsServiceProvider::class,
            BladeCountryFlagsServiceProvider::class,
            FilamentLocalizationServiceProvider::class,
            AdminPanelProvider::class,
            PartnersPanelProvider::class,
            TranslatorsPanelProvider::class,
            FixturesServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $config = $app['config'];

        $config->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
        $config->set('auth.providers.users.model', User::class);
        // The database holds the tables of the packages and fixtures only.
        $config->set('cache.default', 'array');
        // Database notifications are queued: sent at once.
        $config->set('queue.default', 'sync');
        $config->set('session.driver', 'array');
        $config->set('database.default', 'testing');
        $config->set('database.connections.testing', self::connection('testing'));
        $config->set('database.connections.secondary', self::connection('secondary'));

        $config->set('tipi.localization.locales', [
            'driver' => $this->localization['locales'],
            'default' => 'en',
            'definitions' => [
                ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'native_abbreviation' => 'EN', 'country_code' => 'GB'],
                ['code' => 'ka', 'name' => 'Georgian', 'native_name' => 'ქართული', 'country_code' => 'GE'],
                ['code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch', 'country_code' => 'DE'],
                ['code' => 'ar', 'name' => 'Arabic', 'native_name' => 'العربية', 'text_direction' => 'rtl'],
            ],
        ]);
        $config->set('tipi.localization.contexts', [
            'driver' => $this->localization['contexts'],
            'default' => 'web',
            'definitions' => [
                'web' => ['locales' => '*'],
                'admin' => ['locales' => ['en', 'ka'], 'default' => 'ka'],
            ],
        ]);
        $config->set('tipi.localization.database.models', [
            'locale' => $this->localization['locale_model'],
            'context' => $this->localization['context_model'],
        ]);

        // Bottles vary by market too.
        $config->set('tipi.content-dimensions.dimensions', [MarketDimension::class]);

        // The package tables, which the fixture models use, are opt-in:
        // the shared table is content-dimensions', the workflow tables
        // (assignments, reviews) this package's.
        foreach (['shared.register_schema' => true, 'states.register_schema' => true, 'workflow.tables' => true, ...$this->translations] as $option => $value) {
            $config->set(match (true) {
                str_starts_with($option, 'shared.') => "tipi.content-dimensions.{$option}",
                str_starts_with($option, 'workflow.') => "tipi.filament-translations.{$option}",
                default => "tipi.translations.{$option}",
            }, $value);
        }

        // DB Schema generates the migrations into a directory of this
        // process, once per engine and configuration.
        $directory = $this->schemaDirectory();

        $config->set('tipi.db-schema.discover', [__DIR__.'/Fixtures/Schemas' => 'Tipi\\Translations\\Filament\\Tests\\Fixtures\\Schemas']);
        $config->set('tipi.db-schema.paths', [
            'snapshots' => "{$directory}/schemas",
            'migrations' => "{$directory}/migrations",
            'lock' => "{$directory}/schema-generate.lock",
        ]);
    }

    /**
     * The engine of the test run: "sqlite" (in memory, the default),
     * "mysql" or "pgsql". Any other value fails, so a typo can't fall back
     * to SQLite. Servers are configured with FILAMENT_TRANSLATIONS_TEST_DB_HOST,
     * _PORT, _DATABASE, _USERNAME and _PASSWORD; the "secondary" connection
     * uses the database "{database}_secondary", which must exist.
     */
    public static function engine(): string
    {
        $engine = getenv('FILAMENT_TRANSLATIONS_TEST_DB');

        if ($engine === false) {
            return 'sqlite';
        }

        if (! in_array($engine, self::ENGINES, true)) {
            throw new InvalidArgumentException("FILAMENT_TRANSLATIONS_TEST_DB must be sqlite, mysql or pgsql, [{$engine}] given.");
        }

        return $engine;
    }

    /**
     * @return array<string, mixed>
     */
    public static function connection(string $name): array
    {
        $driver = self::engine();

        if ($driver === 'sqlite') {
            return ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true];
        }

        $database = getenv('FILAMENT_TRANSLATIONS_TEST_DB_DATABASE') ?: 'tipi_filament_translations';

        return [
            'driver' => $driver,
            'host' => getenv('FILAMENT_TRANSLATIONS_TEST_DB_HOST') ?: '127.0.0.1',
            'port' => getenv('FILAMENT_TRANSLATIONS_TEST_DB_PORT') ?: ($driver === 'pgsql' ? '5432' : '3306'),
            'database' => $name === 'secondary' ? "{$database}_secondary" : $database,
            'username' => getenv('FILAMENT_TRANSLATIONS_TEST_DB_USERNAME') ?: ($driver === 'pgsql' ? 'postgres' : 'root'),
            'password' => getenv('FILAMENT_TRANSLATIONS_TEST_DB_PASSWORD') ?: '',
            'charset' => $driver === 'pgsql' ? 'utf8' : 'utf8mb4',
            'collation' => $driver === 'pgsql' ? null : 'utf8mb4_unicode_ci',
            'prefix' => '',
            'search_path' => 'public',
            'strict' => true,
        ];
    }

    /**
     * Every test starts from empty databases, then runs the migrations DB
     * Schema generated for the configuration (once per process).
     */
    protected function defineDatabaseMigrations(): void
    {
        if (self::engine() !== 'sqlite') {
            foreach (['testing', 'secondary'] as $connection) {
                $this->artisan('db:wipe', ['--database' => $connection, '--force' => true])->assertSuccessful();
            }
        }

        $directory = $this->schemaDirectory();

        if (! isset(self::$generated[$directory])) {
            // The command's output tells why it failed.
            $this->assertSame(0, Artisan::call('schema:generate', ['--no-interaction' => true]), Artisan::output());

            self::$generated[$directory] = "{$directory}/migrations";
        }

        $this->artisan('migrate', ['--path' => self::$generated[$directory], '--realpath' => true, '--force' => true])->assertSuccessful();
    }

    /**
     * Every test boots like a new request: without the Livewire component
     * hooks a previous test's application registered. (They're static, so
     * they would otherwise mask hooks this application fails to wire up.)
     */
    protected function refreshApplication(): void
    {
        (fn () => static::$componentHooks = [])->bindTo(null, ComponentHookRegistry::class)();

        parent::refreshApplication();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepare();
    }

    /**
     * Start a new application with other Localization drivers or models.
     * The database is prepared again and the locales seeded.
     *
     * @param  'config'|'database'  $locales
     * @param  'config'|'database'  $contexts
     * @param  class-string<Locale>  $localeModel
     * @param  class-string<LocaleContext>  $contextModel
     */
    public function useLocalization(
        string $locales = 'database',
        string $contexts = 'database',
        string $localeModel = Locale::class,
        string $contextModel = LocaleContext::class,
    ): void {
        $this->localization = [
            'locales' => $locales,
            'contexts' => $contexts,
            'locale_model' => $localeModel,
            'context_model' => $contextModel,
        ];

        $this->reloadApplication();
        $this->prepare();
    }

    /**
     * Start a new application with other Translations options (dotted keys
     * below tipi.translations: custom models, tables and connections).
     * The database is prepared again and the locales seeded.
     *
     * @param  array<string, mixed>  $options
     */
    public function useTranslations(array $options): void
    {
        $this->translations = $options;

        $this->reloadApplication();
        $this->prepare();
    }

    /**
     * Seed the locales and enter the admin panel, as a request to it would.
     */
    private function prepare(): void
    {
        EditorSettings::reset();
        LockInterceptor::reset();

        $this->seedLocales();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    /**
     * The locales of the class comment, through Localization's CreateLocale
     * action ("database" locales driver only).
     */
    private function seedLocales(): void
    {
        if ($this->localization['locales'] !== 'database') {
            return;
        }

        $create = $this->app->make(CreateLocale::class);

        $create->execute(new CreateLocaleData(code: 'en', name: 'English', nativeName: 'English', nativeAbbreviation: 'EN', countryCode: 'GB'));
        $create->execute(new CreateLocaleData(code: 'ka', name: 'Georgian', nativeName: 'ქართული', countryCode: 'GE', active: true));
        $create->execute(new CreateLocaleData(code: 'de', name: 'German', nativeName: 'Deutsch', countryCode: 'DE', active: true));
        $create->execute(new CreateLocaleData(code: 'ar', name: 'Arabic', nativeName: 'العربية', textDirection: TextDirection::Rtl, active: true));
        $create->execute(new CreateLocaleData(code: 'fr', name: 'French', nativeName: 'Français', countryCode: 'FR'));
    }

    /**
     * The DB Schema directory of the current engine and configuration.
     */
    private function schemaDirectory(): string
    {
        static $directories = [];

        $key = self::engine().':'.json_encode([$this->localization, $this->translations], JSON_THROW_ON_ERROR);

        if (! isset($directories[$key])) {
            $directories[$key] = self::temporaryDirectory();
            File::ensureDirectoryExists("{$directories[$key]}/migrations");
        }

        return $directories[$key];
    }

    /**
     * A new directory below this process's temporary directory, which is
     * removed when the process ends.
     */
    public static function temporaryDirectory(): string
    {
        static $root = null;

        if ($root === null) {
            $root = sys_get_temp_dir().'/tipi-filament-translations-tests-'.getmypid().'-'.bin2hex(random_bytes(4));
            register_shutdown_function(static fn () => (new Filesystem)->deleteDirectory($root));
        }

        $directory = $root.'/'.bin2hex(random_bytes(6));

        File::ensureDirectoryExists($directory);

        return $directory;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function signIn(array $attributes = []): User
    {
        $user = User::query()->create([
            'name' => 'Editor',
            'email' => uniqid('editor', true).'@example.com',
            'password' => 'secret',
            ...$attributes,
        ]);

        $user->refresh();
        $this->actingAs($user);

        return $user;
    }
}
