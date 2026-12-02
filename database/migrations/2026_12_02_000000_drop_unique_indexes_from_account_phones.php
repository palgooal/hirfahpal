<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phone numbers are contact details, not account identifiers. Email and each
     * table's primary key remain unique identifiers for an account.
     */
    public function up(): void
    {
        foreach (['users', 'customers', 'admins', 'vendors', 'delivery_drivers'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropUnique(['phone']);
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'customers', 'admins', 'vendors', 'delivery_drivers'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->unique('phone');
            });
        }
    }
};
