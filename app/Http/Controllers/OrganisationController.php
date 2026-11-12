<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrganisationCreationRequest;
use App\Http\Requests\OrganisationRequest;
use App\Http\Resources\OrganisationResource;
use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationAccount;
use App\Models\OrganisationMember;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use LaravelApiBase\Http\Controllers\ApiControllerBehavior;

/**
 * @group Organisations
 */
class OrganisationController extends Controller
{
    use ApiControllerBehavior {
        store as apiStore;
        update as apiUpdate;
        destroy as apiDestroy;
    }

    public function __construct(Organisation $organisation)
    {
        $this->setApiModel($organisation);
        $this->setApiFormRequest(OrganisationRequest::class);
        $this->setApiResource(OrganisationResource::class);
    }

    /**
     * Create Organisation
     */
    public function store(OrganisationCreationRequest $request) {
        return $this->apiStore($request);
    }

    /**
     * Update Organisation
     */
    public function update(OrganisationRequest $request, int $id)
    {
        $this->authorizeOrgAdmin($id);

        return $this->apiUpdate($request, $id);
    }

    /**
     * Delete Organisation
     */
    public function destroy($id)
    {
        $this->authorizeOrgAdmin((int) $id);

        return $this->apiDestroy($id);
    }

    /**
     * 403 unless the caller created the organisation or holds an active admin_access role in it.
     * Queries bypass tenant scoping: the X-Tenant-Id header must not decide who may edit which org.
     */
    private function authorizeOrgAdmin(int $organisationId): void
    {
        $userId = Auth::id();
        $owner = Organisation::withoutGlobalScopes()->where('id', $organisationId)->where('member_account_id', $userId)->exists();

        $admin = $owner || OrganisationAccount::withoutGlobalScopes()
            ->where('organisation_id', $organisationId)
            ->where('member_account_id', $userId)
            ->where('active', 1)->where('deleted', 0)
            ->whereHas('organisationRole', fn ($q) => $q->where('admin_access', 1))
            ->exists();

        abort_unless($admin, 403);
    }

    /**
     * Get Organisation By Slug
     *
     * @group Membership Registration
     */
    public function getBySlug(string $slug) {
        $organisation = Organisation::where('slug', $slug)->first();

        if( !$organisation ) {
            return response()->json(['message' => 'Organisation not found'], 404);
        }

        return new OrganisationResource($organisation);
    }

    /**
     * Get Organisation Slugs
     */
    public function slugs() {
        $slugs = Organisation::where('active', 1)->select('slug')->get()->pluck('slug');

        return response()->json(['data' => $slugs]);
    }

    /**
     * Get Recommended Organisations
     *
     * Returns a short list of organisations that one can join. Current criteria is to
     * return the 10 most recently updated organisations with more than 25 members
     */
    public function recommended() {
        $threshold = now()->subDays(365)->format('Y-m-d');

        // First query: Get organisation IDs that meet the criteria
        $organisationIdsQuery = Organisation::query()
            ->join('organisation_members', 'organisation_members.organisation_id', '=', 'organisations.id')
            ->select(
                'organisations.id',
                DB::raw('count(organisation_members.id) as membership_count'),
                DB::raw('max(organisation_members.modified) as recent_membership')
            )
            ->when(Auth::check(), function($query) {
                /** @var MemberAccount $user */
                $user = Auth::user();
                $userOrganisationIds = $user->memberships()->get()->pluck('organisation_id');
                $query->whereNotIn('organisation_members.organisation_id', $userOrganisationIds);
            })
            ->groupBy('organisations.id')
            ->having('membership_count', '>', 5)
            // ->havingRaw(DB::raw("DATE(recent_membership) > '{$threshold}'"))
            ->orderByDesc('recent_membership')
            ->limit(10);

        $organisationIds = $organisationIdsQuery->pluck('organisations.id');

        // Second query: Fetch full organisation data for the selected IDs
        $organisations = Organisation::query()
            ->whereIn('id', $organisationIds)
            ->with(['organisationType'])
            ->get();

        return response()->json($organisations);
    }

    /**
     * Get Organisations For Auto Complete List
     *
     * Returns a short list of organisations that one can join. Current criteria is to
     * return the 10 most recently updated organisations with more than 25 members
     */
    public function list(Request $request) {

        $limit = $request->input('limit') ?? 30;
        $term = $request->input('term');

        $organisations = Organisation::query()
            ->with([
                'organisationType', 
                'memberAccount.member:id,first_name,last_name,mobile_number,email,dob'
            ])
            ->select('id', 'name', 'phone', 'email', 'member_account_id', 'logo', 'uuid', 'organisation_type_id')
            ->where('name', 'LIKE', "%{$term}%")
            ->active()
            ->where('trashed', 0)
            ->limit($limit)
            ->orderBy('name')
            ->get()
            ->map(function(Organisation $organisation) {
                return [
                    'id' => $organisation->id,
                    'name' => $organisation->name,
                    'phone' => $organisation->phone,
                    'email' => $organisation->email,
                    'member_account' => $organisation->memberAccount,
                    'logo' => $organisation->logo,
                    'uuid' => $organisation->uuid,
                    'organisation_type' => $organisation->organisationType,
                    'membership' => OrganisationMember::where('organisation_id', $organisation->id)
                        ->where('member_id', $organisation->memberAccount?->member_id)
                        ->with(['member:id,first_name,last_name,mobile_number,email,dob'])
                        ->first(),
                    'membership_count' => $organisation->organisationMembers()->count(),
                ];
            });

        return response()->json(['data' => $organisations]);
    }
}
