<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SystemAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();

        abort_unless($user?->isSystemAdmin(), 403, 'System admin access required');
        abort_unless($user->hasAdminTwoFactor(), 403, 'Enable two-factor authentication to use System Admin');
        // An impersonation token belongs to a non-admin, so this should never trip; it's belt and braces against chaining.
        abort_if($request->bearerToken() && Auth::payload()->get('impersonator_id'), 403, 'Not available while impersonating');

        return $next($request);
    }
}
