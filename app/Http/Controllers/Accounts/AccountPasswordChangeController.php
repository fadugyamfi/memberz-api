<?php 

namespace App\Http\Controllers\Accounts;

use App\Models\OrganisationAccount;
use App\Notifications\AccountActivationNotification;
use Illuminate\Http\Request;

class AccountPasswordChangeController
{
    public function __invoke(OrganisationAccount $organisationAccount, Request $request)
    {
        // validate the new password
        $validated = $request->validate([
            'password' => 'required|string|min:8|confirmed'
        ]);

        /** @var \App\Models\MemberAccount $memberAccount */
        $memberAccount = $organisationAccount->memberAccount;

        $memberAccount->fill([
            'password' => bcrypt($validated['password'])
        ])->save();

        $memberAccount->sendPasswordChangedNotification();
        
        return response()->json([
            'message' => 'Password change notification sent'
        ], 200);
    }
}