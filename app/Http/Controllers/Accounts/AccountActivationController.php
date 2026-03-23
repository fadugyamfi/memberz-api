<?php

namespace App\Http\Controllers\Accounts;


use App\Models\OrganisationAccount;
use App\Notifications\AccountActivationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class AccountActivationController
{
    public function __invoke(Request $request, OrganisationAccount $organisationAccount): JsonResponse
    {
        Log::debug('Resending account activation email for organisation account', ['organisation_account_id' => $organisationAccount->id]);
        
        $organisationAccount->sendAccountCreatedNotification();

        return response()->json([
            'message' => 'Account activation email resent'
        ], 200);
    }
}