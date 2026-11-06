<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Requests\DuesArrearsRequest;
use App\Models\Contribution;
use App\Models\ContributionType;
use App\Models\OrganisationMember;
use Carbon\Carbon;

/**
 * @group Finance Reporting
 */
class DuesArrearsController
{
    /**
     * Dues Arrears
     */
    public function __invoke(DuesArrearsRequest $request)
    {
        $type = ContributionType::with('currency')->findOrFail($request->contribution_type_id); // tenant-scoped → 404 cross-tenant
        abort_unless($type->fix_amount_per_period && $type->fixed_amount > 0, 422,
            __('This income source has no fixed amount per period'));

        $year = (int) $request->year;
        $yearStart = Carbon::create($year, 1, 1)->startOfDay();
        $yearEnd = $year === now()->year ? now()->startOfDay() : Carbon::create($year, 12, 31)->startOfDay();

        $members = OrganisationMember::approved()->active()
            ->when($request->organisation_member_category_id,
                fn ($q, $id) => $q->where('organisation_members.organisation_member_category_id', $id))
            ->join('members', 'members.id', '=', 'organisation_members.member_id')
            ->select('organisation_members.*')
            ->with('member', 'organisationMemberCategory')
            ->orderBy('members.last_name')
            ->get();

        $paid = Contribution::byYear($year)
            ->byContributionType($type->id)
            ->when($type->currency_id, fn ($q) => $q->byCurrencyId($type->currency_id))
            ->whereNotNull('organisation_member_id')
            ->selectRaw('organisation_member_id, sum(amount) as paid, max(created) as last_paid')
            ->groupBy('organisation_member_id')
            ->get()->keyBy('organisation_member_id');

        $rows = $members->map(function ($m) use ($type, $paid, $yearStart, $yearEnd) {
            $start = $m->membership_start_dt ? Carbon::parse($m->membership_start_dt)->startOfDay() : null;
            $from = $start && $start->gt($yearStart) ? $start : $yearStart;
            $periodsDue = $this->periodsElapsed($type->period ?: 'Monthly', $from, $yearEnd);

            $expected = (float) $type->fixed_amount * $periodsDue;
            $paidAmount = (float) ($paid[$m->id]->paid ?? 0);

            return [
                'organisation_member_id' => $m->id,
                'member_id' => $m->member_id,
                'first_name' => $m->member?->first_name,
                'last_name' => $m->member?->last_name,
                'mobile_number' => $m->member?->mobile_number,
                'email' => $m->member?->email,
                'membership_category' => $m->organisationMemberCategory?->name,
                'periods_due' => $periodsDue,
                'periods_paid' => (int) floor($paidAmount / $type->fixed_amount),
                'expected' => $expected,
                'paid' => $paidAmount,
                'outstanding' => max($expected - $paidAmount, 0),
                'credit' => max($paidAmount - $expected, 0),
                'last_paid' => $paid[$m->id]->last_paid ?? null,
            ];
        })->sortBy([['outstanding', 'desc'], ['last_name', 'asc']])->values();

        return [
            'contribution_type' => [
                'id' => $type->id, 'name' => $type->name, 'period' => $type->period,
                'fixed_amount' => (float) $type->fixed_amount, 'currency_code' => $type->currency?->currency_code,
            ],
            'summary' => [
                'members' => $rows->count(),
                'members_in_arrears' => $rows->where('outstanding', '>', 0)->count(),
                'expected' => $rows->sum('expected'),
                'paid' => $rows->sum('paid'),
                'outstanding' => $rows->sum('outstanding'),
            ],
            'rows' => $rows,
        ];
    }

    private function periodsElapsed(string $period, Carbon $from, Carbon $to): int
    {
        if ($from->gt($to)) return 0;

        return match ($period) {
            'Weekly' => intdiv((int) $from->diffInDays($to), 7) + 1,
            'Quarterly' => ($to->year - $from->year) * 4 + $to->quarter - $from->quarter + 1,
            'Yearly' => 1,
            default => ($to->year - $from->year) * 12 + $to->month - $from->month + 1,
        };
    }
}
