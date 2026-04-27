<?php

namespace App\Services\Engagement;

use App\Models\MemberAccount;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReEngagementAudienceService
{
    public function eligibleQuery(CarbonInterface $asOf): Builder
    {
        $loginSince = $asOf->copy()->subMonthsNoOverflow(24);
        $inactiveSince = $asOf->copy()->subDays(14);

        return DB::table('member_accounts as ma')
            ->select('ma.id')
            ->where('ma.active', 1)
            ->whereNotNull('ma.username')
            ->where('ma.username', 'like', '%@%')
            ->whereExists(function (Builder $query) use ($loginSince) {
                $query->selectRaw('1')
                    ->from('activity_log as login_activity')
                    ->whereColumn('login_activity.causer_id', 'ma.id')
                    ->where('login_activity.causer_type', MemberAccount::class)
                    ->where('login_activity.log_name', 'auth')
                    ->where('login_activity.event', 'login')
                    ->where('login_activity.description', 'like', 'User login by%successful')
                    ->where('login_activity.created_at', '>=', $loginSince);
            })
            ->whereNotExists(function (Builder $query) use ($inactiveSince) {
                $query->selectRaw('1')
                    ->from('activity_log as recent_activity')
                    ->whereColumn('recent_activity.causer_id', 'ma.id')
                    ->where('recent_activity.causer_type', MemberAccount::class)
                    ->where('recent_activity.created_at', '>=', $inactiveSince);
            })
            ->orderBy('ma.id');
    }
}
