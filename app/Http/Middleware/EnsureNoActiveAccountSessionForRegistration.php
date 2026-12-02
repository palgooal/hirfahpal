<?php

namespace App\Http\Middleware;

use App\Support\Auth\AccountGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureNoActiveAccountSessionForRegistration
{
    /**
     * A browser session must represent one account while registering. This
     * prevents a signed-in account from creating or being confused with a
     * second account type in the same session.
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($this->accountRoutes() as $guard => $routes) {
            if (Auth::guard($guard)->check()) {
                return response()->view('auth.active-account-conflict', [
                    'dashboardRoute' => $routes['dashboard'],
                    'logoutRoute' => $routes['logout'],
                ], Response::HTTP_CONFLICT);
            }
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

        $routes['admin'] = [
            'dashboard' => 'dashboard.home',
            'logout' => 'admin.logout',
        ];
        $routes['web'] = [
            'dashboard' => 'home',
            'logout' => 'logout',
        ];

        return $routes;
    }
}
