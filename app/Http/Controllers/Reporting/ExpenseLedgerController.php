<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Requests\ExpenseLedgerRequest;
use App\Models\Expenditure\Expense;
use Illuminate\Support\Facades\DB;

/**
 * @group Finance Reporting
 */
class ExpenseLedgerController
{
    /**
     * Expense Ledger
     */
    public function __invoke(ExpenseLedgerRequest $request)
    {
        // ponytail: unpaginated — fine for a date-ranged church ledger; paginate if a range ever returns >5k rows
        return Expense::query()
            ->expenditure()
            ->byCurrencyId($request->currency_id)
            ->whereBetween(DB::raw('DATE(expenses.transaction_dt)'), [$request->start_date, $request->end_date])
            ->when($request->expense_type_id, fn ($q, $id) => $q->where('expenses.expense_type_id', $id))
            ->when($request->account_id, fn ($q, $id) => $q->where('expenses.account_id', $id))
            ->with(['expenseType', 'account', 'organisationMember.member', 'currency'])
            ->orderBy('transaction_dt')->orderBy('id')
            ->get()
            ->transform(fn (Expense $e) => [
                'id' => $e->id,
                'transaction_dt' => $e->transaction_dt?->format('Y-m-d'),
                'expense_type_id' => $e->expense_type_id,
                'expense_type_name' => $e->expenseType?->name,
                'description' => $e->description,
                'payee' => $e->organisationMember?->member?->name,
                'account_name' => $e->account?->name,
                'cheque_number' => $e->cheque_number,
                'expense_request_id' => $e->expense_request_id,
                'amount' => (float) $e->amount,
                'currency_code' => $e->currency?->currency_code,
            ]);
    }
}
