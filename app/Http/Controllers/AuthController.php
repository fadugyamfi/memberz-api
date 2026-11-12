<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\TwoFaCheckRequest;
use App\Models\MemberAccount;
use App\Services\AuthLogService;
use App\Services\TwoFactorAuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Log;

/**
 * @group Auth
 */
class AuthController extends Controller
{

    /**
     * @var MemberAccount $account
     */
    private $account;

    public function __construct(private AuthLogService $authLogger, private TwoFactorAuthService $twofaService)
    {
        $this->account = Auth::user() ?? null;
    }

    /**
     * Login
     *
     * Get a JWT via given credentials.
     *
     * @return \Illuminate\Http\JsonResponse
     * @unauthenticated
     */
    public function login(LoginRequest $request)
    {
        $credentials  = $this->getLoginCredentials($request);

        if (!$token = Auth::attempt($credentials)) {
            Log::debug("Standard login attempt failed. Trying old login format");
            return $this->oldLoginAttempt($request);
        }

        $this->account = Auth::user();

        $maskedUsername = $this->maskUsername($credentials['username']);
        Log::debug("Standard Login attempt successful for {$maskedUsername}");

        $this->authLogger->logLoginSuccess($this->account);

        if ($this->account->isTwoFARequired()) {

            if( filter_var($request->username, FILTER_VALIDATE_EMAIL) ) {
                $this->twofaService->handleTwoFactorAuthByEmail($this->account);
            } else {
                $this->twofaService->handleTwoFactorAuthBySMS($this->account);
            }

            return response()->json(['status' => '2fa', 'message' => '2FA Code Required']);
        }


        return $this->respondWithToken($token);
    }

    private function getLoginCredentials(Request $request) : array
    {
        $username = $request->username;

        if (!filter_var($username, FILTER_VALIDATE_EMAIL)) {
            Log::debug("Login using non-email identifier, checking for mobile number match for username: " . $username);
            $memberAccount = MemberAccount::where('mobile_number', $username)->orWhere('mobile_number', 'like', '%' . $username)->first();
            if( $memberAccount ) {
                Log::debug("Login using mobile number matched to account id: " . $memberAccount->id);
                $username = $memberAccount->username;
            }
        }

        return ['username' => $username, 'password' => $request->password, 'active' => 1];
    }

    public function oldLoginAttempt(Request $request)
    {
        $credentials  = $this->getLoginCredentials($request);

        $account = MemberAccount::where('username', $credentials['username'])->where('active', 1)->first();

        if (!$account) {
            Log::debug("OLD Login: Account not found for username");
            return response()->json(['error' => 'Unauthorized', 'message' => 'Account not found'], 404);
        }

        $credentials['password'] = md5($credentials['password'] . $account->pass_salt);

        if (!$token = Auth::attempt($credentials)) {
            Log::debug("OLD Login: Account found, password could not be validated");
            $this->authLogger->logLoginFailure($account);
            return response()->json(['error' => 'Unauthorized', 'message' => 'Old login credentials invalid'], 401);
        }

        $this->authLogger->logLoginSuccess($account);
        $maskedUsername = $this->maskUsername($credentials['username']);
        Log::debug("OLD Login: Attempt successful for {$maskedUsername}");

        $this->account = Auth::user();

        if ($this->account->isTwoFARequired()) {
            $this->twofaService->handleTwoFactorAuthByEmail($this->account);
            return response()->json(['status' => '2fa', 'message' => '2FA Code Required']);
        }

        
        return $this->respondWithToken($token, true);
    }
        
    /**
     * Keeps on the first 4 characters of the username / email and replaces the rest with *
     * until the @ and then shows the rest of the domain.
     */
    private function maskUsername(string $username) {
        return Str::mask($username, '*', 4, strpos($username, '@') - 4);
    }

    /**
     * User Profile
     *
     * Get the authenticated User.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function me()
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json(["status" => "error", 'message' => __("Unauthenticated")], 404);
        }

        $memberAccount = MemberAccount::with([
            'member.profilePhoto',
            'organisationAccounts' => function ($q) {
                $q->active()->with('organisation');
            }
        ])->find($user->id);

        return response()->json($memberAccount);
    }


    /**
     * Get the validity of 2FA code
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function twoFaValidate(TwoFaCheckRequest $request)
    {
        $memberAccount = MemberAccount::byUsername($request->username)->first();

        if (!$this->twofaService->isValid($request->code, $memberAccount)) {
            return response()->json(['status' => "error", 'message' => __("Invalid 2FA Code or 2FA Code Expired")], 404);
        }

        $credentials = $this->getLoginCredentials($request);

        if (!$token = Auth::attempt($credentials)) {
            $account = MemberAccount::byUsername($credentials['username'])->first();

            $credentials['password'] = md5($credentials['password'] . $account->pass_salt);
            $token = Auth::attempt($credentials);

            if( !$token ) {
                return response()->json(['message' => 'Invalid login with both old and new credentials'], 401);
            }
        }

        return $this->respondWithToken($token, true);
    }

    /**
     * Logout
     *
     * Log the user out (Invalidate the token).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout()
    {
        /** @var \App\Models\MemberAccount $account */
        $account = Auth::user();

        if ($impersonatorId = Auth::payload()->get('impersonator_id')) {
            if ($admin = MemberAccount::find($impersonatorId)) {
                $this->authLogger->logImpersonationEnd($admin, $account);
            }
        }

        $this->authLogger->logLogout($account);

        Auth::logout();

        return response()->json(['message' => __('Successfully logged out')]);
    }

    /**
     * Refresh a token.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh()
    {
        return $this->respondWithToken(Auth::refresh());
    }

    /**
     * Get the token array structure.
     *
     * @param  string $token
     *
     * @return \Illuminate\Http\JsonResponse
     */
    protected function respondWithToken($token, $oldLoginAttempt = false)
    {
        return response()->json([
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => Auth::factory()->getTTL() * 60,
            'old_login' => $oldLoginAttempt
        ]);
    }
}
