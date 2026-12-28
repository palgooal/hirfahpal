<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\VendorOrder;
use App\Notifications\DeliveryOrderUpdate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class DeliveryNotificationController extends Controller
{
    public function visit(Request $request, string $notification): RedirectResponse
    {
        $notification = $this->notification($request, $notification);
        $order = VendorOrder::query()->findOrFail($notification->data['vendor_order_id'] ?? 0);
        $notification->markAsRead();

        return redirect()->route('dashboard.vendor-orders.show', $order);
    }

    public function destroy(Request $request, string $notification): RedirectResponse
    {
        $this->notification($request, $notification)->delete();

        return back();
    }

    private function notification(Request $request, string $id): DatabaseNotification
    {
        $admin = $request->user('admin');
        abort_unless($admin->isSuperAdmin() || $admin->hasAbility('vendor-orders.view'), 403);

        return $admin->notifications()->whereKey($id)->where('type', DeliveryOrderUpdate::class)->firstOrFail();
    }
}
