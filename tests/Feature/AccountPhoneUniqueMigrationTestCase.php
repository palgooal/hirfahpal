<?php

namespace Tests\Feature;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

/**
 * DB-FIX-01: 2026_12_02_000000_drop_unique_indexes_from_account_phones through the real migrate and migrate:rollback
 * commands, on a fresh chain, on the historical chain (owners created, then renamed to customers), and on the partial
 * state left by the original migration's failed run. After up() each account table has no unique phone index and one
 * plain phone index: an existing one reused, or {table}_phone_lookup_index (owned, and the only one down() removes).
 * Each engine runs it against its own isolated database through CONNECTION; the application's database is never used.
 */
abstract class AccountPhoneUniqueMigrationTestCase extends TestCase
{
    protected const CONNECTION = 'account_phone_migration';

    private const MIGRATION = '2026_12_02_000000_drop_unique_indexes_from_account_phones';

    private const TABLES = ['users', 'customers', 'admins', 'vendors', 'delivery_drivers'];

    private const UNIQUE = [
        'users' => ['users_phone_unique'],
        'customers' => ['customers_phone_unique'],
        'admins' => ['admins_phone_unique'],
        'vendors' => ['vendors_phone_unique'],
        'delivery_drivers' => ['delivery_drivers_phone_unique'],
    ];

    private const LOOKUP = [
        'users' => ['users_phone_lookup_index'],
        'customers' => ['customers_phone_lookup_index'],
        'admins' => ['admins_phone_lookup_index'],
        'vendors' => ['vendors_phone_lookup_index'],
        'delivery_drivers' => ['delivery_drivers_phone_lookup_index'],
    ];

    private const NONE = ['users' => [], 'customers' => [], 'admins' => [], 'vendors' => [], 'delivery_drivers' => []];

    /** @var list<string> DDL issued on the isolated connection while recording */
    private array $ddl = [];

    private bool $recording = false;

    /** Points CONNECTION at an empty, isolated database of the engine under test. */
    abstract protected function prepareIsolatedDatabase(): void;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareIsolatedDatabase();

