<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_driver_profiles', function (Blueprint $table): void {
            $table->foreignId('region_id')->nullable()->after('delivery_driver_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_driver_profiles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('region_id');
        });
    }
};
