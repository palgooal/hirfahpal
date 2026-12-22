<?php

namespace App\Support\Storefront;

use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** The checkout delivery promise: the slowest item preparation time plus one delivery day. */
class DeliveryScheduling
{
    public const DELIVERY_DAYS = 1;

    public const BOOKING_WINDOW_DAYS = 60;

    /** @param Collection<int, Product> $products */
    public static function minimumDate(Collection $products, ?CarbonImmutable $today = null): CarbonImmutable
    {
        $preparationDays = $products
            ->map(fn (Product $product): int => max(0, (int) ($product->preparation_days ?? $product->vendor?->profile?->preparation_days ?? 0)))
            ->max() ?? 0;

        return ($today ?? CarbonImmutable::today())->addDays($preparationDays + self::DELIVERY_DAYS);
    }

    /** @param Collection<int, Product> $products
     * @return array{required: bool, earliest_date: string, latest_date: string, unavailable_dates: list<string>, slots: list<array{key: string, range: string, available: bool}>, calendar_start_date: string}
     */
    public static function forProducts(Collection $products): array
    {
        $today = CarbonImmutable::today();
        $minimum = self::minimumDate($products, $today);

        return [
            'required' => true,
            'earliest_date' => $minimum->toDateString(),
            'latest_date' => $minimum->addDays(self::BOOKING_WINDOW_DAYS)->toDateString(),
            // Kept for the calendar legend; the server still validates the minimum date below.
            'unavailable_dates' => collect(range(0, max(0, $today->diffInDays($minimum) - 1)))
                ->map(fn (int $days): string => $today->addDays($days)->toDateString())
                ->all(),
            'slots' => [
                ['key' => 'morning', 'range' => '09:00 - 12:00', 'available' => true],
                ['key' => 'afternoon', 'range' => '12:00 - 17:00', 'available' => true],
                ['key' => 'evening', 'range' => '17:00 - 21:00', 'available' => true],
            ],
            // Start this month so the preparation and delivery buffer is visible as disabled days.
            'calendar_start_date' => $today->toDateString(),
        ];
    }
}
