<?php

namespace App\Mail;

use App\Models\MemberAccount;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use romanzipp\QueueMonitor\Traits\IsMonitored;

class WeeklyReEngagementDigest extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, IsMonitored;

    public function __construct(
        public MemberAccount $memberAccount,
        public array $payload,
        public CarbonInterface $asOf
    ) {
    }

    public function build()
    {
        $memberName = $this->memberAccount->member?->first_name ?? $this->memberAccount->member?->name ?? 'there';

        return $this->subject('We have missed you - here is what happened in your organisations')
            ->markdown('emails.users.weekly-reengagement', [
                'member_name' => $memberName,
                'payload' => $this->payload,
                'as_of' => $this->asOf,
                'url' => config('app.web_url') . "/portal/home",
            ]);
    }
}
