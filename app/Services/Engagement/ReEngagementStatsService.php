<?php

namespace App\Services\Engagement;

use App\Models\MemberAccount;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ReEngagementStatsService
{
    public function buildPayloadForAccount(MemberAccount $account, CarbonInterface $asOf): array
    {
        $windowStart = $asOf->copy()->subDays(14);
        $organisationIds = $this->resolveOrganisationIds($account);

        if (empty($organisationIds)) {
            return [
                'window_start' => $windowStart->toDateString(),
                'window_end' => $asOf->toDateString(),
                'generated_at' => $asOf->toIso8601String(),
                'organisations' => [],
                'totals' => [
                    'organisations' => 0,
                    'new_members' => 0,
                    'contributions_total' => 0,
                    'events_count' => 0,
                ],
            ];
        }

        $organisationNames = DB::table('organisations')
            ->whereIn('id', $organisationIds)
            ->where('active', 1)
            ->where('trashed', 0)
            ->pluck('name', 'id');

        $newMembersByOrganisation = DB::table('organisation_members')
            ->selectRaw('organisation_id, COUNT(*) as total')
            ->whereIn('organisation_id', $organisationIds)
            ->where('active', 1)
            ->where('approved', 1)
            ->whereBetween('created', [$windowStart, $asOf])
            ->groupBy('organisation_id')
            ->pluck('total', 'organisation_id');

        $contributionsByOrganisation = DB::table('module_member_contributions')
            ->selectRaw('organisation_id, COALESCE(SUM(amount), 0) as total')
            ->whereIn('organisation_id', $organisationIds)
            ->where('active', 1)
            ->whereBetween('created', [$windowStart, $asOf])
            ->groupBy('organisation_id')
            ->pluck('total', 'organisation_id');

        $eventsByOrganisation = DB::table('organisation_events')
            ->selectRaw('organisation_id, COUNT(*) as total')
            ->whereIn('organisation_id', $organisationIds)
            ->where('active', 1)
            ->where(function ($query) use ($windowStart, $asOf) {
                $query->whereBetween('created', [$windowStart, $asOf])
                    ->orWhereBetween('start_dt', [$windowStart, $asOf]);
            })
            ->groupBy('organisation_id')
            ->pluck('total', 'organisation_id');

        $organisations = [];
        foreach ($organisationIds as $organisationId) {
            if (!$organisationNames->has($organisationId)) {
                continue;
            }

            $organisations[] = [
                'id' => $organisationId,
                'name' => $organisationNames->get($organisationId),
                'new_members' => (int) ($newMembersByOrganisation->get($organisationId) ?? 0),
                'contributions_total' => (float) ($contributionsByOrganisation->get($organisationId) ?? 0),
                'events_count' => (int) ($eventsByOrganisation->get($organisationId) ?? 0),
            ];
        }

        return [
            'window_start' => $windowStart->toDateString(),
            'window_end' => $asOf->toDateString(),
            'generated_at' => $asOf->toIso8601String(),
            'organisations' => $organisations,
            'totals' => [
                'organisations' => count($organisations),
                'new_members' => array_sum(array_column($organisations, 'new_members')),
                'contributions_total' => array_sum(array_column($organisations, 'contributions_total')),
                'events_count' => array_sum(array_column($organisations, 'events_count')),
            ],
        ];
    }

    protected function resolveOrganisationIds(MemberAccount $account): array
    {
        $adminOrganisationIds = DB::table('organisation_accounts')
            ->where('member_account_id', $account->id)
            ->where('active', 1)
            ->pluck('organisation_id')
            ->all();

        $memberOrganisationIds = DB::table('organisation_members')
            ->where('member_id', $account->member_id)
            ->where('active', 1)
            ->where('approved', 1)
            ->pluck('organisation_id')
            ->all();

        return collect($adminOrganisationIds)
            ->merge($memberOrganisationIds)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
