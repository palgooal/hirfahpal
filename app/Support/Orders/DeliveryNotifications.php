<?php

namespace App\Support\Orders;

use App\Models\Admin;
use App\Models\DeliveryAssignment;
use App\Notifications\DeliveryOrderUpdate;

class DeliveryNotifications
{
    public static function send(DeliveryAssignment $assignment, string $event): void
    {
        $assignment->loadMissing(['vendorOrder.vendor', 'deliveryDriver']);
        if ($event === 'delivered') {
            $assignment->vendorOrder->vendor?->notify(new DeliveryOrderUpdate($assignment, $event));
        }

        Admin::query()->where('status', 'active')
            ->where(fn ($query) => $query->where('super_admin', true)
                ->orWhereHas('roles', fn ($roles) => $roles->where('role_name', 'vendor-orders.view')->where('ability', 'allow')))
            ->get()->each(fn (Admin $admin) => $admin->notify(new DeliveryOrderUpdate($assignment, $event)));
    }
}
