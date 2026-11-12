<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotImpersonating
{
    public function handle(Request $request, Closure $next)
    {
        // Auth::check() parses the token itself, so this also works on routes outside auth:api (auth/refresh).
        abort_if($request->bearerToken() && Auth::check() && Auth::payload()->get('impersonator_id'), 403, 'Not available during a support session');

        return $next($request);
    }
}
