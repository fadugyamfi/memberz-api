<?php

namespace App\Http\Controllers;

use App\Http\Requests\TwoFaCheckRequest;
use App\Http\Requests\TwoFASendCodeRequest;
use App\Services\TwoFactorAuthService;
use Illuminate\Support\Facades\Auth;

/**
 * @group Auth
 */
class TwoFactorAuthController extends Controller
{
    public function __construct(private TwoFactorAuthService $twofaService){}

    /**
     * 2FA - Send Code
     */
    public function sendCode(TwoFASendCodeRequest $request) {
        /** @var \App\Models\MemberAccount $memberAccount */
        $memberAccount = Auth::user();
        if ($request->verification_type == 'email') {
            $this->twofaService->handleTwoFactorAuthByEmail($memberAccount);
        } else if ($request->verification_type == 'mobile_number'){
            $this->twofaService->handleTwoFactorAuthBySMS($memberAccount);
        }

        return response()->json(["status" => "success", "message" => "2FA code sent"]);
    }

    /**
     * 2FA - Enable
     */
    public function enable(TwoFaCheckRequest $request){
        /** @var \App\Models\MemberAccount $memberAccount */
        $memberAccount = Auth::user();
        if(! $this->twofaService->isValid($request->code, $memberAccount)){
            return response()->json(['status' => "error", 'message' => __("Invalid 2FA Code or 2FA Code Expired")], 404);
        }

        $memberAccount->update([ 'email_2fa' => true ]);

        return response()->json(["status" => "success", "message" => __("Two Factor Authentication Enabled")]);
    }

    /**
     * 2FA - Disable
     */
    public function disable(){
        /** @var \App\Models\MemberAccount $memberAccount */
        $memberAccount = Auth::user();
        $memberAccount->update([ 'email_2fa' => false ]);

        return response()->json(["status" => "success", "message" => __("Two Factor Authentication Disabled.")]);
    }
}
