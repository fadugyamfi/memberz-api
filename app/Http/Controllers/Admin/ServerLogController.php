<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MemberAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ServerLogController extends Controller
{
    /** POST admin/server_logs/link: single-use signed hand-off to the browser-only log viewer. */
    public function link()
    {
        $nonce = Str::random(40);
        Cache::put("server_logs_link:{$nonce}", Auth::id(), now()->addMinutes(5));

        return response()->json([
            'url' => URL::temporarySignedRoute('admin.logs.login', now()->addMinutes(5), [
                'account' => Auth::id(),
                'nonce' => $nonce,
            ]),
        ]);
    }

    /** GET admin/logs/login/{account} (web, signed). */
    public function login(Request $request, MemberAccount $account)
    {
        // single use: a copied/leaked link stops working once opened
        abort_unless(Cache::pull("server_logs_link:{$request->nonce}") == $account->id, 403);
        abort_unless($account->isSystemAdmin() && $account->hasAdminTwoFactor(), 403);

        $request->session()->regenerate();
        $request->session()->put('system_admin_id', $account->id);

        activity()->inLog('system_admin')->causedBy($account)->event('server_logs.opened')->log('Opened server logs');

        return redirect('/logs');
    }
}
