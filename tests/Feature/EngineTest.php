<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tipi\Translations\Filament\Tests\TestCase;

/*
 | The suite runs on the engine FILAMENT_TRANSLATIONS_TEST_DB names, at a
 | version the Tipi packages support: a misconfigured run fails instead of
 | testing something else.
 */

it('runs on the named engine at a supported version', function (): void {
    $engine = TestCase::engine();

    foreach (['testing', 'secondary'] as $connection) {
        $db = DB::connection($connection);

        expect($db->getDriverName())->toBe($engine);

        $version = (string) match ($engine) {
            'sqlite' => $db->scalar('select sqlite_version()'),
            'mysql' => $db->scalar('select version()'),
            'pgsql' => $db->scalar('show server_version'),
        };

        $minimum = ['sqlite' => '3.37.0', 'mysql' => '8.4.0', 'pgsql' => '15.0'][$engine];

        expect(version_compare(preg_replace('/^(\d+(\.\d+)*).*$/', '$1', $version), $minimum, '>='))->toBeTrue("{$engine} {$version} is older than {$minimum}.");

        if ($engine === 'mysql') {
            // MySQL 8.4 is the supported release; MariaDB reports itself in the version.
            expect($version)->toStartWith('8.4.')->not->toContain('MariaDB');
        }
    }
});
