<?php

namespace App\Services;

use App\Models\MemberAccount;

class AuthLogService {

    public function logImpersonationStart(MemberAccount $admin, MemberAccount $target, ?string $ip, ?string $userAgent) {
        activity()
            ->inLog("auth")
            ->causedBy($admin)
            ->performedOn($target)
            ->event('impersonate_start')
            ->withProperties(['ip' => $ip, 'user_agent' => $userAgent])
            ->log("{$admin->member?->name} started a support session as {$target->member?->name}");
    }

    public function logImpersonationEnd(MemberAccount $admin, MemberAccount $target) {
        activity()
            ->inLog("auth")
            ->causedBy($admin)
            ->performedOn($target)
            ->event('impersonate_end')
            ->log("{$admin->member?->name} ended the support session as {$target->member?->name}");
    }

    public function logLogout(MemberAccount $account) {
        activity()
            ->inLog("auth")
            ->causedBy($account)
            ->performedOn($account)
            ->event('logout')
            ->log(__("User ':account_name' logged out", ['account_name' => $account->member->name]));
    }

    public function logLoginSuccess(MemberAccount $account) {
        activity()
            ->inLog("auth")
            ->causedBy($account)
            ->performedOn($account)
            ->event('login')
            ->log(__("User login by ':account_name' successful", ['account_name' => $account->member->name]));
    }

    public function logLoginFailure(MemberAccount $account) {
        activity()
            ->inLog("auth")
            ->causedBy($account)
            ->performedOn($account)
            ->event('login')
            ->log(__("User login by ':account_name' failed", ['account_name' => $account->member->name]));
    }

    public function logNewAccountRegistered(MemberAccount $account) {
        activity()
            ->inLog("auth")
            ->causedBy($account)
            ->performedOn($account)
            ->event('login')
            ->log(__("New account registered by ':account_name'", ['account_name' => $account->member->name]));
    }

    public function logPasswordReset(MemberAccount $account) {
        activity()
            ->inLog("auth")
            ->causedBy($account)
            ->performedOn($account)
            ->event('login')
            ->log(__("Password reset for account of ':account_name'", ['account_name' => $account->member->name]));
    }

    public function logAccountActivated(MemberAccount $account) {
        activity()
            ->inLog("auth")
            ->causedBy($account)
            ->performedOn($account)
            ->event('login')
            ->log(__("User ':account_name' activated account", ['account_name' => $account->member->name]));
    }

    public function logPasswordResetLinkRequested(MemberAccount $account) {
        activity()
            ->inLog("auth")
            ->causedBy($account)
            ->performedOn($account)
            ->event('login')
            ->log(__("Password reset link requested by ':account_name'", ['account_name' => $account->member->name]));
    }
}
