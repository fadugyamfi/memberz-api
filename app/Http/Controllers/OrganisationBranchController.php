<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrganisationBranchRequest;
use App\Http\Resources\OrganisationBranchResource;
use App\Models\OrganisationBranch;
use App\Models\OrganisationBranchContact;
use LaravelApiBase\Http\Controllers\ApiController;
use LaravelApiBase\Http\Controllers\ApiControllerBehavior;

/**
 * @group Organisation Branches
 */
class OrganisationBranchController extends Controller
{

    use ApiControllerBehavior {
        store as apiStore;
        update as apiUpdate;
    }

    public function __construct(OrganisationBranch $organisationBranch) {
        $this->setApiModel($organisationBranch);
        $this->setApiResource(OrganisationBranchResource::class);
    }

    /**
     * Create Branch
     */
    public function store(OrganisationBranchRequest $request)
    {
        return $this->apiStore($request);
    }

    /**
     * Update Branch
     */
    public function update(OrganisationBranchRequest $request, $id)
    {
        $response = $this->apiUpdate($request, $id);


        // Handling the contact data update here instead of the observer because 
        // the branch data may not actually be changed but the contacts may be updated, 
        // and we want to ensure that the contact updates are processed regardless of 
        // whether other branch data is changed or not.
        $contacts = $request->input('contacts');
        
        // handle contacts if provided
        if ($contacts && is_array($contacts)) {
            // delete existing contacts for the branch
            // OrganisationBranchContact::where('organisation_branch_id', $id)->forceDelete();

            // create new contacts
            foreach ($contacts as $contact) {
                $contactData = [
                    'id' => $contact['id'] ?? null,
                    'organisation_branch_id' => $id,
                    'member_id' => $contact['member_id'] ?? null,
                    'name' => $contact['name'],
                    'phone' => $contact['phone'] ?? null,
                    'email' => $contact['email'] ?? null,
                    'role' => $contact['role'] ?? null,
                    'is_primary' => $contact['is_primary'] ?? false,
                ];

                // update existing contact
                if( $contactData['id'] ) {
                    OrganisationBranchContact::where('id', $contactData['id'])->update($contactData);
                }     
                // create new contact
                else {
                    OrganisationBranchContact::create($contactData);
                }
            }
        }

        
        return $response;
    }
}
