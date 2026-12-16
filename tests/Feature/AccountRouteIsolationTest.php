<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DeliveryDriver;
use App\Models\Vendor;
use App\Support\Auth\AccountSessionIsolation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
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

    public function test_conflict_logout_clears_the_active_account_and_returns_to_the_requested_login(): void
    {
        $vendor = Vendor::factory()->approved()->create();

        $this->actingAs($vendor, 'vendor')
            ->post(route('account-conflict.logout'), ['return_to' => '/admin/login'])
            ->assertRedirect('/admin/login');

        $this->get('/admin/login')
            ->assertOk();
    }

    public function test_a_successful_login_keeps_only_its_own_guard_in_the_browser_session(): void
    {
        $vendor = Vendor::factory()->approved()->create();
        $driver = DeliveryDriver::factory()->create();

        $this->actingAs($vendor, 'vendor')
            ->actingAs($driver, 'delivery_driver');

        AccountSessionIsolation::keepOnly('delivery_driver');

        $this->assertFalse(Auth::guard('vendor')->check());
        $this->assertTrue(Auth::guard('delivery_driver')->check());
    }

    public function test_admin_login_ignores_an_intended_url_from_another_account_area(): void
    {
        $admin = Admin::factory()->create();

        $this->withSession(['url.intended' => route('vendor.dashboard')])
            ->post(route('admin.login.store'), ['login' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard.home'));
    }
}
