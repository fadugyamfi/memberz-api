<?php

namespace App\Jobs\Sms;

use App\Models\OrganisationMember;
use App\Models\SmsAccountMessage;
use App\Models\SmsBroadcast;
use App\Services\Sms\SmsBroadcastListService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use romanzipp\QueueMonitor\Traits\IsMonitored;
use Spatie\SlackAlerts\Facades\SlackAlert;

class ProcessBroadcast implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, IsMonitored;

    private SmsBroadcastListService $smsBroadcastListService;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct(public SmsBroadcast $broadcast)
    {

    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(SmsBroadcastListService $smsBroadcastListService)
    {
        Log::info("Processing Broadcast {$this->broadcast->id}");

        $this->smsBroadcastListService = $smsBroadcastListService;

        $smsAccount = $this->broadcast->smsAccount;
        $organisation = $smsAccount->organisation;

        if( !$smsAccount && !$organisation ) {
            Log::error("No Sms Account or Organisation found for Broadcast {$this->broadcast->id}");
            return;
        }   

        if( $this->broadcast->hasFailedMaxSendAttempts() ) {
            Log::error("Broadcast {$this->broadcast->id} has already failed the maximum number of send attempts. No further attempts will be made.");
            $this->broadcast->storeSendAttemptMetadata('blocked', 'Maximum send attempts reached.');
            SlackAlert::message("Broadcast {$this->broadcast->id} has been blocked from further send attempts after reaching the maximum number of failed attempts.");
            return;
        }

        $totalContacts = $this->getTotalContacts();
        $totalMessages = $this->broadcast->message_pages * $totalContacts;
        $insufficientCreditForMessages = $smsAccount->available_credit < $totalMessages;

        Log::info("Broadcast {$this->broadcast->id} has {$totalContacts} contacts to message. Total messages to send (including message length): {$totalMessages}. Sms Account has {$smsAccount->available_credit} credits available.");

        if( !$smsAccount->hasCredit() || $insufficientCreditForMessages ) {
            $this->broadcast->storeSendAttemptMetadata('failed', SmsBroadcast::INSUFFICIENT_CREDITS_FAILURE_REASON . ". {$totalMessages} Required, {$smsAccount->available_credit} Available");
            $this->broadcast->scheduleNextAttempt();
            $this->broadcast->notifyInsufficientCredits();
            Log::error("Notified scheduler of insufficient Sms Account Credits for {$organisation->name}. Broadcast Rescheduled For +" . SmsBroadcast::RESCHEDULE_HOURS_ON_FAILURE . " hours");
            return;
        }

        try {
            if( $this->broadcast->organisationMemberCategory ) {
                $this->sendMessagesToMembershipCategory();
            } else {
                $this->sendMessagesToBroadcastList();
            }
        } catch (\Exception | \Throwable $e) {
            Log::error("Error processing Broadcast {$this->broadcast->id}: " . $e->getMessage());
            $this->broadcast->storeSendAttemptMetadata('failed', "Error processing broadcast: " . $e->getMessage());
            $this->broadcast->temporarilyRescheduleNextAttempt();
            Log::error("Broadcast {$this->broadcast->id} Rescheduled For +" . SmsBroadcast::TEMPORARY_RESCHEDULE_HOURS_ON_FAILURE . " hours due to processing error");
            SlackAlert::message("Error processing Broadcast {$this->broadcast->id}: " . $e->getMessage());
        } 
    }

    private function sendMessagesToBroadcastList() {
        $job = $this;

        if( !$this->broadcast->smsBroadcastList ) {
            Log::info("No Broadcast List for Broadcast {$this->broadcast->id}");
            return;
        }

        $query = $this->smsBroadcastListService->getContactsQuery($this->broadcast->smsBroadcastList);
        $contactsToMessage = $query->count();

        if( $contactsToMessage == 0 ) {
            Log::info("No memberships retrieved for broadcast list {$this->broadcast->smsBroadcastList->name} to message");
            $this->markBroadcastProcessedAsUnsent();
            return;
        }

        $query->chunk(500, function(Collection $contacts) use($job) {
            $job->messageContacts($contacts);
        });

        $this->markBroadcastProcessedAsSent();
    }

    private function sendMessagesToMembershipCategory() {
        $job = $this;

        if( !$this->broadcast->organisationMemberCategory ) {
            Log::info("No Membership Category for Broadcast {$this->broadcast->id}");
            return;
        }

        $query = $this->broadcast->organisationMemberCategory->organisationMembers()->latest();

        if( $query->count() == 0 ) {
            Log::info("No memberships in category {$this->broadcast->organisationMemberCategory->name} to message");
            $this->markBroadcastProcessedAsUnsent();
            return;
        }

        $query->chunk(500, function(Collection $contacts) use($job) {
            $job->messageContacts($contacts);
        });

        $this->markBroadcastProcessedAsSent();
    }

    /**
     * Dispatch Sms Messages to the supplied contacts and mark the broacast as incremented
     */
    private function messageContacts(Collection $contacts) {
        Log::info("Sending messages to " . count($contacts) . " contacts with sender_id {$this->broadcast->sender_id}");
        $membership = null;

        foreach($contacts as $contact) {
            $membership = $contact;

            if( $contact->membership_id != null ) {
                $membership = OrganisationMember::find($contact->membership_id);
            }

            // skip members without phone number
            if( !$membership->member->mobile_number ) {
                Log::error("BROADCAST: Skipping membership without phone number: {$membership->member->name}");
                continue;
            }

            // create an instant message which will be scheduled for sending in the SmsAccountMessageObserver
            SmsAccountMessage::create([
                'module_sms_account_broadcast_id' => $this->broadcast->id,
                'module_sms_account_id' => $this->broadcast->module_sms_account_id,
                'organisation_id' => $this->broadcast->organisation_id,
                'member_id' => $membership->member_id,
                'to' => $membership->member->mobile_number,
                'message' => $this->broadcast->personalize($membership, $this->broadcast->smsAccount, $this->broadcast->message),
                'sent_by' => $this->broadcast->scheduled_by,
                'sender_id' => $this->broadcast->sender_id,
            ]);
        }

        $this->broadcast->sent_offset += count($contacts);
        $this->broadcast->save();

        Log::info("Sent messages to " . count($contacts) . " contacts with sender_id {$this->broadcast->sender_id}");
    }

    private function getTotalContacts() {
        return $this->broadcast->smsBroadcastList
            ? $this->smsBroadcastListService->getContactsQuery($this->broadcast->smsBroadcastList)->count()
            : $this->broadcast->organisationMemberCategory?->organisationMembers()->count();
    }

    private function markBroadcastProcessedAsUnsent() {
        $this->broadcast->sent_offset = 500;
        $this->broadcast->sent_pages = 0;
        $this->broadcast->sent_count = 0;
        $this->broadcast->sent = 1;
        $this->broadcast->storeSendAttemptMetadata('failed', 'No contacts to message');
        $this->broadcast->save();
        
        $this->broadcast->notifyProcessed();
        Log::info("Broadcast {$this->broadcast->id} not sent. No contacts to message");
    }

    private function markBroadcastProcessedAsSent() {
        $this->broadcast->sent = 1;
        $this->broadcast->storeSendAttemptMetadata('success', 'Messages scheduled for sending');
        $this->broadcast->save();

        $this->broadcast->notifyProcessed();
        Log::info("All messages for Broadcast {$this->broadcast->id} scheduled to be sent.");
    }
}
