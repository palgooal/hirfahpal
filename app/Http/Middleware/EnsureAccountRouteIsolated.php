<?php

namespace App\Http\Middleware;

use App\Support\Auth\AccountGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps each account area's URLs separate from every other signed-in account.
 *
 * A Laravel session can hold credentials for more than one guard. Without this
 * check, a vendor session may visit a delivery-driver guest page (or vice
 * versa) and be redirected by that area's guest middleware. That is confusing
 * and can also allow a second guard to be signed in in the same browser.
 */
class EnsureAccountRouteIsolated
{
    public function handle(Request $request, Closure $next, string $expectedGuard): Response
    {
        foreach ($this->accountRoutes() as $guard => $routes) {
            if ($guard === $expectedGuard || ! Auth::guard($guard)->check()) {
                continue;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sign out of the active account before accessing a different account area.',
                ], Response::HTTP_CONFLICT);
            }

            return response()->view('auth.active-account-conflict', [
                'dashboardRoute' => $routes['dashboard'],
                'logoutRoute' => $routes['logout'],
            ], Response::HTTP_CONFLICT);
        }

        return $next($request);
    }

    /** @return array<string, array{dashboard: string, logout: string}> */
    private function accountRoutes(): array
    {
        $routes = [];

        foreach (AccountGuard::all() as $account) {
            $routes[$account['guard']] = [
                'dashboard' => $account['dashboard_route'],
                'logout' => $account['route'].'.logout',
            ];
        }

        $routes['admin'] = ['dashboard' => 'dashboard.home', 'logout' => 'admin.logout'];
        $routes['web'] = ['dashboard' => 'home', 'logout' => 'logout'];

        return $routes;
    }
}
