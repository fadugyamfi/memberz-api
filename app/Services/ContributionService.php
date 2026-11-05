<?php 

namespace App\Services;

use App\Models\Contribution;
use App\Models\ContributionReceipt;
use App\Models\ContributionSummary;
use App\Models\ContributionType;
use App\Models\Currency;
use App\Models\Expenditure\Expense;
use App\Models\SmsAccountMessage;
use Illuminate\Support\Facades\Log;

class ContributionService
{
    /**
     * Get Available Years
     */
    public function getAvailableContributionYears(){
        return collect(SmsAccountMessage::withoutGlobalScopes()->latestYears()->get()->pluck('year'))
            ->merge( Contribution::getLatestYears()->get()->pluck('year') )
            ->merge( Expense::query()->selectRaw('DISTINCT YEAR(transaction_dt) as year')->pluck('year') )
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    public function getContributionYearsForMember(mixed $organisationMemberId){
        if( !$organisationMemberId ) {
            return $this->getAvailableContributionYears();
        }

        return (Contribution::getLatestYears()->where('organisation_member_id', $organisationMemberId)->pluck('year'))
            ->unique()
            ->values()
            ->all();
    }

    public function getContributionTypesForMember(mixed $organisationMemberId) {
        if( !$organisationMemberId ) {
            return ContributionType::all(['id', 'name']);
        }   

        $contributionTypeIds = Contribution::where('organisation_member_id', $organisationMemberId)
            ->pluck('module_contribution_type_id')
            ->unique();

        return ContributionType::whereIn('id', $contributionTypeIds)->select(['id', 'name'])->get();
    }

    public function getContributionCurrenciesForMember(mixed $organisationMemberId) {
        if( !$organisationMemberId ) {
            return Currency::all(['id', 'currency_code']);
        }   

        $currencyIds = Contribution::where('organisation_member_id', $organisationMemberId)
            ->pluck('currency_id')
            ->unique();

        return Currency::whereIn('id', $currencyIds)->select(['id', 'currency_code'])->get();
    }

    public function rebuildContributionSummaries() {
        ContributionSummary::truncate();

        /**
         * Pulling all contributions will results in too much memory usage, 
         * so we will pull contributions by receipt date and update/create summary 
         * record for each receipt date. Also, we will pull at most 1 contribution record with receipt 
         * for each receipt date to get the contribution type and currency for the summary record.
         */
        $receiptDates = ContributionReceipt::selectRaw('DISTINCT DATE(receipt_dt) as receipt_dt')->pluck('receipt_dt');

        foreach ($receiptDates as $receipt_dt) {
            try {
                $contribution = Contribution::with('contributionReceipt')
                ->whereHas('contributionReceipt', function($query) use ($receipt_dt) {
                    $query->whereDate('receipt_dt', $receipt_dt);
                })->first();
    
                if ($contribution) {
                    $this->generateContributionSummary($contribution);
                }
            } catch (\Exception $e) {
                // Log the error and continue with the next receipt date
                Log::error('Failed to generate contribution summary for receipt date: ' . $receipt_dt . '. Error: ' . $e->getMessage());
            }
        }

        return true;
    }
        
    /**
     * Generate or update contribution summary record for the contribution receipt date. 
     * This method should be called when creating, updating or deleting a contribution 
     * record to keep the summary record up to date.
     * 
     * @param Contribution $contribution The contribution record that is being created, updated or deleted
     * @return ContributionSummary The generated or updated contribution summary record
     * @throws \Exception If the receipt date is not found for the contribution record
     */
    public function generateContributionSummary(Contribution $contribution): ContributionSummary {
        $contribution->load('contributionReceipt');

        $receipt_dt = $contribution->contributionReceipt?->receipt_dt;

        if( !$receipt_dt ) {
            throw new \Exception('Receipt date not found for contribution ID: ' . $contribution->id);
        }

        $existingSummaryRecord = ContributionSummary::getExistingSummaryRecord($receipt_dt, $contribution)->first();
        $sumAmount = Contribution::getSummaryData($receipt_dt, $contribution)->sum('amount');

        if ($existingSummaryRecord) {
            $existingSummaryRecord->amount = $sumAmount;
            $existingSummaryRecord->save();
        } else {
            $existingSummaryRecord = (new ContributionSummary())->createSummary($receipt_dt, $sumAmount, $contribution);
        }

        return $existingSummaryRecord;
    }
}