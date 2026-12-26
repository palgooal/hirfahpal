<?php

namespace App\Support\Orders;

final class VendorOrderProgress
{
    /** @return array<string, string> */
    public static function stages(string $status): array
    {
        $rank = match ($status) {
            'accepted', 'preparing' => 1,
            'ready_for_delivery', 'assigned' => 1,
            'out_for_delivery' => 2,
            'delivered', 'completed' => 3,
            default => 0,
        };

        $current = match ($status) {
            'accepted', 'preparing' => 1,
            'out_for_delivery' => 2,
            default => 0,
        };

        return collect([1 => 'قيد التجهيز', 2 => 'قيد التوصيل', 3 => 'تم التوصيل'])
            ->mapWithKeys(fn (string $label, int $step) => [$label => $step === $current ? 'current' : ($step <= $rank ? 'done' : 'upcoming')])
            ->all();
    }

    public static function isStopped(string $status): bool
    {
        return in_array($status, ['rejected', 'cancelled'], true);
    }
}
