<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Requests\IncomeAndExpenditureReportRequest;
use App\Models\Contribution;
use App\Models\Expenditure\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @group Finance Reporting
 * 
 * Returns income and expenditure grouped by type, currency, and year. 
 * Income is derived from contributions (bucketed by receipt date) while expenditure is derived from expenses. 
 * The report can be filtered by specific years or a date range. 
 * If no filters are provided, the report defaults to the current year.
 * 
 * Params: `currency_id` (required), `group_by` (`year` default, or `month`),
 * `years` (CSV/array, year mode), `year` and optional `month` (1-12, month mode).
 * In month mode every month key 1-12 is returned (or only `month` if given).
 * Expenditure only counts typed Debit expenses (deposits and transfers are excluded).
 * 
 * Example request with years filter:
 * GET /api/finance_reporting/income_and_expenditure_report?currency_id=1&years=2022,2023
 * 
 * Example month mode:
 * GET /api/finance_reporting/income_and_expenditure_report?currency_id=1&group_by=month&year=2026
 * {
 *     "group_by": "month",
 *     "year": 2026,
 *     "income": { "1": [ { "contribution_type_name": "Tithe", "currency_code": "GHS", "amount": "1200.00" } ], "2": [], "12": [] },
 *     "expenses": { "1": [ { "expense_type_name": "Rent", "currency_code": "GHS", "amount": "500.00" } ], "2": [], "12": [] }
 * }
 * 
 * Sample response:
 *   {
 *       "income": {
 *           "2024": [
 *               {
 *                   "contribution_type_name": "Tithe",
 *                   "currency_code": "USD",
 *                   "amount": "1200.00"
 *               }
 *           ],
 *           "2025": [
 *               {
 *                   "contribution_type_name": "Offering",
 *                   "currency_code": "USD",
 *                   "amount": "950.00"
 *               }
 *           ]
 *       },
 *       "expenses": {
 *           "2024": [
 *               {
 *                   "expense_type_name": "Rent",
 *                   "currency_code": "USD",
 *                   "amount": "500.00"
 *               }
 *           ],
 *           "2025": []
 *       }
 *     }
 */
class IncomeAndExpenditureReportController {

    /**
     * Income and Expenditure Report
     */
    public function __invoke(IncomeAndExpenditureReportRequest $request)
    {
        $monthMode = $request->group_by === 'month';

        if ($monthMode) {
            $year = (int) ($request->year ?: date('Y'));
            $month = $request->month ? (int) $request->month : null;
            $keys = $month ? [$month] : range(1, 12);
        } else {
            $keys = $this->resolveYears($request) ?: [(int) date('Y')];
        }

        // Income will be contributions grouped by type, currency, and period. The period is the
        // receipt date (when the money was received), not the contribution's editable `year`/`month`
        // columns, so this agrees with contribution_summaries.
        $periodColumn = $monthMode ? 'MONTH(r.receipt_dt)' : 'YEAR(r.receipt_dt)';

        $incomeQuery = Contribution::query()
            ->byCurrencyId($request->currency_id)
            ->with('currency')
            ->selectRaw("module_contribution_types.name, module_member_contributions.currency_id, {$periodColumn} as report_period, sum(module_member_contributions.amount) as amount")
            ->join('module_contribution_types', 'module_contribution_types.id', '=', 'module_member_contributions.module_contribution_type_id')
            ->join('module_contribution_receipts as r', 'r.id', '=', 'module_member_contributions.module_contribution_receipt_id')
            ->where('r.active', 1)
            ->groupBy('report_period')
            ->groupBy('module_contribution_types.name')
            ->groupBy('module_member_contributions.currency_id')
            ->orderBy('report_period')
            ->orderBy('module_contribution_types.name')
            ->orderBy('module_member_contributions.currency_id');

        if ($monthMode) {
            $incomeQuery->whereRaw('YEAR(r.receipt_dt) = ?', [$year]);
            if ($month) {
                $incomeQuery->whereRaw('MONTH(r.receipt_dt) = ?', [$month]);
            }
        } else {
            $incomeQuery->whereIn(DB::raw('YEAR(r.receipt_dt)'), $keys);
        }

        $income = $incomeQuery->get()
            ->transform(function ($d) {
                return [
                    'period' => (int) $d->report_period,
                    'contribution_type_name' => $d->name,
                    'currency_code' => optional($d->currency)->currency_code,
                    'amount' => $d->amount,
                ];
            });

        // Expenditure will be typed debit expenses grouped by type, currency, and period.
        $expenseColumn = $monthMode ? 'MONTH(expenses.transaction_dt)' : 'YEAR(expenses.transaction_dt)';

        $expensesQuery = Expense::query()
            ->expenditure()
            ->byCurrencyId($request->currency_id)
            ->with('currency')
            ->selectRaw("expense_types.name, expense_types.id as expense_type_id, expenses.currency_id, {$expenseColumn} as report_period, sum(amount) as amount")
            ->join('expense_types', 'expense_types.id', '=', 'expense_type_id')
            ->groupBy('report_period')
            ->groupBy('expense_types.name')
            ->groupBy('expense_types.id')
            ->groupBy('expenses.currency_id')
            ->orderBy('report_period')
            ->orderBy('expense_types.name')
            ->orderBy('expenses.currency_id');

        if ($monthMode) {
            $expensesQuery->whereRaw('YEAR(expenses.transaction_dt) = ?', [$year]);
            if ($month) {
                $expensesQuery->whereRaw('MONTH(expenses.transaction_dt) = ?', [$month]);
            }
        } else {
            $expensesQuery->whereIn(DB::raw('YEAR(expenses.transaction_dt)'), $keys);
        }

        $expenses = $expensesQuery->get()
            ->transform(function ($d) {
                return [
                    'period' => (int) $d->report_period,
                    'expense_type_id' => $d->expense_type_id,
                    'expense_type_name' => $d->name,
                    'currency_code' => optional($d->currency)->currency_code,
                    'amount' => $d->amount,
                ];
            });

        return array_filter([
            'group_by' => $monthMode ? 'month' : 'year',
            'year' => $monthMode ? $year : null,
            'income' => $this->groupRowsByPeriod($income, $keys),
            'expenses' => $this->groupRowsByPeriod($expenses, $keys),
        ], fn ($v) => $v !== null);
    }

    private function resolveYears(Request $request): array
    {
        $requestedYears = $request->input('years', $request->input('year', []));

        if (is_string($requestedYears)) {
            $requestedYears = array_map('trim', explode(',', $requestedYears));
        }

        if (! is_array($requestedYears)) {
            $requestedYears = [$requestedYears];
        }

        $years = [];

        foreach ($requestedYears as $year) {
            if (is_numeric($year)) {
                $years[] = (int) $year;
            }
        }

        if (! empty($years)) {
            return array_values(array_unique($years));
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $startYear = (int) date('Y', strtotime((string) $request->start_date));
            $endYear = (int) date('Y', strtotime((string) $request->end_date));

            if ($startYear > 0 && $endYear > 0 && $startYear <= $endYear) {
                return range($startYear, $endYear);
            }
        }

        return [];
    }

    private function groupRowsByPeriod(Collection $rows, array $keys): array
    {
        $groupedRows = [];

        foreach ($keys as $key) {
            $groupedRows[(string) $key] = [];
        }

        foreach ($rows as $row) {
            $period = (string) $row['period'];
            unset($row['period']);

            if (! \array_key_exists($period, $groupedRows)) {
                $groupedRows[$period] = [];
            }

            $groupedRows[$period][] = $row;
        }

        return $groupedRows;
    }
}