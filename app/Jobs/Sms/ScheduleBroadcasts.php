<?php

namespace App\Jobs\Sms;

use App\Models\SmsBroadcast;
use App\Scopes\SmsAccountScope;
use Illuminate\Support\Facades\Log;

class ScheduleBroadcasts {

    public function __invoke()
    {
        $broadcasts = SmsBroadcast::withoutGlobalScope(SmsAccountScope::class)
            ->unsent()
            ->readyToSend()
            ->where(function($query) {
                $query->where('sent_offset', 0)->orWhereNull('sent_offset');
            })
            ->get();

        $broadcasts->each(function(SmsBroadcast $broadcast) {
            if( $broadcast->hasFailedMaxSendAttempts() || $broadcast->isBlockedDueToMaxSendAttempts() ) {
                // silently skip broadcasts that have already failed the maximum number of send attempts to avoid unnecessary log noise. 
                // The ProcessBroadcast job will log the blocked attempts.
                return;
            }

            Log::info("Scheduled SMS Broadcast {$broadcast->id} to {$broadcast->list_name}");
            ProcessBroadcast::dispatch($broadcast);
        });

    }
}
