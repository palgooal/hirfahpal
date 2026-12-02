<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\DeliveryDriver;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrossAccountRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_account_cannot_open_another_account_types_registration(): void
    {
        foreach ([
            'customer to vendor' => ['customer', fn () => Customer::factory()->create(), 'vendor.register'],
            'vendor to delivery driver' => ['vendor', fn () => Vendor::factory()->approved()->create(), 'delivery-driver.register'],
            'delivery driver to customer' => ['delivery_driver', fn () => DeliveryDriver::factory()->create(), 'customer.register'],
            'admin to vendor' => ['admin', fn () => Admin::factory()->create(), 'vendor.register'],
        ] as $label => [$guard, $createAccount, $registrationRoute]) {
            $this->actingAs($createAccount(), $guard)
                ->get(route($registrationRoute))
                ->assertConflict()
                ->assertSee('لا يمكن إنشاء حساب جديد أثناء تسجيل الدخول', false)
                ->assertSee('سجّل الخروج من حسابك الحالي قبل إنشاء حساب من نوع آخر.', false)
                ->assertSee('تسجيل الخروج', false);

            auth()->guard($guard)->logout();
        }
    }

    public function test_an_active_customer_cannot_submit_a_vendor_registration(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs($customer, 'customer')
            ->post(route('vendor.register.store'), [
                'full_name' => 'New Vendor',
                'phone' => '0595550000',
                'email' => 'new-vendor@example.com',
                'password' => 'secret-password',
                'password_confirmation' => 'secret-password',
                'terms' => '1',
            ])
            ->assertConflict()
            ->assertSee('سجّل الخروج من حسابك الحالي قبل إنشاء حساب من نوع آخر.');

        $this->assertSame(0, Vendor::count());
        $this->assertAuthenticatedAs($customer, 'customer');
    }
}
