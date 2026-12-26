<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Vendor;
use App\Models\VendorOrder;
use App\Support\Auth\AccountSessionIsolation;
use App\Support\Orders\VendorOrderProgress;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorOrderProgressPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_progress_marks_the_actual_stage_and_stops_after_cancellation(): void
    {
        $this->assertSame(['upcoming', 'upcoming', 'upcoming'], array_values(VendorOrderProgress::stages('pending')));
        $this->assertSame(['current', 'upcoming', 'upcoming'], array_values(VendorOrderProgress::stages('preparing')));
        $this->assertSame(['done', 'upcoming', 'upcoming'], array_values(VendorOrderProgress::stages('ready_for_delivery')));
        $this->assertSame(['done', 'current', 'upcoming'], array_values(VendorOrderProgress::stages('out_for_delivery')));
        $this->assertSame(['done', 'done', 'done'], array_values(VendorOrderProgress::stages('completed')));
        $this->assertTrue(VendorOrderProgress::isStopped('cancelled'));
    }

    public function test_admin_vendor_and_owner_see_the_same_delivery_progress(): void
    {
        $this->withoutVite();
        $admin = Admin::factory()->create(['super_admin' => true, 'status' => 'active']);
        $vendor = Vendor::factory()->approved()->create();
        $customer = Customer::factory()->create();
        $order = Order::query()->create([
            'number' => 'ORDER-PROGRESS', 'customer_id' => $customer->id,
            'status' => 'processing', 'payment_method' => 'cod', 'grand_total' => 25,
        ]);
        $vendorOrder = VendorOrder::query()->create([
            'number' => 'VENDOR-PROGRESS', 'order_id' => $order->id, 'vendor_id' => $vendor->id,
            'status' => 'out_for_delivery', 'subtotal' => 20, 'delivery_fee' => 5, 'total' => 25,
        ]);

        foreach (['out_for_delivery' => ['done', 'current', 'upcoming'], 'completed' => ['done', 'done', 'done']] as $status => $expected) {
            $vendorOrder->update(['status' => $status]);

            foreach ([
                ['admin', $admin, route('dashboard.vendor-orders.show', $vendorOrder)],
                ['vendor', $vendor, route('vendor.dashboard.orders.details', $vendorOrder)],
                ['customer', $customer, route('customer.orders.show', $order)],
            ] as [$guard, $user, $url]) {
                AccountSessionIsolation::keepOnly($guard);
                $html = $this->actingAs($user, $guard)->get($url)->assertOk()->getContent();
                $document = new DOMDocument;
                libxml_use_internal_errors(true);
                $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
                libxml_clear_errors();
                $nodes = (new DOMXPath($document))->query('//*[@data-order-progress]//li[@data-progress-stage]');
                $this->assertSame($expected, array_map(fn ($node) => $node->getAttribute('data-progress-stage'), iterator_to_array($nodes)), "$guard: $status");
                $this->assertStringContainsString('قيد التجهيز', $html);
                $this->assertStringContainsString('قيد التوصيل', $html);
                $this->assertStringContainsString('تم التوصيل', $html);
            }
        }
    }
}
