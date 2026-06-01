<?php

namespace App\Http\Controllers\Reporting;

use App\Models\Contribution;
use App\Models\Expenditure\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * @group Finance Reporting
 * 
 * Returns income and expenditure grouped by type, currency, and year. 
 * Income is derived from contributions while expenditure is derived from expenses. 
 * The report can be filtered by specific years or a date range. 
 * If no filters are provided, the report defaults to the current year.
 * 
 * Example request with years filter:
 * GET /api/reporting/income_and_expenditure_report?currency_id=1&years=2022,2023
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
    public function __invoke(Request $request)
    {
        $years = $this->resolveYears($request);

        // Income will be contributions grouped by type, currency, and year.
        $incomeQuery = Contribution::query()
            ->byCurrencyId($request->currency_id)
            ->with('currency')
            ->selectRaw('module_contribution_types.name, module_member_contributions.currency_id, module_member_contributions.year as report_year, sum(amount) as amount')
            ->join('module_contribution_types', 'module_contribution_types.id', '=', 'module_contribution_type_id')
            ->groupBy('report_year')
            ->groupBy('module_contribution_types.name')
            ->groupBy('module_member_contributions.currency_id')
            ->orderBy('report_year')
            ->orderBy('module_contribution_types.name')
            ->orderBy('module_member_contributions.currency_id');

        if (! empty($years)) {
            $incomeQuery->where(function ($query) use ($years) {
                foreach ($years as $index => $year) {
                    if ($index === 0) {
                        $query->byYear($year);
                        continue;
                    }

                    $query->orWhere(function ($nestedQuery) use ($year) {
                        $nestedQuery->byYear($year);
                    });
                }
            });
        } else if ($request->filled('start_date') && $request->filled('end_date')) {
            $incomeQuery->whereBetween(DB::raw('DATE(module_member_contributions.created)'), [$request->start_date, $request->end_date]);
        } else {
            // If no years or date range provided, default to current year.
            $currentYear = (int) date('Y');
            $incomeQuery->byYear($currentYear);
            $years = [$currentYear];
        }

        $income = $incomeQuery->get()
            ->transform(function ($d) {
                return [
                    'year' => (int) $d->report_year,
                    'contribution_type_name' => $d->name,
                    'currency_code' => optional($d->currency)->currency_code,
                    'amount' => $d->amount,
                ];
            });

        // Expenditure will be expenses grouped by type, currency, and year.
        $expensesQuery = Expense::query()
            ->byCurrencyId($request->currency_id)
            ->with('currency')
            ->selectRaw('expense_types.name, expense_types.id as expense_type_id, expenses.currency_id, YEAR(expenses.transaction_dt) as report_year, sum(amount) as amount')
            ->join('expense_types', 'expense_types.id', '=', 'expense_type_id')
            ->groupBy('report_year')
            ->groupBy('expense_types.name')
            ->groupBy('expense_types.id')
            ->groupBy('expenses.currency_id')
            ->orderBy('report_year')
            ->orderBy('expense_types.name')
            ->orderBy('expenses.currency_id');

        if (! empty($years)) {
            $expensesQuery->whereIn(DB::raw('YEAR(expenses.transaction_dt)'), $years);
        } else if ($request->filled('start_date') && $request->filled('end_date')) {
            $expensesQuery->whereBetween(DB::raw('DATE(expenses.transaction_dt)'), [$request->start_date, $request->end_date]);
        } else {
            // If no years or date range provided, default to current year.
            $currentYear = (int) date('Y');
            $nextYear = $currentYear + 1;
            $expensesQuery->whereBetween(DB::raw('DATE(expenses.transaction_dt)'), ["{$currentYear}-01-01", "{$nextYear}-01-01"]);
            $years = [$currentYear];
         }

        $expenses = $expensesQuery->get()
            ->transform(function ($d) {
                return [
                    'year' => (int) $d->report_year,
                    'expense_type_name' => $d->name,
                    'currency_code' => optional($d->currency)->currency_code,
                    'amount' => $d->amount,
                ];
            });

        return [
            'income' => $this->groupRowsByYear($income, $years),
            'expenses' => $this->groupRowsByYear($expenses, $years),
        ];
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

    private function groupRowsByYear(Collection $rows, array $years): array
    {
        $groupedRows = [];

        foreach ($years as $year) {
            $groupedRows[(string) $year] = [];
        }

        foreach ($rows as $row) {
            $year = (string) $row['year'];
            unset($row['year']);

            if (! array_key_exists($year, $groupedRows)) {
                $groupedRows[$year] = [];
            }

            $groupedRows[$year][] = $row;
        }

        return $groupedRows;
    }
}