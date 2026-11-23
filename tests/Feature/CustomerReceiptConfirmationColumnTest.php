<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\VendorOrder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\InteractsWithStorefront;
use Tests\TestCase;

/**
 * UAT-22: the repair migration adds vendor_orders.customer_receipt_confirmed_at where an existing database lacks it
 * (it was added to the create migration after that had run), changes no row, and never drops the column; the
 * customer's receipt confirmation then records the time and completes the vendor order and the order. Runs on the
 * in-memory test database only (RefreshDatabase: SQLite rolls the schema change back with the test transaction).
 */
class CustomerReceiptConfirmationColumnTest extends TestCase
{
    use InteractsWithStorefront, RefreshDatabase;

    private const MIGRATION = 'migrations/2026_11_23_000000_add_customer_receipt_confirmed_at_to_vendor_orders_table.php';

    private const COLUMN = 'customer_receipt_confirmed_at';

    public function test_the_customer_confirms_receipt_and_the_time_and_completion_are_recorded(): void
    {
        [$customer, $order, $vendorOrder] = $this->deliveredOrder();

        $this->assertReceiptIsConfirmed($customer, $order, $vendorOrder);
    }

    public function test_the_migration_adds_the_missing_column_without_changing_rows_and_then_confirmation_works(): void
    {
        [$customer, $order, $vendorOrder] = $this->deliveredOrder();
        // An existing database built before the column was added to the create migration.
        Schema::table('vendor_orders', fn (Blueprint $table) => $table->dropColumn(self::COLUMN));
        $this->assertFalse(Schema::hasColumn('vendor_orders', self::COLUMN));
        $before = $this->rows();

        $this->migration()->up();

        $column = collect(Schema::getColumns('vendor_orders'))->firstWhere('name', self::COLUMN);
        $this->assertNotNull($column);
        $this->assertTrue($column['nullable']);
        $this->assertNull($column['default']);
        $this->assertSame($before, array_map(fn (array $row) => array_diff_key($row, [self::COLUMN => true]), $this->rows()), 'up() must not change any row.');
        $this->assertSame(0, DB::table('vendor_orders')->whereNotNull(self::COLUMN)->count());

        $this->assertReceiptIsConfirmed($customer, $order, $vendorOrder);
    }

    public function test_the_migration_changes_nothing_where_the_column_exists_and_down_never_drops_it(): void
    {
        [$customer, $order, $vendorOrder] = $this->deliveredOrder();
        $this->assertReceiptIsConfirmed($customer, $order, $vendorOrder);
        $columns = Schema::getColumns('vendor_orders');
        $rows = $this->rows();

        $this->migration()->up();
        $this->assertSame($columns, Schema::getColumns('vendor_orders'));
        $this->assertSame($rows, $this->rows());

        $this->migration()->down();
        $this->assertTrue(Schema::hasColumn('vendor_orders', self::COLUMN));
        $this->assertSame($rows, $this->rows(), 'down() must not change any row, nor drop the recorded confirmation.');
    }

    /** The browser form of the order details page: back to the page, with the time, completion and the parent order. */
    private function assertReceiptIsConfirmed(Customer $customer, Order $order, VendorOrder $vendorOrder): void
    {
        $page = route('customer.orders.show', $order);

        $this->actingAs($customer, 'customer')->from($page)
            ->patch(route('customer.orders.vendor-orders.confirm-receipt', [$order, $vendorOrder]))
            ->assertRedirect($page)->assertSessionHas('success');

        $vendorOrder->refresh();
        $this->assertSame('completed', $vendorOrder->status);
        $this->assertNotNull($vendorOrder->customer_receipt_confirmed_at);
        $this->assertNotNull($vendorOrder->completed_at);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame('pending', $order->fresh()->payment_status, 'Confirming receipt does not touch the payment.');
    }

    /** @return array{Customer, Order, VendorOrder} an order placed at checkout whose vendor order is delivered */
    private function deliveredOrder(): array
    {
        $customer = Customer::factory()->create();
        $address = $this->storefrontAddress($customer);
        $product = $this->storefrontProduct();
        $this->actingAs($customer, 'customer')->postJson(route('customer.cart.items.store'), ['product_id' => $product->id, 'quantity' => 1])->assertCreated();
        $order = Order::query()->findOrFail($this->postJson(route('customer.checkout.store'), ['customer_address_id' => $address->id, 'payment_method' => 'cod'])
            ->assertCreated()->json('id'));
        $order->update(['status' => 'processing']);
        $vendorOrder = $order->vendorOrders()->sole();
        DB::table('vendor_orders')->where('id', $vendorOrder->id)->update(['status' => 'delivered', 'delivered_at' => now()]);

        return [$customer, $order, $vendorOrder->fresh()];
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        return DB::table('vendor_orders')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
