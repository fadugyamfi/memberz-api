<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContributionRequest;
use App\Http\Resources\ContributionResource;
use App\Models\Contribution;
use App\Models\ContributionType;
use App\Models\Currency;
use App\Models\SmsAccountMessage;
use App\Services\ContributionService;
use Illuminate\Http\Request;
use LaravelApiBase\Http\Controllers\ApiControllerBehavior;

/**
 * @group Contributions
 */
class ContributionController extends Controller
{
    use ApiControllerBehavior {
        store as apiStore;
        update as apiUpdate;
    }

    private ContributionService $contributionService;

    public function __construct(Contribution $contribution) {
        $this->setApiModel($contribution);
        $this->setApiResource(ContributionResource::class);

        $this->contributionService = app()->make('App\Services\ContributionService');
    }

    public function index(Request $request)
    {
        $dataModel = (new Contribution())->getAll($request);
        
        $resource = ContributionResource::collection($dataModel);

        $organisationMemberId = $request->get('organisation_member_id');

        if( $organisationMemberId ) {
            $resource->additional([
                'filterOptions' => [
                    'available_years' => $this->contributionService->getContributionYearsForMember($organisationMemberId),
                    'payment_types' => $this->contributionService->getContributionTypesForMember($organisationMemberId),
                    'currencies' => $this->contributionService->getContributionCurrenciesForMember($organisationMemberId),
                ]
            ]);
        }

        return $resource;
    }

    /**
     * Create Contribution
     *
     * @apiResourceModel App\Models\Contribution
     * @apiResource App\Http\Resources\ContributionResource
     */
    public function store(ContributionRequest $request)
    {
        return $this->apiStore($request);
    }

    /**
     * Update Contribution
     *
     * @apiResourceModel App\Models\Contribution
     * @apiResource App\Http\Resources\ContributionResource
     */
    public function update(ContributionRequest $request, $id)
    {
        return $this->apiUpdate($request, $id);
    }

    /**
     * Get Available Years
     */
    public function getAvailableContributionYears(){
        return $this->contributionService->getAvailableContributionYears();
    }
}
