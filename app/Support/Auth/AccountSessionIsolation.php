<?php

namespace App\Support\Auth;

use Illuminate\Support\Facades\Auth;

/** Ensures one browser session belongs to exactly one marketplace account. */
class AccountSessionIsolation
{
    public static function keepOnly(string $activeGuard): void
    {
        foreach (['web', 'admin', ...array_column(AccountGuard::all(), 'guard')] as $guard) {
            if ($guard !== $activeGuard) {
                Auth::guard($guard)->logout();
            }
        }
    }
}
