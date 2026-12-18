<?php 

namespace App\Services;

use App\Models\Contribution;
use App\Models\ContributionReceipt;
use App\Models\ContributionReceiptSetting;
use App\Models\ContributionSummary;
use App\Models\ContributionType;
use App\Models\Currency;
use App\Models\Expenditure\Expense;
use App\Models\SmsAccountMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use NunoMazer\Samehouse\Facades\Landlord;

class ContributionService
{
    /**
     * Find or create the receipt for a new contribution (or batch of them).
     * In auto mode the number comes from the org counter, which is locked for the
     * duration of the surrounding transaction so concurrent saves cannot reuse a number.
     */
    public function resolveReceipt(int $organisationId, ?string $manualReceiptNo, ?string $receiptDt, ?string $countedBy = null): ContributionReceipt {
        $settings = ContributionReceiptSetting::lockForUpdate()->first();
        $receiptNo = $settings->receipt_mode == 'auto' ? $settings->nextReceiptNo() : $manualReceiptNo;

        $receipt = ContributionReceipt::firstOrCreate([
            'receipt_no' => $receiptNo,
            'receipt_dt' => $receiptDt ?? date('Y-m-d'),
            'organisation_id' => $organisationId,
        ], [
            'organisation_account_id' => Auth::user()?->tenantAccount?->id,
            'counted_by' => $countedBy,
            'active' => true
        ]);

        if( $receipt->wasRecentlyCreated && $settings->receipt_mode == 'auto' ) {
            $settings->incrementCounter();
        }

        return $receipt;
    }

    /**
     * Get Available Years
     */
    public function getAvailableContributionYears(){
        return collect(SmsAccountMessage::withoutGlobalScopes()->latestYears()->get()->pluck('year'))
            ->merge( Contribution::getLatestYears()->get()->pluck('year') )
            ->merge( Expense::query()->selectRaw('DISTINCT YEAR(transaction_dt) as year')->pluck('year') )
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    public function getContributionYearsForMember(mixed $organisationMemberId){
        if( !$organisationMemberId ) {
            return $this->getAvailableContributionYears();
        }

        return (Contribution::getLatestYears()->where('organisation_member_id', $organisationMemberId)->pluck('year'))
            ->unique()
            ->values()
            ->all();
    }

    public function getContributionTypesForMember(mixed $organisationMemberId) {
        if( !$organisationMemberId ) {
            return ContributionType::all(['id', 'name']);
        }   

        $contributionTypeIds = Contribution::where('organisation_member_id', $organisationMemberId)
            ->pluck('module_contribution_type_id')
            ->unique();

        return ContributionType::whereIn('id', $contributionTypeIds)->select(['id', 'name'])->get();
    }

    public function getContributionCurrenciesForMember(mixed $organisationMemberId) {
        if( !$organisationMemberId ) {
            return Currency::all(['id', 'currency_code']);
        }   

        $currencyIds = Contribution::where('organisation_member_id', $organisationMemberId)
            ->pluck('currency_id')
            ->unique();

        return Currency::whereIn('id', $currencyIds)->select(['id', 'currency_code'])->get();
    }

    /**
     * Rebuild the active organisation's summaries with one set-based INSERT ... SELECT inside a
     * transaction (a failure leaves the old summaries in place). One row per organisation, type,
     * currency and receipt date, built from active contributions on active receipts.
     *
     * The week expression mirrors ContributionSummary::getWeeks($date, 'Monday'): 1 + the number of
     * Mondays between the 1st of the month and the date, inclusive.
     *
     * @return int number of summary rows created
     */
    public function rebuildContributionSummaries(): int {
        $organisationId = Landlord::getTenants()->first();
        $table = (new ContributionSummary())->getTable();
        $contributions = (new Contribution())->getTable();
        $receipts = (new ContributionReceipt())->getTable();

        $firstMondayOffset = "((7 - WEEKDAY(DATE_FORMAT(t.d, '%Y-%m-01'))) % 7)";
        $week = "1 + IF({$firstMondayOffset} <= DAY(t.d) - 1, FLOOR((DAY(t.d) - 1 - {$firstMondayOffset}) / 7) + 1, 0)";

        $sql = "INSERT INTO {$table}
                (organisation_id, receipt_dt, module_contribution_type_id, week, month, year, currency_id, amount, created, modified, deleted)
            SELECT t.organisation_id, t.d, t.module_contribution_type_id, {$week}, MONTH(t.d), YEAR(t.d), t.currency_id, SUM(t.amount), NOW(), NOW(), 0
            FROM (
                SELECT c.organisation_id, c.module_contribution_type_id, c.currency_id, c.amount, DATE(r.receipt_dt) AS d
                FROM {$contributions} c
                JOIN {$receipts} r ON r.id = c.module_contribution_receipt_id
                WHERE c.active = 1 AND r.active = 1 AND r.receipt_dt IS NOT NULL"
                . ($organisationId ? ' AND c.organisation_id = ?' : '') . "
            ) t
            GROUP BY t.organisation_id, t.module_contribution_type_id, t.currency_id, t.d";

        return DB::transaction(function () use ($sql, $organisationId) {
            // Tenant-scoped hard delete (toBase keeps the tenant scope but skips the soft-delete
            // override). truncate() would wipe every tenant.
            ContributionSummary::query()->toBase()->delete();

            return DB::affectingStatement($sql, $organisationId ? [$organisationId] : []);
        });
    }

    /**
     * Generate or update contribution summary record for the contribution receipt date.
     * This method should be called when creating, updating or deleting a contribution
     * record to keep the summary record up to date.
     *
     * @param Contribution $contribution The contribution record that is being created, updated or deleted
     * @throws \Exception If the receipt date is not found for the contribution record
     */
    public function generateContributionSummary(Contribution $contribution): ?ContributionSummary {
        $contribution->load('contributionReceipt');

        $receipt_dt = $contribution->contributionReceipt?->receipt_dt;

        if( !$receipt_dt ) {
            throw new \Exception('Receipt date not found for contribution ID: ' . $contribution->id);
        }

        return $this->refreshSummary(
            $contribution->organisation_id,
            $contribution->module_contribution_type_id,
            $contribution->currency_id,
            $receipt_dt
        );
    }

    /**
     * Recompute one summary row from the live contributions for the given key.
     * Callable for keys that no longer match any contribution (e.g. the old key after
     * an edit moved a contribution), in which case the existing row drops to 0.
     */
    public function refreshSummary(int $organisationId, int $typeId, int $currencyId, string $receipt_dt): ?ContributionSummary {
        $receipt_dt = Carbon::parse($receipt_dt)->toDateString();

        $key = (new Contribution())->forceFill([
            'organisation_id' => $organisationId,
            'module_contribution_type_id' => $typeId,
            'currency_id' => $currencyId,
        ]);

        $existing = ContributionSummary::getExistingSummaryRecord($receipt_dt, $key)->first();
        $sumAmount = Contribution::getSummaryData($receipt_dt, $key)->sum('amount');

        if ($existing) {
            $existing->amount = $sumAmount;
            $existing->save();
            return $existing;
        }

        // Nothing to summarise and no stale row to zero out.
        return $sumAmount > 0 ? (new ContributionSummary())->createSummary($receipt_dt, $sumAmount, $key) : null;
    }
}