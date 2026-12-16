<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Support\Auth\AccountGuard;
use App\Support\Auth\AccountSessionIsolation;
use App\Support\Auth\GuardLoginService;
use App\Support\Storefront\GuestCartMerger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AccountAuthenticatedSessionController extends Controller
{
    public function create(Request $request): View
    {
        $account = AccountGuard::get($request->route('account_type'));

        return view($account['login_view'] ?? 'auth.accounts.login', [
            'account' => $account,
        ]);
    }

    public function store(Request $request, GuardLoginService $guardLoginService, GuestCartMerger $guestCarts): RedirectResponse
    {
        $account = AccountGuard::get($request->route('account_type'));

        $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $accountType = $request->route('account_type');

        $user = $guardLoginService->authenticate(
            $account['model'],
            $request->string('login')->toString(),
            $request->string('password')->toString(),
            constraint: $accountType === 'vendor'
                ? fn (Builder $query) => $query->where(function (Builder $vendor): void {
                    $vendor
                        ->where('status', '!=', 'active')
                        ->orWhereHas('profile', fn (Builder $profile) => $profile->where('approval_status', 'approved'));
                })
                : null,
            throttleScope: $account['guard'],
        );

        // CUSTOMER-AUTH-A1: the guest cart is found by the session id before regenerate() replaces it.
        $guestCartId = $user instanceof Customer ? $guestCarts->guestCartId($request->session()->getId()) : null;

        AccountSessionIsolation::keepOnly($account['guard']);
        Auth::guard($account['guard'])->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        if ($user instanceof Customer) {
            $guestCarts->mergeAfterAuthentication($guestCartId, $user);
        }

        return redirect()->route($account['dashboard_route']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $account = AccountGuard::get($request->route('account_type'));

        Auth::guard($account['guard'])->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($account['route'].'.login');
    }
}
