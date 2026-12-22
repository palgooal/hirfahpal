<?php

namespace App\Notifications;

use App\Models\VendorOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class VendorOrderPlaced extends Notification
{
    use Queueable;

    public function __construct(private readonly VendorOrder $vendorOrder) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $items = $this->vendorOrder->items;

        return [
            'vendor_order_id' => $this->vendorOrder->id,
            'order_number' => $this->vendorOrder->number,
            'product_name' => $items->first()?->product_name ?? '',
            'item_count' => $items->sum('quantity'),
            'requested_delivery_date' => $this->vendorOrder->order?->requested_delivery_date?->toDateString(),
            'delivery_time_slot' => $this->vendorOrder->order?->delivery_time_slot,
        ];
    }
}
