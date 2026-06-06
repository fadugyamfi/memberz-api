<?php

namespace App\Models;

use App\Scopes\LatestRecordsScope;
use App\Scopes\SmsAccountScope;
use App\Traits\LogModelActivity;
use App\Traits\SoftDeletesWithActiveFlag;
use App\Traits\HasCakephpTimestamps;
use App\Traits\PersonalizesSmsMessage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\LogOptions;

class SmsBroadcast extends ApiModel
{

    use SoftDeletesWithActiveFlag, HasCakephpTimestamps, LogModelActivity, PersonalizesSmsMessage;

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'module_sms_account_broadcasts';

    /**
     * Attributes that should be mass-assignable.
     *
     * @var array
     */
    protected $fillable = ['module_sms_account_id', 'module_sms_broadcast_list_id', 'organisation_member_category_id', 'message', 'metadata', 'send_at', 'sent_offset', 'sent_count', 'sent_pages', 'sent', 'scheduled_by', 'created', 'modified', 'active'];

    /**
     * The attributes excluded from the model's JSON form.
     *
     * @var array
     */
    protected $hidden = [];

    /**
     * The attributes that should be casted to native types.
     *
     * @var array
     */
    protected $casts = [
        'sent' => 'boolean', 
        'active' => 'boolean',
        'send_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * The attributes that should be mutated to dates.
     *
     * @var array
     */
    protected $dates = ['send_at', 'created', 'modified'];

    const INSUFFICIENT_CREDITS_FAILURE_REASON = 'Insufficient Credits';
    const RESCHEDULE_HOURS_ON_FAILURE = 24;
    const TEMPORARY_RESCHEDULE_HOURS_ON_FAILURE = 1;
    const MAX_SEND_ATTEMPTS = 5;

     /**
     * The "booted" method of the model.
     *
     * @return void
     */

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        static::addGlobalScope(new SmsAccountScope);
        static::addGlobalScope(new LatestRecordsScope);
    }

    public function smsAccount() {
        return $this->belongsTo(SmsAccount::class, 'module_sms_account_id');
    }

    public function smsBroadcastList() {
        return $this->belongsTo(SmsBroadcastList::class, 'module_sms_broadcast_list_id');
    }

    public function organisationMemberCategory() {
        return $this->belongsTo(OrganisationMemberCategory::class);
    }

    public function scheduledBy() {
        return $this->belongsTo(OrganisationAccount::class, 'scheduled_by');
    }

    public function scopeSent(Builder $query) {
        return $query->where('sent', 1);
    }

    public function scopeUnsent(Builder $query) {
        return $query->where('sent', 0);
    }

    public function scopeReadyToSend(Builder $query) {
        return $query->where('send_at', '<=', now()->format('Y-m-d H:i:s')); 
    }

    public function scheduler() {
        return $this->belongsTo(OrganisationAccount::class, 'scheduled_by');
    }

    public function scheduleNextAttempt() {
        $this->send_at = now()->addHours(self::RESCHEDULE_HOURS_ON_FAILURE)->format('Y-m-d H:i:s');
        $this->save();
    }

    public function temporarilyRescheduleNextAttempt() {
        $this->send_at = now()->addHours(self::TEMPORARY_RESCHEDULE_HOURS_ON_FAILURE)->format('Y-m-d H:i:s');
        $this->save();
    }

    public function notifyInsufficientCredits() {
        $this->scheduler?->notifyInsufficientSmsCreditsForBroadcast($this);
    }

    public function notifyProcessed() {
        $this->scheduler?->notifySmsBroadcastProcessed($this);
    }

    public function getMessagePagesAttribute() {
        return ceil(strlen($this->message) / 160);
    }

    public function getSenderIdAttribute() {
        return $this->smsBroadcastList?->sender_id ?? $this->smsAccount->sender_id;
    }

    public function getListNameAttribute() {
        return $this->smsBroadcastList?->name ?? $this->organisationMemberCategory?->name;
    }

    public function storeSendAttemptMetadata(string $status, string $reason = "") {
        $metadata = [];

        if( $this->metadata && is_string($this->metadata) ) {
            $metadata = json_decode($this->metadata, true);
        } else if( is_array($this->metadata) ) {
            $metadata = $this->metadata;
        }

        $attemptCount = isset($metadata['send_attempt']['attempts']) ? $metadata['send_attempt']['attempts'] + 1 : 1;
        
        $metadata['send_attempt'] = [
            'status' => $status,
            'reason' => $reason,
            'attempts' => $attemptCount,
            'attempted_by' => $this->scheduler?->memberAccount?->member?->name ?? "System",
            'attempted_at' => now()->format('Y-m-d H:i:s'),
        ];

        $this->metadata = json_encode($metadata);
        $this->save();
    }

    public function hasFailedMaxSendAttempts() {
        if( !$this->metadata ) {
            return false;
        }

        $metadata = is_string($this->metadata) ? json_decode($this->metadata, true) : $this->metadata;

        return isset($metadata['send_attempt']['attempts']) && $metadata['send_attempt']['attempts'] >= self::MAX_SEND_ATTEMPTS;
    }

    public function isBlockedDueToMaxSendAttempts() {
        if( !$this->metadata ) {
            return false;
        }

        $metadata = is_string($this->metadata) ? json_decode($this->metadata, true) : $this->metadata;

        return isset($metadata['send_attempt']['status']) && $metadata['send_attempt']['status'] == 'blocked';
    }

    public function recentlyFailedAttemptForInsufficientCredits() {
        if( !$this->metadata ) {
            return false;
        }

        $metadata = is_string($this->metadata) ? json_decode($this->metadata, true) : $this->metadata;

        if( !isset($metadata['send_attempt']) ) {
            return false;
        }

        $attempt = $metadata['send_attempt'];

        return $attempt['status'] == 'failed' 
            && str_contains($attempt['reason'], self::INSUFFICIENT_CREDITS_FAILURE_REASON) 
            && isset($attempt['attempted_at']) 
            && now()->diffInMinutes( Carbon::parse($attempt['attempted_at']) ) < (60 * self::RESCHEDULE_HOURS_ON_FAILURE); // 24 hours
     }

     /**
     * Format user activities description for Sms Broadcast
     * @override
     */
    public function getActivitylogOptions(): LogOptions
    {
        $message = substr($this->message, 0, 50);
        $for = "";
        $for_name = "";

        if ($this->module_sms_broadcast_list_id){
            $for = "broadcast list";
            $for_name = $this->smsBroadcastList->name;
        } else if( $this->organisation_member_category_id ) {
            $for = "organisation category";
            $for_name = $this->organisationMemberCategory->name;
        } else {
            $for = "all members";
            $for_name = "All Members";
        }

        return LogOptions::defaults()
            ->logAll()
            ->useLogName("sms")
            ->setDescriptionForEvent(function (string $eventName) use ($message, $for, $for_name) {
                if ($eventName == 'created') {
                    return __("Scheduled sms broadcast to \":for_name\". Message: \":message ...\"", [
                        "for" => $for,
                        'for_name' => $for_name,
                        'message' => $message
                    ]);
                }

                if ($eventName == 'updated') {
                    return __("Updated scheduled sms broadcast to \":for_name\". Message: \":message ...\"", [
                        "for" => $for,
                        'for_name' => $for_name,
                        'message' => $message
                    ]);
                }

                if ($eventName == 'deleted') {
                    return __("Deleted scheduled sms broadcast to \":for_name\". Message: \":message ...\"", [
                        "for" => $for,
                        'for_name' => $for_name,
                        'message' => $message
                    ]);
                }
            });
    }
}