        Event::listen(QueryExecuted::class, function (QueryExecuted $query): void {
            if ($this->recording && $query->connectionName === self::CONNECTION
                && preg_match('/^\s*(alter|create|drop)\b/i', $query->sql)) {
                $this->ddl[] = $query->sql;
            }
        });
    }

    public function test_db_ac01_ac04_fresh_chain_succeeds_and_swaps_the_standard_indexes(): void
    {
        $this->migrateChainWithoutTarget(legacyOwners: false);
        $this->assertSame(self::UNIQUE, $this->phoneUniques(), 'The fresh chain creates the standard names.');
        $this->assertSame(self::NONE, $this->phonePlain());
        $before = $this->schema();
        $this->seedAccounts();
        $data = $this->data();

        $this->recording = true;
        $this->migrateTarget();
        $this->recording = false;

        $this->assertSame(self::NONE, $this->phoneUniques());
        $this->assertSame(self::LOOKUP, $this->phonePlain());
        $this->assertSame($this->afterUp($before), $this->schema(), 'Only the phone indexes changed.');
        $this->assertSame($data, $this->data());
        $this->assertTargetRecorded();
        if ($this->isMySql()) {
            $this->assertCount(5, $this->ddl, 'One ALTER TABLE per table: '.implode(' | ', $this->ddl));
            foreach ($this->ddl as $sql) {
                $this->assertMatchesRegularExpression('/^alter table .* drop index `\w+_phone_unique`, add index `\w+_phone_lookup_index` \(`phone`\)$/i', $sql);
            }
        }

        $this->rollbackTarget();
        $this->assertSame(self::UNIQUE, $this->phoneUniques(), 'Rollback restores customers_phone_unique.');
        $this->assertSame(self::NONE, $this->phonePlain(), 'Rollback removes the owned lookup indexes.');
        $this->assertSame($before, $this->schema());
        $this->assertSame($data, $this->data());
        $this->assertTargetNotRecorded();
    }

    public function test_db_ac01_plain_migrate_from_an_empty_database_succeeds(): void
    {
        $this->artisanOk('migrate');

        $this->assertSame(self::NONE, $this->phoneUniques());
        $this->assertSame(self::LOOKUP, $this->phonePlain());
        $this->assertTargetRecorded();
        $this->assertSame([], $this->pendingMigrations());
    }

    public function test_db_ac02_ac03_upgrade_from_the_historical_schema_removes_owners_phone_unique(): void
    {
        $this->migrateChainWithoutTarget(legacyOwners: true);
        $this->assertSame(['owners_phone_unique'], $this->phoneUniques()['customers'], 'The historical chain keeps the legacy name.');
        $this->assertContains('owners_email_unique', array_keys($this->schema()['customers']['indexes']));
        $before = $this->schema();
        $this->seedAccounts();
        $data = $this->data();

        $this->migrateTarget();

        $this->assertSame(self::NONE, $this->phoneUniques());
        $this->assertSame(self::LOOKUP, $this->phonePlain());
        $this->assertSame($this->afterUp($before), $this->schema());
        $this->assertSame($data, $this->data());
        $this->assertTargetRecorded();
    }

    public function test_db_ac05_recovers_from_the_partially_applied_state_of_the_failed_run(): void
    {
        // The failed run: users_phone_unique dropped (and committed), then the error on customers, no migration row.
        $this->migrateChainWithoutTarget(legacyOwners: true);
        $this->seedAccounts();
        $this->builder()->table('users', fn ($table) => $table->dropUnique('users_phone_unique'));
        $this->assertSame([], $this->phoneUniques()['users']);
        $this->assertSame(['owners_phone_unique'], $this->phoneUniques()['customers']);
        $this->assertTargetNotRecorded();
        $before = $this->schema();
        $data = $this->data();

        $this->recording = true;
        $this->migrateTarget();
        $this->recording = false;

        $this->assertSame(self::NONE, $this->phoneUniques());
        $this->assertSame(self::LOOKUP, $this->phonePlain());
        $this->assertSame($this->afterUp($before), $this->schema());
        $this->assertSame($data, $this->data());
        $this->assertTargetRecorded();
        if ($this->isMySql()) {
            $this->assertCount(5, $this->ddl, implode(' | ', $this->ddl));
            $this->assertMatchesRegularExpression('/^alter table `users` add index `users_phone_lookup_index` \(`phone`\)$/i', $this->ddl[0], 'users only gains its lookup index.');
            $this->assertStringContainsStringIgnoringCase('drop index `owners_phone_unique`, add index `customers_phone_lookup_index`', $this->ddl[1]);
        }
    }

    public function test_db_ac06_repeated_execution_is_safe(): void
    {
        $this->artisanOk('migrate');
        $after = $this->schema();

        $this->recording = true;
        $this->runTarget('up');
        $this->runTarget('up');
        $this->artisanOk('migrate'); // nothing pending
        $this->recording = false;
        $this->assertSame([], $this->ddl, 'Re-running up() on the applied schema issues no DDL.');
        $this->assertSame($after, $this->schema());

        // Other partial states: unique back with the lookup present (vendors); unique back without it (admins).
        $this->builder()->table('vendors', fn ($table) => $table->unique('phone', 'vendors_phone_unique'));
        $this->builder()->table('admins', function ($table) {
            $table->dropIndex('admins_phone_lookup_index');
            $table->unique('phone', 'admins_phone_unique');
        });
        $this->runTarget('up');
        $this->assertSame(self::NONE, $this->phoneUniques());
        $this->assertSame(self::LOOKUP, $this->phonePlain(), 'No second lookup index on vendors.');
        $this->assertSame($after, $this->schema());

        // Rollback and migrate again, twice.
        foreach ([1, 2] as $cycle) {
            $this->rollbackTarget();
            $this->assertSame(self::UNIQUE, $this->phoneUniques(), "cycle {$cycle}");
            $this->assertSame(self::NONE, $this->phonePlain(), "cycle {$cycle}");
            $this->migrateTarget();
            $this->assertSame($after, $this->schema(), "cycle {$cycle}");
        }
        $this->assertTargetRecorded();
    }

    public function test_up_reuses_an_existing_plain_phone_index_and_down_keeps_it(): void
    {
        $this->migrateChainWithoutTarget(legacyOwners: true);
        // Pre-existing, not owned: a legacy-named one on customers and a conventionally named one on vendors.
        $this->builder()->table('customers', fn ($table) => $table->index('phone', 'owners_phone_index'));
        $this->builder()->table('vendors', fn ($table) => $table->index('phone', 'vendors_phone_index'));
        $before = $this->schema();
        $this->seedAccounts();
        $data = $this->data();

        $this->migrateTarget();

        $this->assertSame(self::NONE, $this->phoneUniques());
        $this->assertSame(array_replace(self::LOOKUP, ['customers' => ['owners_phone_index'], 'vendors' => ['vendors_phone_index']]), $this->phonePlain(), 'Reused, no redundant index.');

        $this->rollbackTarget();

        $this->assertSame(array_replace(self::UNIQUE, ['customers' => ['owners_phone_unique']]), $this->phoneUniques());
        $this->assertSame(array_replace(self::NONE, ['customers' => ['owners_phone_index'], 'vendors' => ['vendors_phone_index']]), $this->phonePlain(), 'Unowned indexes survive the rollback.');
        $this->assertSame($before, $this->schema());
        $this->assertSame($data, $this->data());
    }

    public function test_db_ac07_ac08_duplicate_phones_are_accepted_and_email_stays_unique(): void
    {
        $this->artisanOk('migrate');

        foreach (self::TABLES as $table) {
            $this->insertAccount($table, 'a@'.$table.'.test', '0590000001');
            $this->insertAccount($table, 'b@'.$table.'.test', '0590000001');
            $this->assertSame(2, DB::connection(self::CONNECTION)->table($table)->where('phone', '0590000001')->count(), $table);

            try {
                $this->insertAccount($table, 'a@'.$table.'.test', '0590000002');
                $this->fail("{$table}: a duplicate email was accepted.");
            } catch (QueryException $e) {
                $this->assertStringContainsStringIgnoringCase('unique', $e->getMessage(), $table);
            }
        }

        $schema = $this->schema();
        foreach (self::TABLES as $table) {
            $this->assertTrue($schema[$table]['indexes']['primary'] ?? $schema[$table]['indexes']['PRIMARY'] ?? false, "{$table}: primary key kept.");
            $email = array_filter($schema[$table]['indexes'], fn ($i) => $i === 'email|unique');
            $this->assertCount(1, $email, "{$table}: the email unique index is kept.");
        }
    }

    public function test_db_ac09_rollback_restores_the_historical_names(): void
    {
        $this->migrateChainWithoutTarget(legacyOwners: true);
        $before = $this->schema();
        $this->migrateTarget();
        $this->seedAccounts();
        $data = $this->data();

        $this->recording = true;
        $this->rollbackTarget();
        $this->recording = false;

        $this->assertSame(array_replace(self::UNIQUE, ['customers' => ['owners_phone_unique']]), $this->phoneUniques());
        $this->assertSame(self::NONE, $this->phonePlain());
        $this->assertSame($before, $this->schema(), 'Rollback returns the historical schema exactly.');
        $this->assertSame($data, $this->data());
        $this->assertTargetNotRecorded();
        if ($this->isMySql()) {
            $this->assertCount(5, $this->ddl, 'One ALTER TABLE per table: '.implode(' | ', $this->ddl));
            $this->assertStringContainsStringIgnoringCase('drop index `customers_phone_lookup_index`, add unique index `owners_phone_unique` (`phone`)', $this->ddl[1]);
        }

        $this->migrateTarget();
        $this->assertSame(self::NONE, $this->phoneUniques());
        $this->assertTargetRecorded();
    }

    public function test_db_ac09_rollback_finishes_a_partial_rollback(): void
    {
        $this->artisanOk('migrate');
        $this->seedAccounts();
        $data = $this->data();
        // A rollback that stopped after two tables: users and customers already restored.
        foreach (['users', 'customers'] as $table) {
            $this->builder()->table($table, function ($blueprint) use ($table) {
                $blueprint->dropIndex($table.'_phone_lookup_index');
                $blueprint->unique('phone', $table.'_phone_unique');
            });
        }
        // And an already-restored unique on admins whose lookup index is still there.
        $this->builder()->table('admins', fn ($table) => $table->unique('phone', 'admins_phone_unique'));

        $this->rollbackTarget();

        $this->assertSame(self::UNIQUE, $this->phoneUniques(), 'Exactly one phone unique index per table.');
        $this->assertSame(self::NONE, $this->phonePlain());
        $this->assertSame($data, $this->data());
        $this->assertTargetNotRecorded();
    }

    public function test_db_ac10_ac11_ac12_rollback_refuses_duplicates_before_any_schema_change(): void
    {
        $this->artisanOk('migrate');
        $this->seedAccounts();
        // Duplicates only in later tables: users would already be altered if the check ran per table.
        foreach (['x', 'y', 'z'] as $n) {
            $this->insertAccount('customers', "{$n}@dup.test", '0597777777');
        }
        $this->insertAccount('delivery_drivers', 'p@dup.test', '0598888888');
        $this->insertAccount('delivery_drivers', 'q@dup.test', '0598888888');
        $schema = $this->schema();
        $data = $this->data();
        $record = $this->targetRecord();

        $this->recording = true;
        try {
            Artisan::call('migrate:rollback', ['--database' => self::CONNECTION, '--step' => 1, '--force' => true]);
            $this->fail('Rollback with duplicate phones must be refused.');
        } catch (RuntimeException $e) {
            $message = $e->getMessage();
        }
        $this->recording = false;

        $this->assertStringContainsString('customers (1 phone values shared by 3 accounts)', $message);
        $this->assertStringContainsString('delivery_drivers (1 phone values shared by 2 accounts)', $message);
        $this->assertStringContainsString('Nothing was changed.', $message);
        foreach (['users', 'admins', 'vendors'] as $clean) {
            $this->assertStringNotContainsString($clean.' (', $message);
        }
        foreach (['0597777777', '0598888888', '05900000'] as $phone) {
            $this->assertStringNotContainsString($phone, $message, 'No phone number in the diagnostic.');
        }

        $this->assertSame([], $this->ddl, 'No DDL was issued.');
        $this->assertSame($schema, $this->schema(), 'All five tables unchanged.');
        $this->assertSame(self::LOOKUP, $this->phonePlain(), 'Lookup indexes still in place.');
        $this->assertSame($data, $this->data(), 'No account changed.');
        $this->assertEquals($record, $this->targetRecord(), 'The migration stays recorded with its batch.');
    }

    // ---------------------------------------------------------------- helpers

    private function migrateChainWithoutTarget(bool $legacyOwners): void
    {
        $paths = [];
        foreach (glob(database_path('migrations/*.php')) as $path) {
            if (basename($path, '.php') === self::MIGRATION) {
                continue;
            }
            if ($legacyOwners && basename($path) === '2026_07_07_100000_create_owners_table.php') {
                $path = base_path('tests/Fixtures/migrations/legacy-owners/2026_07_07_100000_create_owners_table.php');
            }
            $paths[] = $path;
        }

        $this->artisanOk('migrate', ['--path' => $paths, '--realpath' => true]);
        $this->assertSame([self::MIGRATION], $this->pendingMigrations(), 'Only the target is pending.');
    }

    private function migrateTarget(): void
    {
        $this->assertSame([self::MIGRATION], $this->pendingMigrations());
        $this->artisanOk('migrate');
    }

    private function rollbackTarget(): void
    {
        $this->artisanOk('migrate:rollback', ['--step' => 1]);
    }

    private function artisanOk(string $command, array $options = []): void
    {
        $code = Artisan::call($command, ['--database' => self::CONNECTION, '--force' => true] + $options);
        $this->assertSame(0, $code, Artisan::output());
    }

    private function runTarget(string $method): void
    {
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection(self::CONNECTION);
        try {
            (require database_path('migrations/'.self::MIGRATION.'.php'))->{$method}();
        } finally {
            DB::setDefaultConnection($previous);
        }
    }

    private function builder(): Builder
    {
        return DB::connection(self::CONNECTION)->getSchemaBuilder();
    }

    private function isMySql(): bool
    {
        return in_array(DB::connection(self::CONNECTION)->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** @return list<string> */
    private function pendingMigrations(): array
    {
        $ran = DB::connection(self::CONNECTION)->table('migrations')->pluck('migration')->all();
        $all = array_map(fn ($p) => basename($p, '.php'), glob(database_path('migrations/*.php')));

        return array_values(array_diff($all, $ran));
    }

    private function targetRecord(): ?object
    {
        return DB::connection(self::CONNECTION)->table('migrations')->where('migration', self::MIGRATION)->first();
    }

    private function assertTargetRecorded(): void
    {
        $record = $this->targetRecord();
        $this->assertNotNull($record, 'The target migration is recorded.');
        $this->assertSame((int) DB::connection(self::CONNECTION)->table('migrations')->max('batch'), (int) $record->batch, 'Recorded in the latest batch.');
        $this->assertSame(1, DB::connection(self::CONNECTION)->table('migrations')->where('migration', self::MIGRATION)->count());
    }

    private function assertTargetNotRecorded(): void
    {
        $this->assertNull($this->targetRecord(), 'The target migration is not recorded.');
    }

    /** @return array<string, list<string>> unique, non-primary single-column phone indexes per table */
    private function phoneUniques(): array
    {
        return $this->phoneIndexes(unique: true);
    }

    /** @return array<string, list<string>> plain single-column phone indexes per table */
    private function phonePlain(): array
    {
        return $this->phoneIndexes(unique: false);
    }

    private function phoneIndexes(bool $unique): array
    {
        $result = [];
        foreach (self::TABLES as $table) {
            $names = [];
            foreach ($this->builder()->getIndexes($table) as $index) {
                if ($index['unique'] === $unique && ! $index['primary'] && array_map('strtolower', $index['columns']) === ['phone']) {
                    $names[] = $index['name'];
                }
            }
            sort($names);
            $result[$table] = $names;
        }

        return $result;
    }

    /** @return array<string, array{columns: list<string>, indexes: array<string, string|true>, foreign: list<string>}> */
    private function schema(): array
    {
        $result = [];
        foreach (self::TABLES as $table) {
            $indexes = [];
            foreach ($this->builder()->getIndexes($table) as $index) {
                $indexes[$index['name']] = $index['primary'] ? true : implode(',', $index['columns']).'|'.($index['unique'] ? 'unique' : 'index');
            }
            ksort($indexes);
            $foreign = array_map(fn ($f) => $f['name'].':'.implode(',', $f['columns']).'>'.$f['foreign_table'], $this->builder()->getForeignKeys($table));
            sort($foreign);
            $result[$table] = ['columns' => $this->builder()->getColumnListing($table), 'indexes' => $indexes, 'foreign' => $foreign];
        }

        return $result;
    }

    /** The expected schema after up(): phone unique indexes gone, the owned lookup index added unless one was reused. */
    private function afterUp(array $schema): array
    {
        foreach ($schema as $table => $parts) {
            $indexes = array_filter($parts['indexes'], fn ($i) => $i !== 'phone|unique');
            if (! in_array('phone|index', $indexes, true)) {
                $indexes[$table.'_phone_lookup_index'] = 'phone|index';
            }
            ksort($indexes);
            $schema[$table]['indexes'] = $indexes;
        }

        return $schema;
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function data(): array
    {
        $result = [];
        foreach (self::TABLES as $table) {
            $result[$table] = DB::connection(self::CONNECTION)->table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $result;
    }

    private function seedAccounts(): void
    {
        foreach (self::TABLES as $i => $table) {
            $this->insertAccount($table, "one@{$table}.test", '059000001'.$i);
            $this->insertAccount($table, "two@{$table}.test", '059000002'.$i);
        }
    }

    private function insertAccount(string $table, string $email, string $phone): void
    {
        $row = ['name' => 'Verify', 'email' => $email, 'phone' => $phone, 'password' => 'x', 'status' => 'active', 'created_at' => '2026-12-01 10:00:00', 'updated_at' => '2026-12-01 10:00:00'];
        if ($table === 'users') {
            $row['type'] = 'user';
        }
        DB::connection(self::CONNECTION)->table($table)->insert($row);
    }
}
