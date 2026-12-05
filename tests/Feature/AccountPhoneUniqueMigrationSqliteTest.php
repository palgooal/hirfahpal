<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;

/**
 * DB-FIX-01 on SQLite: every scenario of AccountPhoneUniqueMigrationTestCase against a throwaway SQLite file created
 * for each test in the system temp directory and deleted afterwards. Always runs.
 */
class AccountPhoneUniqueMigrationSqliteTest extends AccountPhoneUniqueMigrationTestCase
{
    private string $path = '';

    protected function prepareIsolatedDatabase(): void
    {
        $this->path = tempnam(sys_get_temp_dir(), 'hirfah_phone_migration_');

        config(['database.connections.'.self::CONNECTION => [
            'driver' => 'sqlite',
            'database' => $this->path,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::purge(self::CONNECTION);
    }

    protected function tearDown(): void
    {
        DB::purge(self::CONNECTION);

        if ($this->path !== '' && is_file($this->path)) {
            unlink($this->path);
        }

        parent::tearDown();
    }
}
