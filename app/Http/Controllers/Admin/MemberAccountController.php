<?php

namespace App\Http\Controllers\Admin;

use App\Models\Member;
use App\Models\MemberAccount;
use App\Services\AuthLogService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;

class MemberAccountController extends AdminController
{
    public function index(Request $request)
    {
        $q = MemberAccount::withoutGlobalScopes()
            ->where('deleted', $request->boolean('deleted') ? 1 : 0)
            ->with('member.profilePhoto')->withCount('organisationAccounts')
            ->orderByDesc('created');

        if ($term = $request->input('term')) {
            $q->where(fn ($w) => $w->where('username', 'like', "%{$term}%")->orWhere('mobile_number', 'like', "%{$term}%")
                ->orWhereHas('member', fn ($m) => $m->where('first_name', 'like', "%{$term}%")->orWhere('last_name', 'like', "%{$term}%")));
        }
        if ($request->filled('active')) {
            $q->where('active', (int) $request->input('active'));
        }

        return $this->paged($request, $q);
    }

    public function show(int $id)
    {
        $account = MemberAccount::withoutGlobalScopes()->with([
            'member.profilePhoto',
            'organisationAccounts' => fn ($q) => $q->with([
                'organisation' => fn ($o) => $o->withoutGlobalScopes(),
                'organisationRole',
            ]),
        ])->findOrFail($id);

        // memberships() goes through $this->member, so it can't be eager loaded.
        $memberships = $account->member
            ? $account->member->memberships()->with(['organisation' => fn ($o) => $o->withoutGlobalScopes()])->get()
            : collect();

        return new JsonResource($account->setRelation('memberships', $memberships));
    }

    public function update(Request $request, int $id)
    {
        $account = MemberAccount::withoutGlobalScopes()->with('member')->findOrFail($id);
        $data = $request->validate([
            'username' => ['sometimes', 'required', Rule::unique('member_accounts', 'username')->ignore($account->id)],
            'mobile_number' => 'nullable|string',
            'active' => 'sometimes|boolean',
            'email_2fa' => 'sometimes|boolean',
            'timezone' => 'nullable|string',
            'member' => 'sometimes|nullable|array',
        ]);

        // Never password, pass_salt or is_system_admin.
        $account->fill(Arr::only($data, ['username', 'mobile_number', 'active', 'email_2fa', 'timezone']))->save();

        $memberInput = Arr::except(Arr::only(($request->input('member') ?? []), (new Member)->getFillable()), ['active']);
        if ($memberInput && $account->member) {
            $account->member->update($memberInput);
        }

        $this->audit($account, 'member_account.updated', "Updated account {$account->username}", $data);

        return $this->show($account->id);
    }

    public function passwordReset(int $id, AuthLogService $logger)
    {
        $account = MemberAccount::withoutGlobalScopes()->findOrFail($id);
        $status = Password::sendResetLink(['username' => $account->username]);

        if ($status === Password::RESET_THROTTLED) {
            return response()->json(['message' => 'Please wait before requesting another reset link'], 429);
        }
        if ($status !== Password::RESET_LINK_SENT) {
            return response()->json(['message' => 'Error sending password reset link'], 422);
        }

        $logger->logPasswordResetLinkRequested($account);
        $this->audit($account, 'member_account.password_reset_sent', "Sent password reset link to {$account->username}");

        return response()->json(['message' => 'Password reset link sent']);
    }

    public function destroy(int $id)
    {
        $account = MemberAccount::withoutGlobalScopes()->findOrFail($id);
        abort_if($account->isSystemAdmin(), 422, 'System admins cannot be deleted');

        $account->forceFill(['active' => 0, 'deleted' => 1])->save();
        $this->audit($account, 'member_account.deleted', "Deleted account {$account->username}");

        return response()->json(['message' => 'Account deleted']);
    }
}
