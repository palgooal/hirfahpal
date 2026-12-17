<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Customer;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Region;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithStorefront;
use Tests\TestCase;

class CheckoutRegionDeliveryFeeTest extends TestCase
{
    use InteractsWithStorefront;
    use RefreshDatabase;

    public function test_checkout_uses_the_selected_address_region_fee_and_ignores_a_browser_fee(): void
    {
        $customer = Customer::factory()->create();
        $region = Region::query()->create([
            'name' => 'Delivery Region',
            'slug' => 'delivery-region',
            'status' => 'active',
            'delivery_fee' => 12.50,
        ]);
        $governorate = Governorate::query()->create([
            'region_id' => $region->id,
            'name' => 'Delivery Governorate',
            'slug' => 'delivery-governorate',
            'status' => 'active',
        ]);
        $city = City::query()->create([
            'governorate_id' => $governorate->id,
            'name' => 'Delivery City',
            'slug' => 'delivery-city',
            'status' => 'active',
        ]);
        $address = $this->storefrontAddress($customer, [
            'governorate_id' => $governorate->id,
            'city_id' => $city->id,
        ]);
        $product = $this->storefrontProduct();

        $this->actingAs($customer, 'customer')
            ->postJson(route('customer.cart.items.store'), ['product_id' => $product->id, 'quantity' => 2])
            ->assertCreated();

        $this->get(route('customer.checkout.show'))
            ->assertOk()
            ->assertSee('12.50 ILS')
            ->assertSee('data-delivery-fee="12.50"', false);

        $this->postJson(route('customer.checkout.store'), [
            'customer_address_id' => $address->id,
            'payment_method' => 'cod',
            'delivery_fees' => [$product->vendor_id => 9999],
        ])->assertCreated();

        $order = Order::query()->with('vendorOrders')->sole();
        $this->assertSame('50.00', $order->subtotal);
        $this->assertSame('12.50', $order->delivery_total);
        $this->assertSame('62.50', $order->grand_total);
        $this->assertSame('12.50', $order->vendorOrders->sole()->delivery_fee);
    }
}
