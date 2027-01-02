<?php

namespace App\Http\Controllers\DeliveryDriverDashboard;

use App\Http\Controllers\Controller;
use App\Models\DeliveryAssignment;
use App\Support\Orders\DeliveryDriverAssignmentCard;
use App\Support\Orders\DriverCash;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $driver = $request->user('delivery_driver');
        $query = DeliveryAssignment::query()->where('delivery_driver_id', $driver->id);
        $counts = [
            'all' => (clone $query)->count(),
            'new' => (clone $query)->where('status', 'assigned')->count(),
            'active' => (clone $query)->whereIn('status', ['accepted', 'picked_up', 'out_for_delivery'])->count(),
            'completed' => (clone $query)->where('status', 'delivered')->count(),
            'rejected' => (clone $query)->whereNotNull('declined_at')->count(),
            'failed' => (clone $query)->where('status', 'failed')->count(),
        ];
        $filter = $request->query('filter', 'all');
        $filter = is_string($filter) && array_key_exists($filter, $counts) ? $filter : 'all';
        match ($filter) {
            'new' => $query->where('status', 'assigned'),
            'active' => $query->whereIn('status', ['accepted', 'picked_up', 'out_for_delivery']),
            'completed' => $query->where('status', 'delivered'),
            'rejected' => $query->whereNotNull('declined_at'),
            'failed' => $query->where('status', 'failed'),
            default => null,
        };
        $assignments = $query->with([
            'vendorOrder.order.customer',
            // ORD-BE-001: legacy orders without a checkout snapshot fall back to the saved address.
            'vendorOrder.order.address.governorate',
            'vendorOrder.order.address.city',
            'vendorOrder.vendor.profile.governorate',
            'vendorOrder.vendor.profile.city',
            'vendorOrder.items',
        ])
            ->latest()
            ->latest('id')
            ->get();

        return view('delivery-driver.dashboard', [
            'driver' => $driver->load('profile'),
            'assignments' => $assignments,
            // E2-MVP batch 02: what each task card shows, field by field (DeliveryDriverAssignmentCard).
            'cards' => $assignments->mapWithKeys(fn (DeliveryAssignment $assignment) => [$assignment->id => DeliveryDriverAssignmentCard::for($assignment)]),
            'assignedCount' => $counts['new'],
            'activeCount' => $counts['active'],
            'deliveredCount' => $counts['completed'],
            'counts' => $counts,
            'filter' => $filter,
            // E2-MVP batch 05: the driver's own cash custody.
            'cashBalance' => DriverCash::format(DriverCash::summary($driver->id)['balance']),
            'newTasks' => DeliveryAssignment::query()
                ->where('delivery_driver_id', $driver->id)
                ->where('status', 'assigned')
                ->with('vendorOrder:id,number')
                ->latest()
                ->latest('id')
                ->limit(5)
                ->get(),
        ]);
    }
}
