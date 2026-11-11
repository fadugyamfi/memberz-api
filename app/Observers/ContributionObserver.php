<?php

namespace App\Observers;

use App\Jobs\SendSMSReceipt;
use App\Models\ContributionReceipt;
use App\Models\Contribution;
use App\Models\ContributionReceiptSetting;
use App\Models\ContributionSummary;
use App\Services\ContributionService;
use Carbon\Carbon;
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
        $receipt = $contribution->contributionReceipt;

        if (! $receipt) {
            return; // receipt missing or soft-deleted: nothing to date the summary by
        }

        $oldDt = Carbon::parse($receipt->receipt_dt)->toDateString();

        // Every (type, currency) on this receipt is affected if the receipt date moves, and this
        // contribution may have changed type/currency, so include its original values too.
        $combos = Contribution::where('module_contribution_receipt_id', $receipt->id)
            ->get(['module_contribution_type_id', 'currency_id'])
            ->map(fn ($c) => [$c->module_contribution_type_id, $c->currency_id])
            ->push([$contribution->getOriginal('module_contribution_type_id'), $contribution->getOriginal('currency_id')])
            ->unique(fn ($c) => implode('-', $c));

        // Only overwrite what the request actually sent; a partial update must not null the receipt.
        $receipt->fill(array_filter(request()->only(['receipt_dt', 'receipt_no']), fn ($v) => $v !== null));
        $receipt->save();

        $dates = collect([$oldDt, $receipt->receipt_dt])
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique();

        // Refresh old and new keys so the previous row doesn't keep the amount (double count).
        foreach ($combos as [$typeId, $currencyId]) {
            foreach ($dates as $dt) {
                $this->contributionService->refreshSummary($contribution->organisation_id, $typeId, $currencyId, $dt);
            }
        }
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
