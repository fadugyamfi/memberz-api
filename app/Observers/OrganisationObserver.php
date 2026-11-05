<?php

namespace App\Observers;

use App\Models\ContributionReceiptSetting;
use App\Models\Currency;
use App\Models\Organisation;
use App\Models\OrganisationAccount;
use App\Models\OrganisationMember;
use App\Models\OrganisationMemberCategory;
use App\Models\OrganisationPaymentPlatform;
use App\Models\SubscriptionType;
use App\Services\SubscriptionManagementService;
use Illuminate\Support\Facades\Auth;
use NunoMazer\Samehouse\Facades\Landlord;
use Ramsey\Uuid\Uuid;
use Spatie\SlackAlerts\Facades\SlackAlert;

class OrganisationObserver
{

    /**
     * Handle the organisation "created" event.
     *
     * @param  \App\Models\Organisation  $organisation
     * @return void
     */
    public function creating(Organisation $organisation)
    {
        $organisation->generateSlug();
        $organisation->uuid = Uuid::uuid4();
        $organisation->active = 1;

        if( !$organisation->member_account_id && Auth::check() ) {
            $organisation->member_account_id = Auth::id();
        }

        if( $organisation->country_id ) {
            $organisation->currency_id = Currency::where('country_id', $organisation->country_id)->first()->id;
        }
    }

    /**
     * Handle the organisation "created" event.
     *
     * @param  \App\Models\Organisation  $organisation
     * @return void
     */
    public function created(Organisation $organisation)
    {
        Landlord::addTenant($organisation);
        Landlord::applyTenantScopesToDeferredModels();

        $subscriptionTypeId = \intval(request('subscription_type_id'));
        $subscriptionLength = \intval(request('subscription_length'));

        if( !$subscriptionTypeId ) {
            $subscriptionTypeId = SubscriptionType::freePlan()->first()->id;
            $subscriptionLength = 12;
        }

        $subscriptionManagementService = new SubscriptionManagementService();
        $subscriptionManagementService->createNewSubscription($organisation, $subscriptionTypeId, $subscriptionLength);

        $account = OrganisationAccount::createDefaultAccount($organisation);
        $account->sendAccountCreatedNotification();

        $category = OrganisationMemberCategory::createDefault($organisation);
        OrganisationMember::createDefaultMember($organisation, $category, $account);

        // do finance module setup
        ContributionReceiptSetting::setup($organisation);
        OrganisationPaymentPlatform::createSystemGeneratedCashPaymentPlatform($organisation);

        SlackAlert::message("New Organisation Created: {$organisation->name} (ID: {$organisation->id})");
    }
}
