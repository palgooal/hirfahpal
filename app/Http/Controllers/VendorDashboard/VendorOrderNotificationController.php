<?php

namespace App\Http\Controllers\VendorDashboard;

use App\Http\Controllers\Controller;
use App\Models\VendorOrder;
use App\Notifications\DeliveryOrderUpdate;
use App\Notifications\VendorOrderPlaced;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class VendorOrderNotificationController extends Controller
{
    public function visit(Request $request, string $notification): RedirectResponse
    {
        $vendor = $request->user('vendor');
        $notification = $this->notification($request, $notification);
        $vendorOrder = VendorOrder::query()
            ->whereKey($notification->data['vendor_order_id'] ?? 0)
            ->where('vendor_id', $vendor->id)
            ->firstOrFail();

        $notification->markAsRead();

        return redirect()->route('vendor.dashboard.orders.details', $vendorOrder);
    }

    public function destroy(Request $request, string $notification): RedirectResponse
    {
        $this->notification($request, $notification)->delete();

        return back();
    }

    private function notification(Request $request, string $notification): DatabaseNotification
    {
        return $request->user('vendor')
            ->notifications()
            ->whereKey($notification)
            ->whereIn('type', [VendorOrderPlaced::class, DeliveryOrderUpdate::class])
            ->firstOrFail();
    }
}
