<?php

namespace App\Http\Controllers\Reporting;

use App\Http\Requests\AccountStatementRequest;
use App\Models\Expenditure\Expense;
use App\Models\Expenditure\ExpenseAccount;
use Illuminate\Support\Facades\DB;

/**
 * @group Finance Reporting
 */
class AccountStatementController
{
    /**
     * Account Statement / Cash Book
     *
     * Opening balance is derived backwards from the live account balance:
     *   opening = balance − Σ signed(amount) of this account's expenses dated on/after start_date
     * This relies on ExpenseObserver keeping `balance` in step with the ledger. Any initial
     * balance entered on the account simply becomes part of the opening figure.
     */
    public function __invoke(AccountStatementRequest $request)
    {
        $account = ExpenseAccount::with('currency', 'bank')->findOrFail($request->account_id); // tenant-scoped

        $signed = "CASE WHEN expenses.transaction_type = 'Credit' THEN expenses.amount ELSE -expenses.amount END";

        $movementsFromStart = (float) Expense::where('account_id', $account->id)
            ->whereDate('transaction_dt', '>=', $request->start_date)
            ->sum(DB::raw($signed));

        $opening = (float) $account->balance - $movementsFromStart;

        $running = $opening;
        $credits = $debits = 0.0;

        $transactions = Expense::where('account_id', $account->id)
            ->whereBetween(DB::raw('DATE(transaction_dt)'), [$request->start_date, $request->end_date])
            ->with('expenseType', 'organisationMember.member')
            ->orderBy('transaction_dt')->orderBy('id')
            ->get()
            ->map(function (Expense $e) use (&$running, &$credits, &$debits) {
                $isCredit = strtoupper((string) $e->transaction_type) === 'CREDIT';  // same test as ExpenseObserver
                $amount = (float) $e->amount;
                $isCredit ? $credits += $amount : $debits += $amount;
                $running += $isCredit ? $amount : -$amount;

                return [
                    'id' => $e->id,
                    'transaction_dt' => $e->transaction_dt?->format('Y-m-d'),
                    'description' => $e->description,
                    'expense_type_name' => $e->expenseType?->name,
                    'payee' => $e->organisationMember?->member?->name,
                    'cheque_number' => $e->cheque_number,
                    'transaction_type' => $e->transaction_type,
                    'credit' => $isCredit ? $amount : 0,
                    'debit' => $isCredit ? 0 : $amount,
                    'running_balance' => round($running, 2),
                ];
            });

        return [
            'account' => [
                'id' => $account->id, 'name' => $account->name, 'account_type' => $account->account_type,
                'bank_name' => $account->bank?->name, 'currency_code' => $account->currency?->currency_code,
            ],
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            'opening_balance' => round($opening, 2),
            'total_credits' => round($credits, 2),
            'total_debits' => round($debits, 2),
            'closing_balance' => round($opening + $credits - $debits, 2),
            'transactions' => $transactions,
        ];
    }
}
