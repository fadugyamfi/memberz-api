<?php

namespace App\Http\Controllers\Admin;

use App\Models\Organisation;
use App\Models\OrganisationInvoice;
use App\Models\SubscriptionType;
use App\Models\TransactionType;
use App\Services\SubscriptionManagementService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class OrganisationController extends AdminController
{
    /** Plans may be inactive/legacy, and SubscriptionType hides those by default, so drop its scopes. */
    private function with(): array
    {
        return [
            'activeSubscription.subscriptionType' => fn ($q) => $q->withoutGlobalScopes(),
            'smsAccount', 'creator.member', 'organisationType',
        ];
    }

    /** The global notTrashed scope also hides inactive orgs, so drop it and filter trashed explicitly. */
    private function query()
    {
        return Organisation::withoutGlobalScopes()->where('trashed', 0);
    }

    public function index(Request $request)
    {
        $q = $this->query()
            ->with($this->with())
            ->withCount(['organisationAccounts', 'organisationMembers'])
            ->orderByDesc('organisation_members_count');

        if ($term = $request->input('term')) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('slug', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));
        }

        foreach (['active', 'verified'] as $flag) {
            if ($request->filled($flag)) {
                $q->where($flag, (int) $request->input($flag));
            }
        }
        
        if ($typeId = $request->input('subscription_type_id')) {
            $q->whereHas('activeSubscription', fn ($s) => $s->where('subscription_type_id', $typeId));
        }

        return $this->paged($request, $q);
    }

    public function show(int $id)
    {
        $org = $this->query()->with($this->with())->findOrFail($id);
        $org->load([
            'organisationAccounts.memberAccount.member',
            'organisationAccounts.organisationRole',
            'activeSubscription.organisationInvoice',
            'activeSubscription.subscriptionType'
        ]);

        return new JsonResource($org);
    }

    public function update(Request $request, int $id)
    {
        $org = $this->query()->findOrFail($id);
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'slug' => ['sometimes', 'required', 'regex:/^[A-Za-z0-9][A-Za-z0-9-]*$/', Rule::unique('organisations', 'slug')->ignore($org->id)],
            'organisation_type_id' => 'sometimes|required|exists:organisation_types,id',
            'email' => 'sometimes|required|email',
            'phone' => 'sometimes|required|string',
            'website' => 'nullable|string',
            'address' => 'nullable|string',
            'city' => 'nullable|string',
            'state' => 'nullable|string',
            'post_code' => 'nullable|string',
            'country_id' => 'sometimes|required|numeric',
            'discoverable' => 'sometimes|boolean',
            'verified' => 'sometimes|boolean',
        ]);

        $org->fill($data);
        if ($org->isDirty('verified') && $org->verified) {
            $org->verified_by = Auth::id();
        }
        $org->save();

        $this->audit($org, 'organisation.updated', "Updated organisation {$org->name}", $data);

        return new JsonResource($org->load($this->with()));
    }

    /** Sets organisations.active only: seats are deliberately not cascaded. */
    public function activation(Request $request, int $id)
    {
        $data = $request->validate(['active' => 'required|boolean']);
        $org = $this->query()->findOrFail($id);
        $org->forceFill(['active' => (int) $data['active']])->save();

        $this->audit($org, $data['active'] ? 'organisation.activated' : 'organisation.deactivated',
            ($data['active'] ? 'Activated' : 'Deactivated') . " organisation {$org->name}", $data);

        return new JsonResource($org->load($this->with()));
    }

    public function destroy(int $id)
    {
        $org = $this->query()->findOrFail($id);
        $org->forceFill(['trashed' => 1, 'active' => 0])->save();

        $this->audit($org, 'organisation.deleted', "Deleted organisation {$org->name}");

        return response()->json(['message' => 'Organisation deleted']);
    }

    public function subscription(Request $request, int $id, SubscriptionManagementService $service)
    {
        $data = $request->validate([
            'subscription_type_id' => 'nullable|exists:subscription_types,id',
            'end_dt' => 'nullable|date',
        ]);
        abort_if(empty($data['subscription_type_id']) && empty($data['end_dt']), 422, 'Provide subscription_type_id and/or end_dt');

        $org = $this->query()->findOrFail($id);
        $endDt = ! empty($data['end_dt']) ? date('Y-m-d H:i:s', strtotime($data['end_dt'])) : null;

        if (! empty($data['subscription_type_id'])) {
            $type = SubscriptionType::withTrashed()->findOrFail($data['subscription_type_id']);
            $months = $endDt
                ? max(1, (int) round(now()->floatDiffInMonths($endDt, false)))
                : max(1, (int) ($type->validity ?: 1));

            // A paid, zero-value invoice so the frontend shows the plan as paid.
            $invoice = OrganisationInvoice::create([
                'organisation_id' => $org->id,
                'transaction_type_id' => TransactionType::where('name', 'Subscription Purchase')->value('id'),
                'currency_id' => $type->currency_id,
                'paid' => 1,
                'total_due' => 0,
                'member_account_id' => Auth::id(),
                'due_date' => now()->format('Y-m-d H:i:s'),
                'notes' => 'Plan changed by system admin ' . Auth::user()->member?->name,
            ]);
            $sub = $service->createSubscription($org->id, $type->id, $months, $invoice->id);
            if ($endDt) {
                $sub->forceFill(['end_dt' => $endDt])->save();
            }
        } else {
            $sub = $org->activeSubscription;
            abort_unless($sub !== null, 422, 'Organisation has no current subscription');
            $sub->forceFill(['end_dt' => $endDt])->save();
        }

        $this->audit($sub, 'organisation.subscription_changed', "Changed subscription of organisation {$org->name}", $data);

        return new JsonResource($this->query()->with($this->with())->findOrFail($id));
    }

    public function smsCredits(Request $request, int $id)
    {
        $data = $request->validate(['credits' => 'required|integer|min:1', 'is_bonus' => 'boolean']);
        $org = $this->query()->findOrFail($id);
        abort_unless($org->smsAccount, 422, 'Organisation has no SMS account');

        $org->smsAccount->addCredit((int) $data['credits'], (int) ($data['is_bonus'] ?? 0));

        $this->audit($org->smsAccount, 'organisation.sms_credits_added',
            "Added {$data['credits']}" . (! empty($data['is_bonus']) ? ' bonus' : '') . " SMS credits to {$org->name}", $data);

        return new JsonResource($org->smsAccount->fresh());
    }
}
