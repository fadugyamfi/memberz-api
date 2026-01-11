<?php 

namespace App\Services;

use App\Models\Contribution;
use App\Models\ContributionType;
use App\Models\Currency;
use App\Models\SmsAccountMessage;

class ContributionService
{
    /**
     * Get Available Years
     */
    public function getAvailableContributionYears(){
        return collect(SmsAccountMessage::withoutGlobalScopes()->latestYears()->get()->pluck('year'))
            ->merge( Contribution::getLatestYears()->get()->pluck('year') )
            ->unique()
            ->values()
            ->all();
    }

    public function getContributionYearsForMember($organisationMemberId){
        if( !$organisationMemberId ) {
            return $this->getAvailableContributionYears();
        }

        return (Contribution::getLatestYears()->where('organisation_member_id', $organisationMemberId)->pluck('year'))
            ->unique()
            ->values()
            ->all();
    }

    public function getContributionTypesForMember($organisationMemberId) {
        if( !$organisationMemberId ) {
            return ContributionType::all(['id', 'name']);
        }   

        $contributionTypeIds = Contribution::where('organisation_member_id', $organisationMemberId)
            ->pluck('module_contribution_type_id')
            ->unique();

        return ContributionType::whereIn('id', $contributionTypeIds)->select(['id', 'name'])->get();
    }

    public function getContributionCurrenciesForMember($organisationMemberId) {
        if( !$organisationMemberId ) {
            return Currency::all(['id', 'currency_code']);
        }   

        $currencyIds = Contribution::where('organisation_member_id', $organisationMemberId)
            ->pluck('currency_id')
            ->unique();

        return Currency::whereIn('id', $currencyIds)->select(['id', 'currency_code'])->get();
    }
}