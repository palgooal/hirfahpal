<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\Vendor;
use App\Models\VendorProfile;
use App\Support\Storefront\DeliveryScheduling;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Tests\TestCase;

class DeliverySchedulingTest extends TestCase
{
    public function test_it_uses_the_longest_product_preparation_time_plus_one_delivery_day(): void
    {
        $vendor = new Vendor;
        $vendor->setRelation('profile', new VendorProfile(['preparation_days' => 1]));

        $fast = new Product(['preparation_days' => 1]);
        $fast->setRelation('vendor', $vendor);
        $slow = new Product(['preparation_days' => 2]);
        $slow->setRelation('vendor', $vendor);

        $minimum = DeliveryScheduling::minimumDate(new Collection([$fast, $slow]), CarbonImmutable::create(2026, 12, 22));

        $this->assertSame('2026-12-25', $minimum->toDateString());
    }

    public function test_the_calendar_blocks_the_preparation_and_delivery_buffer(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-22'));

        try {
            $product = new Product(['preparation_days' => 2]);
            $schedule = DeliveryScheduling::forProducts(new Collection([$product]));

            $this->assertSame('2026-12-25', $schedule['earliest_date']);
            $this->assertSame(['2026-12-22', '2026-12-23', '2026-12-24'], $schedule['unavailable_dates']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
