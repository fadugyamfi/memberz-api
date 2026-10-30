<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrganisationMemberRequest;
use App\Models\Member;
use App\Models\Organisation;
use App\Models\OrganisationMember;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LaravelApiBase\Http\Controllers\ApiController;
use LaravelApiBase\Http\Controllers\ApiControllerBehavior;

/**
 * @group Organisation Members
 */
class OrganisationMemberController extends Controller
{

    use ApiControllerBehavior {
        store as apiStore;
        update as apiUpdate;
    }

    public function __construct(OrganisationMember $organisationMember)
    {
        $this->setApiModel($organisationMember);
        $this->setApiResource(\App\Http\Resources\OrganisationMemberResource::class);
    }

    public function store(OrganisationMemberRequest $request)
    {
        if( !$request->input('member_id') ) {
            $member = Member::firstOrCreate([
                'first_name' => $request->input('first_name'),
                'last_name' => $request->input('last_name'),
                'mobile_number' => phone($request->input('mobile_number'), 'GH')->formatE164(),
                'gender' => $request->input('gender')
            ], [
                'dob' => $request->input('dob'),
                'address' => $request->input('address'),
                'source_organisation_id' => $request->input('organisation_id'),
                'email' => $request->input('email'),
                'occupation' => $request->input('occupation'),
                'profession' => $request->input('profession'),
                'marital_status' => $request->input('marital_status'),
                'educational_bg' => $request->input('educational_bg'),
                'place_of_birth' => $request->input('place_of_birth'),
                'business_name' => $request->input('business_name')
            ]);

            $request->merge([
                'member_id' => $member->id
            ]);
        }

        $membership = $this->Model->store($request);

        if ($request->has('tags')) {
            $membership->syncTagsWithType($this->normalizeTagsInput($request->input('tags', [])), $request->input('tag_type', 'membership'));
        }

        return new $this->Resource($membership);
    }

    public function update(OrganisationMemberRequest $request, $id)
    {
        $membership = $this->Model->modify($request, $id);

        if ($request->has('tags')) {
            $membership->syncTagsWithType($this->normalizeTagsInput($request->input('tags', [])), $request->input('tag_type', 'membership'));
            $membership = $membership->fresh();
        }

        return new $this->Resource($membership);
    }

    protected function normalizeTagsInput(array $tags): array
    {
        return collect($tags)->map(function ($tag) {
            if (is_numeric($tag)) {
                return Tag::query()->find((int) $tag);
            }

            return $tag;
        })->filter()->values()->all();
    }

    /**
     * Delete Membership
     */
    public function destroy($id)
    {
        $model = $this->Model::find($id);

        if ($model) {
            $model->active = 0;
            $model->approved = 0;
            $model->save();

            return response()->json(['data' => $model]);
        }

        return response()->json(['error' => 'Could not find member record to delete'], 404);
    }

    /**
     * Delete Membership
     */
    public function destroyMembership($slug, $id)
    {
        return $this->destroy($id);
    }

    // public function showByUuid(Request $request, $uuid) {
    //     $membership = OrganisationMember::where('uuid', $uuid)->first();
    // }

    /**
     * Basic Statistics
     *
     * Returns a basic set of statistics about memberships
     */
    public function statistics()
    {

        $data = $this->Model::join(
            'organisation_member_categories',
            'organisation_member_categories.id', '=',
            'organisation_members.organisation_member_category_id'
        )
        ->select(
            DB::raw('organisation_member_categories.name as category_name'),
            DB::raw('count(organisation_members.id) as total'),
            DB::raw('sum(case when organisation_members.approved = 1 then 1 else 0 end) as approved'),
            DB::raw('sum(case when organisation_members.approved = 0 then 1 else 0 end) as unapproved'),
            DB::raw('sum(case when organisation_members.active = 1 then 1 else 0 end) as active_accounts'),
            DB::raw('sum(case when organisation_members.active = 0 then 1 else 0 end) as inactive_accounts')
        )
        ->groupBy('category_name')
        // ->where('organisation_members.organisation_id', $organisation_id)
        ->get();

        return response()->json(['data' => $data]);
    }

    /**
     * Unapproved Registrations
     *
     * Returns a list of unapproved registrations
     */
    public function unapproved(Request $request)
    {
        $limit = $request->limit ?? 15;
        $registration_form_id = $request->input('registration_form_id');

        $members = OrganisationMember::unapproved()->registeredWith($registration_form_id)
            ->with(['member', 'organisationMemberCategory', 'organisationRegistrationForm'])
            ->orderBy('created', 'desc')
            ->paginate($limit);

        return $this->Resource::collection($members);
    }

    /**
     * Registration Form Registrants
     *
     * @group Membership Registration
     */
    public function registrant($org_slug, $membership_id, Request $request) {
        return $this->show($request, $membership_id);
    }
}
