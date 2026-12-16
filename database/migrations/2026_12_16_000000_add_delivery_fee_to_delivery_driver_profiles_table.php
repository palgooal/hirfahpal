<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_driver_profiles', function (Blueprint $table): void {
            $table->decimal('delivery_fee', 10, 2)->nullable()->after('vehicle_plate');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_driver_profiles', function (Blueprint $table): void {
            $table->dropColumn('delivery_fee');
        });
    }
};
