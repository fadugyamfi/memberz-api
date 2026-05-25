<?php

namespace App\Observers;

use App\Models\Expenditure\Expense;
use App\Models\Expenditure\ExpenseAccount;

class ExpenseObserver
{
    /**
     * Handle the Expense "created" event.
     */
    public function created(Expense $expense): void
    {
        $this->applyBalanceDelta(
            $expense->account_id,
            $this->signedAmount($expense->transaction_type, $expense->amount)
        );
    }

    /**
     * Handle the Expense "updated" event.
     */
    public function updated(Expense $expense): void
    {
        if (!$expense->wasChanged(['account_id', 'transaction_type', 'amount'])) {
            return;
        }

        $previousAccountId = $expense->getOriginal('account_id');
        $currentAccountId = $expense->account_id;

        $previousSignedAmount = $this->signedAmount(
            $expense->getOriginal('transaction_type'),
            $expense->getOriginal('amount')
        );

        $currentSignedAmount = $this->signedAmount(
            $expense->transaction_type,
            $expense->amount
        );

        if ($previousAccountId == $currentAccountId) {
            $this->applyBalanceDelta($currentAccountId, $currentSignedAmount - $previousSignedAmount);

            return;
        }

        // Remove prior impact from the previous account, then apply the new impact.
        $this->applyBalanceDelta($previousAccountId, -$previousSignedAmount);
        $this->applyBalanceDelta($currentAccountId, $currentSignedAmount);
    }

    /**
     * Handle the Expense "deleted" event.
     */
    public function deleted(Expense $expense): void
    {
        $this->applyBalanceDelta(
            $expense->account_id,
            -$this->signedAmount($expense->transaction_type, $expense->amount)
        );
    }

    private function signedAmount(?string $transactionType, mixed $amount): float
    {
        $numericAmount = (float) ($amount ?? 0);

        if ($numericAmount == 0.0) {
            return 0.0;
        }

        $isCredit = strtoupper((string) $transactionType) === 'CREDIT';

        return $isCredit ? $numericAmount : -$numericAmount;
    }

    private function applyBalanceDelta(mixed $accountId, float $delta): void
    {
        if (!$accountId || $delta == 0.0) {
            return;
        }

        $query = ExpenseAccount::query()->whereKey($accountId);

        if ($delta > 0) {
            $query->increment('balance', $delta);

            return;
        }

        $query->decrement('balance', abs($delta));
    }
}