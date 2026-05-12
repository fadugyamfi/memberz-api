<?php

namespace App\Observers;

use App\Models\Organisation;
use App\Models\OrganisationBranch;
use App\Models\OrganisationBranchContact;
use Illuminate\Support\Facades\Log;

class OrganisationBranchObserver
{
    
    /**
     * Handle the OrganisationBranch "created" event.
     */
    public function creating(OrganisationBranch $organisationBranch): void
    {
        Log::info("[OrganisationBranchObserver] creating: " . json_encode($organisationBranch));

        if( $organisationBranch->primary_member_id == null ) {
            $branchOrganisation = Organisation::find($organisationBranch->branch_organisation_id);
            $organisationBranch->primary_member_id = $branchOrganisation?->creator?->member_id;
        }
    }

    /**
     * Handle the OrganisationBranch "created" event.
     */
    public function created(OrganisationBranch $organisationBranch): void
    {
        $request = request();

        // handle contacts if provided
        if ($request->has('contacts')) {

            foreach ($request->contacts as $contact) {
                $contactData = [
                    'organisation_branch_id' => $organisationBranch->id,
                    'member_id' => $contact['member_id'] ?? null,
                    'name' => $contact['name'],
                    'phone' => $contact['phone'] ?? null,
                    'email' => $contact['email'] ?? null,
                    'role' => $contact['role'] ?? null,
                    'is_primary' => $contact['is_primary'] ?? false,
                ];
                OrganisationBranchContact::create($contactData);
            }
        }

    }

    /**
     * Handle the OrganisationBranch "updated" event.
     */
    public function updated(OrganisationBranch $organisationBranch): void
    {
        Log::info("[OrganisationBranchObserver] updated: " . json_encode(request()->all())); 
        $tags = request()->input('tags');

        if( $tags && is_array($tags) ) {
            $organisationBranch->syncTags($tags);
        }
    }

    /**
     * Handle the OrganisationBranch "deleted" event.
     */
    public function deleted(OrganisationBranch $organisationBranch): void
    {
        // delete associated contacts
        OrganisationBranchContact::where('organisation_branch_id', $organisationBranch->id)->delete();
    }

    /**
     * Handle the OrganisationBranch "restored" event.
     */
    public function restored(OrganisationBranch $organisationBranch): void
    {
        // restore associated contacts
        OrganisationBranchContact::where('organisation_branch_id', $organisationBranch->id)->restore();
    }

    /**
     * Handle the OrganisationBranch "force deleted" event.
     */
    public function forceDeleted(OrganisationBranch $organisationBranch): void
    {
        // force delete associated contacts
        OrganisationBranchContact::where('organisation_branch_id', $organisationBranch->id)->forceDelete();
    }
}
