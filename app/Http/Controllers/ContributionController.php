<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContributionBatchRequest;
use App\Http\Requests\ContributionRequest;
use App\Jobs\SendSMSReceipt;
use App\Http\Resources\ContributionResource;
use App\Models\Contribution;
use App\Models\ContributionType;
use App\Models\Currency;
use App\Models\SmsAccountMessage;
use App\Services\ContributionService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
     * Create Contributions Under One Receipt
     *
     * Records several contributions against a single receipt in one transaction. If any line
     * fails, nothing is saved and the receipt counter does not advance.
     *
     * @apiResource App\Http\Resources\ContributionResource
     * @apiResourceModel App\Models\Contribution
     */
    public function batch(ContributionBatchRequest $request)
    {
        $data = $request->validated();
        $sendSms = (bool) $data['send_sms'];

        $contributions = DB::transaction(function () use ($data, $sendSms) {
            $receipt = $this->contributionService->resolveReceipt(
                $data['organisation_id'],
                $data['receipt_no'] ?? null,
                $data['receipt_dt'],
                $data['counted_by'] ?? null
            );

            return collect($data['contributions'])->map(function ($line) use ($data, $receipt) {
                $contribution = new Contribution(array_merge($line, [
                    'organisation_id' => $data['organisation_id'],
                    'module_contribution_receipt_id' => $receipt->id,
                ]));
                // Send SMS only once the whole batch has been committed
                $contribution->deferSmsNotification = true;
                $contribution->save();

                return $contribution;
            });
        });

        if( $sendSms ) {
            // The batch is already committed; an SMS failure must not make the client retry and duplicate it.
            $contributions->filter->isMemberSpecific()->each(function ($contribution) {
                try {
                    SendSMSReceipt::dispatchSync($contribution, Auth::user());
                } catch (\Throwable $e) {
                    Log::error("SMS receipt failed for contribution {$contribution->id}: {$e->getMessage()}");
                }
            });
        }

        return ContributionResource::collection($contributions)->response()->setStatusCode(201);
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
