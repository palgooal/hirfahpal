<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phone numbers are contact details, not account identifiers. Email and each table's primary key remain the unique
 * identifiers for an account; phone keeps a plain (non-unique) index because login looks accounts up by email or phone.
 *
 * DB-FIX-01: index names are discovered, never derived. The customers table was created as owners and renamed, so a
 * database built by the historical chain carries owners_phone_unique while a fresh one carries customers_phone_unique.
 * Only single-column phone indexes are touched; email, primary keys, composite indexes and foreign keys are left alone.
 *
 * Ownership: the plain index this migration adds is named {table}_phone_lookup_index, a name nothing else in the chain
 * uses. up() reuses any existing plain single-column phone index instead of adding a second one, and down() removes
 * only indexes with the owned name, so a reused or otherwise pre-existing phone index survives a rollback.
 *
 * Every step is decided from the current schema, table by table, so up() and down() both finish a run that stopped
 * part-way and change nothing when run again. On MySQL/MariaDB each table changes in one ALTER TABLE (atomic for that
 * table), but each ALTER commits on its own: the five tables cannot change in one transaction. down() therefore checks
 * every table for duplicate phone values before changing anything. SQLite runs the whole migration in one transaction.
 */
return new class extends Migration
{
    private const TABLES = ['users', 'customers', 'admins', 'vendors', 'delivery_drivers'];

    public function up(): void
    {
        $this->assertAccountTablesExist();

        foreach (self::TABLES as $table) {
            $phone = $this->phoneIndexes($table);
            $drop = $phone['unique'];
            $add = $phone['plain'] === [] ? $this->ownedIndexName($table) : null; // reuse an existing plain index

            $this->alter($table, drop: $drop, addIndex: $add, addUnique: null);
        }
    }

    public function down(): void
    {
        $this->assertAccountTablesExist();

        // Preflight on all five tables before any DDL, so a refusal leaves every table unchanged.
        $duplicates = [];

        foreach (self::TABLES as $table) {
            $groups = DB::table($table)
                ->whereNotNull('phone')
                ->groupBy('phone')
                ->havingRaw('COUNT(*) > 1')
                ->selectRaw('COUNT(*) AS accounts');

            $summary = DB::query()->fromSub($groups, 'duplicate_phones')
                ->selectRaw('COUNT(*) AS phone_values, COALESCE(SUM(accounts), 0) AS accounts')
                ->first();

            if ((int) $summary->phone_values > 0) {
                $duplicates[] = sprintf('%s (%d phone values shared by %d accounts)', $table, $summary->phone_values, $summary->accounts);
            }
        }

        if ($duplicates !== []) {
            throw new RuntimeException(
                'Cannot restore the unique phone indexes: duplicate phone values exist in '.implode(', ', $duplicates)
                .'. Resolve the duplicates before rolling back. Nothing was changed.'
            );
        }

        foreach (self::TABLES as $table) {
            $phone = $this->phoneIndexes($table);
            $owned = in_array($this->ownedIndexName($table), $phone['plain'], true) ? [$this->ownedIndexName($table)] : [];
            $unique = $phone['unique'] === [] ? $this->historicalUniqueName($table) : null; // already restored

            $this->alter($table, drop: $owned, addIndex: null, addUnique: $unique);
        }
    }

    /**
     * Applies one table's changes: a single ALTER TABLE on MySQL/MariaDB, the schema builder elsewhere. Does nothing
     * when there is nothing to change.
     *
     * @param  list<string>  $drop
     */
    private function alter(string $table, array $drop, ?string $addIndex, ?string $addUnique): void
    {
        if ($drop === [] && $addIndex === null && $addUnique === null) {
            return;
        }

        $connection = DB::connection();

        if (in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $grammar = $connection->getSchemaGrammar();
            $clauses = array_map(fn (string $index) => 'DROP INDEX '.$grammar->wrap($index), $drop);

            if ($addIndex !== null) {
                $clauses[] = 'ADD INDEX '.$grammar->wrap($addIndex).' ('.$grammar->wrap('phone').')';
            }
            if ($addUnique !== null) {
                $clauses[] = 'ADD UNIQUE INDEX '.$grammar->wrap($addUnique).' ('.$grammar->wrap('phone').')';
            }

            $connection->statement('ALTER TABLE '.$grammar->wrapTable($table).' '.implode(', ', $clauses));

            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($drop, $addIndex, $addUnique): void {
            foreach ($drop as $index) {
                $blueprint->dropIndex($index); // by name; for a unique index this is the same DROP INDEX
            }
            if ($addIndex !== null) {
                $blueprint->index('phone', $addIndex);
            }
            if ($addUnique !== null) {
                $blueprint->unique('phone', $addUnique);
            }
        });
    }

    /** @return array{unique: list<string>, plain: list<string>} names of the non-primary indexes whose only column is phone */
    private function phoneIndexes(string $table): array
    {
        $result = ['unique' => [], 'plain' => []];

        foreach (Schema::getIndexes($table) as $index) {
            if (! $index['primary'] && array_map('strtolower', $index['columns']) === ['phone']) {
                $result[$index['unique'] ? 'unique' : 'plain'][] = $index['name'];
            }
        }

        return $result;
    }

    private function ownedIndexName(string $table): string
    {
        return $table.'_phone_lookup_index';
    }

    /**
     * The name the historical chain gave the unique index: {table}_phone_unique, except on a customers table that still
     * carries its owners_* index names from before the rename.
     */
    private function historicalUniqueName(string $table): string
    {
        if ($table === 'customers' && in_array('owners_email_unique', array_column(Schema::getIndexes($table), 'name'), true)) {
            return 'owners_phone_unique';
        }

        return $table.'_phone_unique';
    }

    private function assertAccountTablesExist(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'phone')) {
                throw new RuntimeException("Account table {$table} or its phone column does not exist. Nothing was changed.");
            }
        }
    }
};
