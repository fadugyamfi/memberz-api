<?php

namespace App\Observers;

use App\Models\SmsBroadcast;
use Illuminate\Support\Facades\Auth;

class SmsBroadcastObserver
{
    /**
     * Handle the SmsBroadcast "created" event.
     *
     * @param  \App\Models\SmsBroadcast  $smsBroadcast
     * @return void
     */
    public function creating(SmsBroadcast $smsBroadcast)
    {
        /** @var \App\Models\MemberAccount $user */
        $user = Auth::user();
        $smsBroadcast->scheduled_by = $user->tenantAccount->id;
    }
}
