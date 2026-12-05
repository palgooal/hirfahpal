<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * DB-FIX-01 on MySQL/MariaDB: every scenario of AccountPhoneUniqueMigrationTestCase.
 *
 * Runs only against an isolated, throwaway MySQL database named hirfah_fk_test_* passed in CATEGORY_FK_MYSQL_DATABASE
 * (the project's MySQL test variable; connection settings otherwise come from the mysql connection, whose database is
 * never used). The database is wiped before each test. Skipped otherwise, so the regular suite and the development
 * database are never touched.
 */
class AccountPhoneUniqueMigrationMySqlTest extends AccountPhoneUniqueMigrationTestCase
{
    private const PROTECTED = ['multi_vendor_commerce', 'hirfah_fk_test_ordbe001', 'hirfah_fk_test_e2mvp'];

    protected function prepareIsolatedDatabase(): void
    {
        $database = (string) env('CATEGORY_FK_MYSQL_DATABASE', '');

        if ($database === '') {
            $this->markTestSkipped('Set CATEGORY_FK_MYSQL_DATABASE to an isolated MySQL database (hirfah_fk_test_*) to run.');
        }

        if (! str_starts_with($database, 'hirfah_fk_test_') || in_array($database, self::PROTECTED, true)) {
            $this->fail('Refusing to run: the database must be a new hirfah_fk_test_* database, never a protected one.');
        }

        config(['database.connections.'.self::CONNECTION => array_merge(config('database.connections.mysql'), ['url' => null, 'database' => $database])]);
        DB::purge(self::CONNECTION);
        $this->assertSame($database, DB::connection(self::CONNECTION)->selectOne('SELECT DATABASE() AS d')->d);

        Artisan::call('db:wipe', ['--database' => self::CONNECTION, '--force' => true]);
        $this->assertSame([], DB::connection(self::CONNECTION)->getSchemaBuilder()->getTableListing($database, false), 'The isolated database starts empty.');
    }
}
