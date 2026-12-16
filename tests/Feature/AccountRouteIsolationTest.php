<?php

namespace Tests\Feature;

use App\Models\DeliveryDriver;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountRouteIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_cannot_open_delivery_driver_registration_or_login(): void
    {
        $vendor = Vendor::factory()->approved()->create();

        foreach (['delivery-driver.register', 'delivery-driver.login'] as $route) {
            $this->actingAs($vendor, 'vendor')
                ->get(route($route))
                ->assertConflict();
        }
    }

    public function test_vendor_cannot_open_an_admin_dashboard_url(): void
    {
        $vendor = Vendor::factory()->approved()->create();

        $this->actingAs($vendor, 'vendor')
            ->get(route('dashboard.home'))
            ->assertConflict();
    }

    public function test_delivery_driver_cannot_open_vendor_login(): void
    {
        $driver = DeliveryDriver::factory()->create();

        $this->actingAs($driver, 'delivery_driver')
            ->get(route('vendor.login'))
            ->assertConflict();
    }
}
