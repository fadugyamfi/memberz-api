<?php

namespace App\Http\Middleware;

use App\Models\MemberAccount;
use Closure;
use Illuminate\Http\Request;

class SystemAdminWebSession
{
    public function handle(Request $request, Closure $next)
    {
        $id = $request->session()->get('system_admin_id');
        $account = $id ? MemberAccount::find($id) : null;

        // Re-checked on every request: revoking the flag or disabling 2FA ends access immediately.
        abort_unless($account?->isSystemAdmin() && $account->hasAdminTwoFactor(), 403);

        // The viewer deletes files via GET (?del= / ?delall=), which any link could trigger. Keep it read-only.
        abort_if($request->hasAny(['del', 'delall']), 403, 'Deleting logs is disabled');

        return $next($request);
    }
}
