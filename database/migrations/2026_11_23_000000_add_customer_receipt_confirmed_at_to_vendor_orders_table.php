<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * UAT-22: vendor_orders.customer_receipt_confirmed_at was added to 2026_09_24_130011_create_vendor_orders_table
 * after that migration had already run on existing databases, so those databases never got the column and the
 * customer's receipt confirmation fails. This adds it (nullable timestamp, after delivered_at) only where it is
 * missing; a database built from the create migration already has it and is left unchanged. No row is changed.
 */
return new class extends Migration
{
    private const TABLE = 'vendor_orders';

    private const COLUMN = 'customer_receipt_confirmed_at';

    public function up(): void
    {
        if (Schema::hasColumn(self::TABLE, self::COLUMN)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->timestamp(self::COLUMN)->nullable()->after('delivered_at');
        });
    }

    /**
     * Never drops the column: on a database built from scratch it belongs to the create migration
     * (2026_09_24_130011_create_vendor_orders_table), and a rollback of this repair must not remove it.
     */
    public function down(): void
    {
        //
    }
};
