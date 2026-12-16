<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\DeliveryDriver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryDriverFeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_save_a_delivery_fee_for_one_specific_driver(): void
    {
        $admin = Admin::factory()->create(['super_admin' => true]);
        $driver = DeliveryDriver::factory()->create();
        $otherDriver = DeliveryDriver::factory()->create();
        $driver->profile()->create(['delivery_fee' => '6.00']);
        $otherDriver->profile()->create(['delivery_fee' => '9.00']);

        $this->actingAs($admin, 'admin')
            ->from(route('dashboard.delivery-drivers.show', $driver))
            ->patch(route('dashboard.delivery-drivers.delivery-fee', $driver), ['delivery_fee' => '12.50'])
            ->assertRedirect(route('dashboard.delivery-drivers.show', $driver))
            ->assertSessionHasNoErrors();

        $this->assertSame('12.50', $driver->fresh()->profile->delivery_fee);
        $this->assertSame('9.00', $otherDriver->fresh()->profile->delivery_fee);

        $this->actingAs($admin, 'admin')
            ->get(route('dashboard.delivery-drivers.show', $driver))
            ->assertOk()
            ->assertSee('data-driver-delivery-fee', false)
            ->assertSee('action="'.route('dashboard.delivery-drivers.delivery-fee', $driver).'"', false)
            ->assertSee('value="12.50"', false);
    }

    public function test_driver_delivery_fee_must_be_a_non_negative_amount_with_at_most_two_decimals(): void
    {
        $admin = Admin::factory()->create(['super_admin' => true]);
        $driver = DeliveryDriver::factory()->create();

        foreach (['-1', '10.999', 'abc'] as $fee) {
            $this->actingAs($admin, 'admin')
                ->from(route('dashboard.delivery-drivers.show', $driver))
                ->patch(route('dashboard.delivery-drivers.delivery-fee', $driver), ['delivery_fee' => $fee])
                ->assertSessionHasErrors('delivery_fee');
        }
    }
}
