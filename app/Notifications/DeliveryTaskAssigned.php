<?php

namespace App\Notifications;

use App\Models\DeliveryAssignment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DeliveryTaskAssigned extends Notification
{
    use Queueable;

    public function __construct(private readonly DeliveryAssignment $assignment) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, int|string> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'delivery_assignment_id' => $this->assignment->id,
            'vendor_order_id' => $this->assignment->vendor_order_id,
            'vendor_order_number' => $this->assignment->vendorOrder?->number ?? '',
            'requested_delivery_date' => $this->assignment->vendorOrder?->order?->requested_delivery_date?->toDateString(),
            'delivery_time_slot' => $this->assignment->vendorOrder?->order?->delivery_time_slot,
        ];
    }
}
