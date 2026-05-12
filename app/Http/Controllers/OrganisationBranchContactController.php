<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrganisationBranchRequest;
use App\Models\OrganisationBranchContact;
use LaravelApiBase\Http\Controllers\ApiController;
use LaravelApiBase\Http\Controllers\ApiControllerBehavior;

/**
 * @group Organisation Branch Contacts
 */
class OrganisationBranchContactController extends Controller
{

    use ApiControllerBehavior {
        store as apiStore;
        update as apiUpdate;
    }

    public function __construct(OrganisationBranchContact $organisationBranchContact) {
        $this->setApiModel($organisationBranchContact);
        // $this->setApiResource(OrganisationBranchContactResource::class);
    }

    /**
     * Create Branch Contact
     */
    public function store(OrganisationBranchRequest $request)
    {
        return $this->apiStore($request);
    }

    /**
     * Update Branch Contact
     */
    public function update(OrganisationBranchRequest $request, $id)
    {
        return $this->apiUpdate($request, $id);
    }
}
