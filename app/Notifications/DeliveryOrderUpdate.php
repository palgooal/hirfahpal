<?php

namespace App\Notifications;

use App\Models\DeliveryAssignment;
use Illuminate\Notifications\Notification;

class DeliveryOrderUpdate extends Notification
{
    public function __construct(private readonly DeliveryAssignment $assignment, private readonly string $event) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'vendor_order_id' => $this->assignment->vendor_order_id,
            'vendor_order_number' => $this->assignment->vendorOrder->number,
            'vendor_name' => $this->assignment->vendorOrder->vendor->name,
            'driver_name' => $this->assignment->deliveryDriver->name,
        ];
    }
}
