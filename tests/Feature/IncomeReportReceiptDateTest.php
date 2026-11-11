<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\ContributionReceipt;
use App\Models\ContributionSummary;
use App\Models\ContributionType;
use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationMember;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Income is attributed to the receipt date, so the income & expenditure report must agree with
 * contribution_summaries even when a contribution's own `year`/`month` columns say otherwise
 * (e.g. a late December payment received in January).
 */
class IncomeReportReceiptDateTest extends TestCase
{
    public function testReportBucketsIncomeByReceiptDateAndMatchesSummaries()
    {
        Mail::fake();

        $user = MemberAccount::factory()->create();
        $org = Organisation::factory()->create(['name' => 'Receipt Date Org', 'member_account_id' => $user->id]);
        $member = OrganisationMember::factory()->recycle(collect([$org, $user->member]))->create();
        $type = ContributionType::factory()->recycle($org)->create(['name' => 'Tithe']);
        $accountId = $org->organisationAccounts()->first()?->id;

        $make = fn (string $dt, string $no, float $amount, int $year, int $month) => Contribution::factory()
            ->recycle(collect([
                $org, $member, $type,
                ContributionReceipt::factory()->recycle($org)->create([
                    'receipt_dt' => $dt, 'receipt_no' => $no, 'organisation_account_id' => $accountId,
                ]),
            ]))->create(['amount' => $amount, 'year' => $year, 'month' => $month, 'currency_id' => 80]);

        $make('2026-03-01', 'D1', 100, 2026, 3);  // ordinary
        $make('2026-01-04', 'D2', 40, 2025, 12);  // received Jan 2026, intended for Dec 2025
        $make('2025-12-28', 'D3', 7, 2026, 1);    // received Dec 2025, labelled Jan 2026

        $headers = ['X-Tenant-Id' => $org->uuid];
        $base = '/api/finance_reporting/income_and_expenditure_report?currency_id=80';

        $r = $this->actingAs($user, 'api')->withHeaders($headers)->getJson("$base&years=2026")->assertOk()->json();
        $this->assertEquals(140, array_sum(array_column($r['income']['2026'], 'amount')));

        $r = $this->actingAs($user, 'api')->withHeaders($headers)->getJson("$base&years=2025")->assertOk()->json();
        $this->assertEquals(7, array_sum(array_column($r['income']['2025'], 'amount')));

        $m = $this->actingAs($user, 'api')->withHeaders($headers)
            ->getJson("$base&group_by=month&year=2026")->assertOk()->json();
        $this->assertEquals(40, array_sum(array_column($m['income']['1'], 'amount')));
        $this->assertEquals(100, array_sum(array_column($m['income']['3'], 'amount')));

        // the dashboard tile source agrees
        \Landlord::addTenant($org);
        \Landlord::applyTenantScopesToDeferredModels();
        $this->assertEquals(140, (float) ContributionSummary::getByYear(2026)->getByCurrencyId(80)->sum('amount'));
    }
}
