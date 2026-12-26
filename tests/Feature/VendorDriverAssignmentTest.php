<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DeliveryDriver;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Region;
use App\Models\Vendor;
use App\Models\VendorOrder;
use App\Notifications\DeliveryTaskAssigned;
use App\Support\Auth\AccountSessionIsolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorDriverAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_assigns_an_available_driver_and_the_driver_receives_a_task_notification(): void
    {
        $vendor = Vendor::factory()->approved()->create();
        $region = Region::query()->create(['name' => 'North', 'slug' => 'north', 'status' => 'active', 'delivery_fee' => 8]);
        $governorate = Governorate::query()->create(['name' => 'Example governorate', 'slug' => 'example-governorate', 'status' => 'active', 'region_id' => $region->id]);
        $driver = DeliveryDriver::factory()->create();
        $driver->profile()->create([
            'region_id' => $region->id,
            'approval_status' => 'approved',
            'approved_at' => now(),
            'is_available' => true,
        ]);
        $customer = Customer::factory()->create();
        $order = Order::query()->create([
            'number' => 'ORD-VENDOR-DRIVER',
            'customer_id' => $customer->id,
            'status' => 'processing',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'subtotal' => 20,
            'delivery_total' => 8,
            'grand_total' => 28,
            'delivery_address_source' => 'checkout',
            'delivery_governorate_id' => $governorate->id,
            'delivery_governorate_name' => $governorate->name,
        ]);
        $vendorOrder = VendorOrder::query()->create([
            'number' => 'VO-VENDOR-DRIVER',
            'order_id' => $order->id,
            'vendor_id' => $vendor->id,
            'status' => 'ready_for_delivery',
            'subtotal' => 20,
            'delivery_fee' => 8,
            'total' => 28,
        ]);

        $this->actingAs($vendor, 'vendor')
            ->get(route('vendor.dashboard.orders.details', $vendorOrder))
            ->assertOk()
            ->assertSee($driver->name)
            ->assertSee($region->name);

        $this->actingAs($vendor, 'vendor')
            ->patchJson(route('vendor.dashboard.orders.assign-driver', $vendorOrder), ['delivery_driver_id' => $driver->id])
            ->assertOk();

        $this->assertSame(['assigned', $driver->id], [$vendorOrder->fresh()->status, $vendorOrder->fresh()->delivery_driver_id]);
        $this->assertDatabaseHas('delivery_assignments', ['vendor_order_id' => $vendorOrder->id, 'delivery_driver_id' => $driver->id, 'status' => 'assigned']);
        $this->assertDatabaseHas('notifications', ['notifiable_type' => DeliveryDriver::class, 'notifiable_id' => $driver->id, 'type' => DeliveryTaskAssigned::class]);
        $this->assertDatabaseHas('order_status_histories', ['vendor_order_id' => $vendorOrder->id, 'status' => 'delivery_assigned', 'actor_type' => 'vendor', 'actor_id' => $vendor->id]);

        AccountSessionIsolation::keepOnly('delivery_driver');
        $this->actingAs($driver, 'delivery_driver')
            ->get(route('delivery-driver.dashboard'))
            ->assertOk()
            ->assertSee('منطقة التوصيل:')
            ->assertSee('North')
            ->assertSee('8.00 ILS')
            ->assertSee('استلام الطلب');

        $this->actingAs($driver, 'delivery_driver')
            ->patchJson(route('delivery-driver.dashboard.assignments.accept', $vendorOrder->deliveryAssignment))
            ->assertOk()
            ->assertJsonPath('assignment.status', 'out_for_delivery');

        $this->assertSame(['out_for_delivery', 'out_for_delivery'], [$vendorOrder->fresh()->status, $vendorOrder->deliveryAssignment->fresh()->status]);
        $this->assertSame(['delivery_assigned', 'delivery_accepted', 'out_for_delivery'], OrderStatusHistory::orderBy('id')->pluck('status')->all());

        $this->patchJson(route('delivery-driver.dashboard.assignments.delivered', $vendorOrder->deliveryAssignment), ['collected_amount' => 28])
            ->assertOk()
            ->assertJsonPath('assignment.vendor_order.status', 'completed');

        $this->assertSame(['completed', 'completed'], [$vendorOrder->fresh()->status, $order->fresh()->status]);
        $this->assertSame(['delivery_assigned', 'delivery_accepted', 'out_for_delivery', 'delivered', 'completed'], OrderStatusHistory::orderBy('id')->pluck('status')->all());
    }
}
