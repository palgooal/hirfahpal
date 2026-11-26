<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Notifications\VendorRegistrationReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class VendorRegistrationNotificationController extends Controller
{
    public function visit(Request $request, string $notification): RedirectResponse
    {
        $this->authorizeVendorReview($request);

        $this->notification($request, $notification)->markAsRead();

        return redirect()->route('dashboard.vendors.index', ['approval_status' => 'pending']);
    }

    public function destroy(Request $request, string $notification): RedirectResponse
    {
        $this->authorizeVendorReview($request);

        $this->notification($request, $notification)->delete();

        return back();
    }

    private function notification(Request $request, string $notification): DatabaseNotification
    {
        return $request->user('admin')
            ->notifications()
            ->whereKey($notification)
            ->where('type', VendorRegistrationReceived::class)
            ->firstOrFail();
    }

    private function authorizeVendorReview(Request $request): void
    {
        $admin = $request->user('admin');

        abort_unless($admin?->isSuperAdmin() || $admin?->hasAbility('vendors.view'), 403);
    }
}
