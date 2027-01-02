<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\VendorOrder;
use App\Notifications\DeliveryOrderUpdate;
use App\Notifications\OrderDeliveryScheduled;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class DeliveryNotificationController extends Controller
{
    public function visit(Request $request, string $notification): RedirectResponse
    {
        $notification = $this->notification($request, $notification);
        if ($notification->type === OrderDeliveryScheduled::class) {
            $order = Order::query()->findOrFail($notification->data['order_id'] ?? 0);
            $notification->markAsRead();

            return redirect()->route('dashboard.orders.show', $order);
        }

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
        $notification = $admin->notifications()->whereKey($id)
            ->whereIn('type', [DeliveryOrderUpdate::class, OrderDeliveryScheduled::class])->firstOrFail();
        $ability = $notification->type === OrderDeliveryScheduled::class ? 'orders.view' : 'vendor-orders.view';
        abort_unless($admin->isSuperAdmin() || $admin->hasAbility($ability), 403);

        return $notification;
    }
}
