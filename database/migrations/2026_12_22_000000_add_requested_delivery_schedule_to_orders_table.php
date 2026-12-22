<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->date('requested_delivery_date')->nullable()->after('notes');
            $table->string('delivery_time_slot', 20)->nullable()->after('requested_delivery_date');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['requested_delivery_date', 'delivery_time_slot']);
        });
    }
};
