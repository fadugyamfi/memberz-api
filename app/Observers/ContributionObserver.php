<?php

namespace App\Observers;

use App\Jobs\SendSMSReceipt;
use App\Models\ContributionReceipt;
use App\Models\Contribution;
use App\Models\ContributionReceiptSetting;
use App\Models\ContributionSummary;
use App\Services\ContributionService;
use Exception;
use Illuminate\Support\Facades\Auth;

class ContributionObserver
{

    public function __construct(
        public ContributionService $contributionService
    ) {
        
    }

    /**
     * Handle the member contributions "creating" event.
     *
     * @param  \App\Models\Contribution  $contribution
     * @return void
     */
    public function creating(Contribution $contribution) {
        if( $contribution->module_contribution_receipt_id ) {
            return;
        }

        $receipt = $this->createReceipt($contribution);

        $contribution->module_contribution_receipt_id = $receipt->id;
    }

    /**
     * Handle the member contributions "created" event.
     *
     * @param  \App\Models\Contribution  $contribution
     * @return void
     */
    public function created(Contribution $contribution) {
        if( !$contribution->shouldSendSmsNotification ) {
            $contribution->shouldSendSmsNotification = $this->shouldSendSmsNotification();
        } 

        $this->contributionService->generateContributionSummary($contribution);

        // attempt sending an sms notification. Will cancel out if conditions are not met
        if( $contribution->shouldSendSmsNotification && $contribution->isMemberSpecific() ) {
            SendSMSReceipt::dispatchSync($contribution, Auth::user());
        }
    }

    public function updated(Contribution $contribution) {
        $contribution->contributionReceipt->fill([
            'receipt_dt' => request()->receipt_dt,
            'receipt_no' => request()->receipt_no
        ]);
        $contribution->contributionReceipt->save();

        $this->contributionService->generateContributionSummary($contribution);
    }

    public function deleted(Contribution $contribution) {
        $this->contributionService->generateContributionSummary($contribution);
    }

    private function createReceipt(Contribution $contribution){
        $receiptSettings = ContributionReceiptSetting::first();
        $receipt_no = $receiptSettings->receipt_mode == 'auto' ? $receiptSettings->nextReceiptNo() : request()->receipt_no;
        $receipt_dt = request()->receipt_dt ?? date('Y-m-d');
        $adminAccount = Auth::user()?->tenantAccount;

        $receipt = ContributionReceipt::firstOrCreate([
            'receipt_no' => $receipt_no,
            'receipt_dt' => $receipt_dt,
            'organisation_id' => $contribution->organisation_id,
        ],[
            'organisation_account_id' => $adminAccount?->id,
            'active' => true
        ]);

        if( !$receipt ) {
            throw new Exception('Receipt generation failure');
        }

        if( $receipt->wasRecentlyCreated && $receiptSettings->receipt_mode == 'auto') {
            $receiptSettings->incrementCounter();
        }

        return $receipt;
    }

    private function shouldSendSmsNotification() {
        $sendSmsNotification = request()->input('send_sms');

        return $sendSmsNotification == true;
    }

    
}
