<?php

namespace App\Http\Controllers\Admin;

use App\Models\MemberAccount;
use App\Services\AuthLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class ImpersonationController extends AdminController
{
    private const TTL_MINUTES = 60;

    public function store(Request $request, int $memberAccount, AuthLogService $logger)
    {
        $admin = Auth::user();
        $target = MemberAccount::withoutGlobalScopes()->with('member')->findOrFail($memberAccount);

        abort_if($target->id === $admin->id, 422, 'You cannot impersonate yourself');
        abort_if($target->isSystemAdmin(), 422, 'System admins cannot be impersonated');
        abort_if($target->active != 1 || $target->deleted == 1, 422, 'Account is inactive');
        abort_unless($target->organisationAccounts()->exists(), 422, 'User has no organisation accounts');

        // fromUser() mints a token without touching the current request's authenticated user.
        $factory = JWTAuth::factory();
        $previousTtl = $factory->getTTL();
        $factory->setTTL(self::TTL_MINUTES);
        try {
            $token = JWTAuth::claims(['impersonator_id' => $admin->id])->fromUser($target);
        } finally {
            $factory->setTTL($previousTtl); // don't leak the short TTL into later tokens in this process
            // ...nor the impersonator_id claim: the factory accumulates claims across make() calls
            $factory->emptyClaims();
            JWTAuth::customClaims([]);
        }

        $logger->logImpersonationStart($admin, $target, $request->ip(), $request->userAgent());

        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => self::TTL_MINUTES * 60,
            'impersonating' => ['id' => $target->id, 'name' => $target->member?->name],
        ]);
    }

    /**
     * End a support session: swap the impersonation token for a fresh token for the admin.
     * Lives outside the admin group on purpose, because the caller is the impersonated (non-admin) user.
     */
    public function destroy(Request $request, AuthLogService $logger)
    {
        $impersonatorId = $request->bearerToken() ? Auth::payload()->get('impersonator_id') : null;
        abort_unless($impersonatorId, 422, 'Not in a support session');

        $admin = MemberAccount::withoutGlobalScopes()->find($impersonatorId);
        // Re-checked against the DB: revoking the flag mid-session means there is no admin to return to.
        abort_unless($admin && $admin->active == 1 && $admin->deleted == 0 && $admin->isSystemAdmin(), 403, 'Administrator account is no longer available');

        $target = Auth::user();
        JWTAuth::factory()->emptyClaims();
        JWTAuth::customClaims([]);
        $token = JWTAuth::fromUser($admin); // default TTL, no impersonator_id claim
        $logger->logImpersonationEnd($admin, $target);
        Auth::invalidate(); // the impersonation token stops working immediately

        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => JWTAuth::factory()->getTTL() * 60,
        ]);
    }
}
