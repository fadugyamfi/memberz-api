<?php

namespace App\Observers;

use App\Models\Member;
use App\Models\Organisation;
use App\Models\OrganisationBranch;
use App\Models\OrganisationBranchContact;
use App\Models\OrganisationMember;
use Illuminate\Support\Facades\Log;
use Ramsey\Uuid\Uuid;

class OrganisationBranchObserver
{

    /**
     * Handle the OrganisationBranch "created" event.
     */
    public function creating(OrganisationBranch $organisationBranch): void
    {
        Log::info("[OrganisationBranchObserver] creating: " . json_encode($organisationBranch));

        if ($organisationBranch->branch_organisation_id == null) {
            $branchOrganisation = $this->createBranchOrganisation($organisationBranch);

            $organisationBranch->branch_organisation_id = $branchOrganisation->id;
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

        if ($tags && is_array($tags)) {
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

    private function createBranchOrganisation(OrganisationBranch $organisationBranch)
    {
        // get the list of contacts from the request
        $contacts = request()->input('contacts', []);

        // get the primary contact and determine if a Member record exists for that contact by email or phone
        $primaryContact = null;
        $memberProfile = null;
        foreach ($contacts as $contact) {
            if (isset($contact['is_primary']) && $contact['is_primary']) {
                $primaryContact = $contact;
                $memberProfile = Member::where('email', $contact['email'])
                    ->orWhere('mobile_number', $contact['phone'])
                    ->first();
                break;
            }
        }

        // if a primary contact profile does not exist, we can create a new member record for the primary contact and set that as the primary_member_id for the branch
        if (!$memberProfile && $primaryContact) {
            $nameParts = explode(' ', $primaryContact['name'], 2);
            $memberProfile = Member::create([
                'first_name' => $nameParts[0] ?? 'Primary',
                'last_name' => $nameParts[1] ?? 'Contact',
                'email' => $primaryContact['email'] ?? null,
                'mobile_number' => $primaryContact['phone'] ?? null,
            ]);
        }
        

        $organisation = $organisationBranch->organisation;

        // create a new organisation for the branch
        $branchOrganisation = Organisation::createQuietly([
            'name' => $organisationBranch->name ?? 'Branch Organisation',
            'address' => $organisationBranch->location ?? null,
            'organisation_type_id' => $organisation->organisation_type_id,
            'member_account_id' => null,
            'phone' => $memberProfile?->mobile_number ?? null,
            'email' => $memberProfile?->email ?? null,
        ]);

        $branchOrganisation->generateSlug();
        $branchOrganisation->uuid = Uuid::uuid4();
        $branchOrganisation->active = 1;
        $branchOrganisation->saveQuietly();

        // associate the member profile with the branch organisation if it exists
        if ($memberProfile) {
            OrganisationMember::create([
                'organisation_id' => $branchOrganisation->id,
                'member_id' => $memberProfile->id,
                'approved' => true,
                'active' => true,
            ]);
        }

        return $branchOrganisation;
    }
}
