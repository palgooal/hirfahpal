<?php

namespace Tests\Concerns;

use App\Models\Category;
use App\Models\City;
use App\Models\Customer;
use App\Models\Governorate;
use App\Models\Order;
use App\Models\Product;
use App\Models\Vendor;

trait InteractsWithStorefront
{
    protected function storefrontProduct(string $slug = 'test-product', ?Vendor $vendor = null, array $attributes = []): Product
    {
        $vendor ??= Vendor::factory()->approved()->create();
        $category = Category::query()->firstOrCreate(['slug' => 'test-category'], ['name' => 'Test category', 'is_active' => true]);

        return Product::query()->create(array_merge(['vendor_id' => $vendor->id, 'category_id' => $category->id,
            'name' => $slug, 'slug' => $slug, 'price' => 25, 'stock_quantity' => 10, 'status' => 'active'], $attributes));
    }

    /**
     * UAT-07: a checkout needs a complete address (an active city of an active governorate), so an address gets this
     * location unless the test sets its own governorate or city.
     */
    protected function storefrontAddress(Customer $customer, array $attributes = [])
    {
        $location = array_key_exists('governorate_id', $attributes) || array_key_exists('city_id', $attributes)
            ? [] : $this->storefrontLocation();

        return $customer->addresses()->create(array_merge(['label' => 'Home', 'recipient_name' => $customer->name,
            'phone' => $customer->phone, 'address_line' => 'Real street'], $location, $attributes));
    }

    /** @return array{governorate_id: int, city_id: int} an active governorate and an active city of it */
    protected function storefrontLocation(): array
    {
        $governorate = Governorate::query()->firstOrCreate(['slug' => 'test-governorate'], ['name' => 'Test governorate', 'status' => 'active']);
        $city = City::query()->firstOrCreate(['slug' => 'test-city'], ['governorate_id' => $governorate->id, 'name' => 'Test city', 'status' => 'active']);

        return ['governorate_id' => $governorate->id, 'city_id' => $city->id];
    }

    protected function storefrontOrder(Customer $customer, string $number = 'REAL-ORDER'): Order
    {
        return Order::query()->create(['number' => $number, 'customer_id' => $customer->id,
            'payment_method' => 'cod', 'grand_total' => 50]);
    }
}
