<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Requests\ExpenseRequestsReportRequest;
use App\Models\Expenditure\ExpenseRequest;

/**
 * @group Finance Reporting
 */
class ExpenseRequestsReportController
{
    private const STATUSES = ['pending', 'approved', 'rejected', 'posted'];

    /**
     * Expense Requests Report
     */
    public function __invoke(ExpenseRequestsReportRequest $request)
    {
        $requests = ExpenseRequest::query()
            ->where('currency_id', $request->currency_id)
            ->whereBetween('request_dt', [$request->start_date, $request->end_date])
            ->withExists('expense')
            ->with(['items.expenseType', 'requester.member'])
            ->orderBy('request_dt')
            ->get();

        $summary = array_fill_keys(self::STATUSES, ['count' => 0, 'amount' => 0.0]);
        $byType = [];
        $pending = [];
        $approvedDays = [];

        foreach ($requests as $r) {
            $status = $this->status($r);
            $amount = $this->amount($r);
            $summary[$status]['count']++;
            $summary[$status]['amount'] += $amount;

            foreach ($r->items as $item) {
                $name = $item->expenseType?->name ?? 'Uncategorised';
                $byType[$name] ??= array_fill_keys(['requested', ...self::STATUSES], 0.0);
                $byType[$name]['requested'] += (float) $item->total;
                $byType[$name][$status] += (float) $item->total;
            }

            if ($status === 'pending') {
                $pending[] = [
                    'id' => $r->id,
                    'voucher_no' => $r->voucher_no,
                    'request_dt' => $r->request_dt?->format('Y-m-d'),
                    'requested_by' => $r->requester?->member?->name ?? $r->requested_by,
                    'amount' => $amount,
                    'age_days' => (int) $r->request_dt->diffInDays(today()),
                ];
            }

            if ($r->approved_at) {
                $approvedDays[] = (int) $r->request_dt->diffInDays($r->approved_at);
            }
        }

        $byType = collect($byType)
            ->map(fn ($v, $name) => [
                'expense_type_name' => $name,
                'requested' => $v['requested'],
                'approved' => $v['approved'],
                'rejected' => $v['rejected'],
                'posted' => $v['posted'],
            ])
            ->sortByDesc('requested')->values();

        return [
            'summary' => collect(self::STATUSES)->map(fn ($s) => ['status' => $s] + $summary[$s])->all(),
            'by_type' => $byType,
            'pending' => $pending,
            'turnaround' => [
                'approved_count' => \count($approvedDays),
                'avg_days_to_approve' => \count($approvedDays) ? round(\array_sum($approvedDays) / \count($approvedDays), 1) : 0,
            ],
        ];
    }

    private function status(ExpenseRequest $r): string
    {
        if ($r->expense_exists) return 'posted';
        if ($r->approved_at || $r->approved_by_id) return 'approved';
        if ($r->rejected_at) return 'rejected';
        return 'pending';
    }

    private function amount(ExpenseRequest $r): float
    {
        return (float) ($r->amount ?: $r->items->sum('total'));
    }
}
