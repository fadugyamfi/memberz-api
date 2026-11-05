<?php

namespace App\Http\Controllers;

use App\Models\Expenditure\Expense;
use Illuminate\Http\Request;

/**
 * @group Expense Summary Reports
 */
class ExpenseSummaryReportController extends Controller
{
    /**
     * Expenditure Trend
     *
     * Monthly expenditure totals per currency for a year (defaults to the current year).
     */
    public function getTrendReport(Request $request)
    {
        $year = (int) ($request->year ?: date('Y'));

        return Expense::query()->expenditure()->with('currency')
            ->selectRaw('MONTH(expenses.transaction_dt) as month, expenses.currency_id, sum(amount) as amount')
            ->whereRaw('YEAR(expenses.transaction_dt) = ?', [$year])
            ->groupBy('month')
            ->groupBy('expenses.currency_id')
            ->orderBy('month')
            ->get()
            ->transform(fn ($d) => [
                'month' => (int) $d->month,
                'currency_id' => $d->currency_id,
                'currency_code' => optional($d->currency)->currency_code ?? '',
                'amount' => $d->amount,
            ]);
    }

    /**
     * Expenditure By Category
     *
     * Totals per expense type for a year, or a single month when `month` is given.
     */
    public function categoryBreakdown(Request $request)
    {
        $year = (int) ($request->year ?: date('Y'));

        $query = Expense::query()->expenditure()->with('currency')
            ->selectRaw('expense_types.id as expense_type_id, expense_types.name, expenses.currency_id, sum(amount) as amount')
            ->join('expense_types', 'expense_types.id', '=', 'expenses.expense_type_id')
            ->whereRaw('YEAR(expenses.transaction_dt) = ?', [$year]);

        if ($request->month) {
            $query->whereRaw('MONTH(expenses.transaction_dt) = ?', [(int) $request->month]);
        }

        return $query
            ->groupBy('expense_types.id')
            ->groupBy('expense_types.name')
            ->groupBy('expenses.currency_id')
            ->orderByDesc('amount')
            ->get()
            ->transform(fn ($d) => [
                'expense_type_id' => $d->expense_type_id,
                'expense_type_name' => $d->name,
                'currency_id' => $d->currency_id,
                'currency_code' => optional($d->currency)->currency_code ?? '',
                'amount' => $d->amount,
            ]);
    }
}
