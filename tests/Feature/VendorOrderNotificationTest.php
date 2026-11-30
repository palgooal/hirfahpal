<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\City;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Governorate;
use App\Models\Product;
use App\Models\Vendor;
use App\Models\VendorOrder;
use App\Notifications\VendorOrderPlaced;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorOrderNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_notifies_the_product_vendor_and_the_notification_opens_the_vendor_order(): void
    {
        $vendor = Vendor::factory()->approved()->create();
        $customer = Customer::factory()->create();
        $product = Product::query()->create([
            'vendor_id' => $vendor->id,
            'name' => 'Handmade Mug',
            'slug' => 'handmade-mug',
            'price' => 25,
            'stock_quantity' => 5,
            'status' => 'active',
        ]);
        $governorate = Governorate::query()->create(['name' => 'Gaza', 'slug' => 'gaza', 'status' => 'active']);
        $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Gaza City', 'slug' => 'gaza-city', 'status' => 'active']);
        $address = CustomerAddress::query()->create([
            'customer_id' => $customer->id,
            'governorate_id' => $governorate->id,
            'city_id' => $city->id,
            'label' => 'Home',
            'recipient_name' => 'Customer',
            'phone' => '0590000001',
            'address_line' => 'Main street',
        ]);
        $cart = Cart::query()->create(['customer_id' => $customer->id, 'status' => 'active']);
        CartItem::query()->create(['cart_id' => $cart->id, 'product_id' => $product->id, 'quantity' => 2, 'unit_price' => 25]);

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.checkout.store'), ['customer_address_id' => $address->id, 'payment_method' => 'cod'])
            ->assertCreated();

        $vendorOrder = VendorOrder::sole();
        $notification = $vendor->fresh()->notifications()->sole();

        $this->assertSame(VendorOrderPlaced::class, $notification->type);
        $this->assertSame($vendorOrder->id, $notification->data['vendor_order_id']);
        $this->assertSame('Handmade Mug', $notification->data['product_name']);
        $this->assertSame(2, $notification->data['item_count']);

        $this->actingAs($vendor, 'vendor')
            ->get(route('vendor.dashboard.notifications.visit', $notification->id))
            ->assertRedirect(route('vendor.dashboard.orders.details', $vendorOrder));

        $this->assertNotNull($notification->fresh()->read_at);
    }
}
