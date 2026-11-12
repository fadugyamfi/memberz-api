<?php

namespace App\Console\Commands;

use App\Models\MemberAccount;
use Illuminate\Console\Command;

class SystemAdmin extends Command
{
    protected $signature = 'memberz:system-admin {username} {--revoke}';

    protected $description = 'Grant or revoke system admin on a member account. The only way to set the flag.';

    public function handle(): int
    {
        $account = MemberAccount::where('username', $this->argument('username'))->first();

        if (! $account) {
            $this->error('No account with that username.');
            return self::FAILURE;
        }

        $revoke = (bool) $this->option('revoke');
        $account->forceFill(['is_system_admin' => ! $revoke])->save();

        activity()->inLog('system_admin')->performedOn($account)->event($revoke ? 'revoked' : 'granted')
            ->log($revoke ? 'System admin revoked' : 'System admin granted');

        if (! $revoke && ! $account->hasAdminTwoFactor()) {
            $this->warn('2FA is not enabled: this account cannot use the admin area until it is.');
        }

        $this->info(($revoke ? 'Revoked' : 'Granted') . " system admin: {$account->username}");
        return self::SUCCESS;
    }
}
