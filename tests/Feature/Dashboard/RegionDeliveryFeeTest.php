<?php

namespace Tests\Feature\Dashboard;

use App\Models\Admin;
use App\Models\Region;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegionDeliveryFeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_saves_a_delivery_fee_when_creating_a_region(): void
    {
        $admin = Admin::factory()->create(['super_admin' => true]);

        $this->actingAs($admin, 'admin')
            ->post(route('dashboard.setting.locations.regions.store'), [
                'location_form' => 'region',
                'name' => 'Northern region',
                'delivery_fee' => '8.50',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('8.50', Region::query()->sole()->delivery_fee);
    }

    public function test_region_delivery_fee_must_be_a_non_negative_two_decimal_amount(): void
    {
        $admin = Admin::factory()->create(['super_admin' => true]);

        foreach (['-1', '12.345', 'fee'] as $fee) {
            $this->actingAs($admin, 'admin')
                ->from(route('dashboard.setting.locations.index'))
                ->post(route('dashboard.setting.locations.regions.store'), [
                    'location_form' => 'region',
                    'name' => 'Region '.$fee,
                    'delivery_fee' => $fee,
                ])
                ->assertSessionHasErrors('delivery_fee');
        }
    }
}
