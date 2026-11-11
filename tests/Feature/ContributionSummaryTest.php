<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\ContributionReceipt;
use App\Models\ContributionSummary;
use App\Models\ContributionType;
use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationMember;
use App\Services\ContributionService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Summaries must always equal a live recount of the contributions.
 * Runs against the test DB; every test builds its own organisation, so rows never collide.
 */
class ContributionSummaryTest extends TestCase
{
    private Organisation $org;
    private OrganisationMember $member;
    private ContributionType $tithe;
    private ContributionType $offering;
    private ContributionService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $user = MemberAccount::factory()->create();
        $this->org = Organisation::factory()->create(['name' => 'Summary Org', 'member_account_id' => $user->id]);
        $this->member = OrganisationMember::factory()->recycle(collect([$this->org, $user->member]))->create();
        $this->tithe = ContributionType::factory()->recycle($this->org)->create(['name' => 'Tithe']);
        $this->offering = ContributionType::factory()->recycle($this->org)->create(['name' => 'Offering']);
        $this->service = app(ContributionService::class);

        \Landlord::addTenant($this->org);
        \Landlord::applyTenantScopesToDeferredModels();
    }

    private function receipt(string $dt, string $no): ContributionReceipt
    {
        return ContributionReceipt::factory()->recycle($this->org)->create([
            'receipt_dt' => $dt, 'receipt_no' => $no,
            'organisation_account_id' => $this->org->organisationAccounts()->first()?->id,
        ]);
    }

    private function give(ContributionReceipt $r, ContributionType $t, float $amount, int $currency = 80): Contribution
    {
        return Contribution::factory()->recycle(collect([$this->org, $r, $this->member, $t]))->create([
            'amount' => $amount, 'currency_id' => $currency,
            'year' => (int) date('Y', strtotime($r->receipt_dt)),
            'month' => (int) date('n', strtotime($r->receipt_dt)),
        ]);
    }

    private function total(int $year = 2025, int $currency = 80): float
    {
        return (float) ContributionSummary::getByYear($year)->getByCurrencyId($currency)->sum('amount');
    }

    private function totalOn(string $dt, ContributionType $t, int $currency = 80): float
    {
        return (float) ContributionSummary::getByReceiptDt($dt)->getByContributionTypeId($t->id)
            ->getByCurrencyId($currency)->sum('amount');
    }

    public function testCreateSumsContributionsPerTypeAndDate()
    {
        $r = $this->receipt('2025-03-02', 'S1');
        $this->give($r, $this->tithe, 100);
        $this->give($r, $this->tithe, 50);
        $this->give($r, $this->offering, 30);

        $this->assertEquals(150, $this->totalOn('2025-03-02', $this->tithe));
        $this->assertEquals(30, $this->totalOn('2025-03-02', $this->offering));
        $this->assertEquals(180, $this->total());
    }

    public function testRefreshSummaryZeroesRowWithNoContributionsAndCreatesNothingForEmptyKey()
    {
        $r = $this->receipt('2025-03-02', 'S2');
        $c = $this->give($r, $this->tithe, 100);
        $this->assertEquals(100, $this->total());

        $c->delete(); // soft delete (active = 0)
        $this->service->refreshSummary($this->org->id, $this->tithe->id, 80, '2025-03-02');
        $this->assertEquals(0, $this->total());

        $before = ContributionSummary::count();
        $this->assertNull($this->service->refreshSummary($this->org->id, $this->tithe->id, 80, '2025-09-09'));
        $this->assertEquals($before, ContributionSummary::count());
    }

    public function testEditingAmountUpdatesSummary()
    {
        $r = $this->receipt('2025-03-02', 'S3');
        $c = $this->give($r, $this->tithe, 100);

        $c->update(['amount' => 175]);

        $this->assertEquals(175, $this->total());
    }

    public function testChangingTypeDoesNotLeaveOldRowBehind()
    {
        $r = $this->receipt('2025-03-02', 'S4');
        $c = $this->give($r, $this->tithe, 100);

        $c->update(['module_contribution_type_id' => $this->offering->id]);

        $this->assertEquals(0, $this->totalOn('2025-03-02', $this->tithe));
        $this->assertEquals(100, $this->totalOn('2025-03-02', $this->offering));
        $this->assertEquals(100, $this->total()); // would be 200 before the fix
    }

    public function testChangingCurrencyDoesNotLeaveOldRowBehind()
    {
        $r = $this->receipt('2025-03-02', 'S5');
        $c = $this->give($r, $this->tithe, 100, 80);

        $c->update(['currency_id' => 1]);

        $this->assertEquals(0, $this->total(2025, 80));
        $this->assertEquals(100, $this->total(2025, 1));
    }

    public function testMovingReceiptDateMovesWholeReceiptWithoutDoubleCounting()
    {
        $r = $this->receipt('2025-03-02', 'S6');
        $a = $this->give($r, $this->tithe, 100);
        $this->give($r, $this->offering, 40); // shares the receipt, moves with it

        request()->merge(['receipt_dt' => '2025-04-06']);
        $a->update(['description' => 'edited']);
        request()->replace([]);

        $this->assertEquals(0, $this->totalOn('2025-03-02', $this->tithe));
        $this->assertEquals(0, $this->totalOn('2025-03-02', $this->offering));
        $this->assertEquals(100, $this->totalOn('2025-04-06', $this->tithe));
        $this->assertEquals(40, $this->totalOn('2025-04-06', $this->offering));
        $this->assertEquals(140, $this->total());
    }

    public function testPartialUpdateDoesNotNullReceiptDate()
    {
        $r = $this->receipt('2025-03-02', 'S7');
        $c = $this->give($r, $this->tithe, 100);

        request()->replace([]);
        $c->update(['amount' => 60]);

        $this->assertEquals('2025-03-02', substr((string) $r->fresh()->receipt_dt, 0, 10));
        $this->assertEquals(60, $this->total());
    }

    public function testDeleteRemovesAmountFromSummary()
    {
        $r = $this->receipt('2025-03-02', 'S8');
        $a = $this->give($r, $this->tithe, 100);
        $this->give($r, $this->tithe, 25);

        $a->delete();

        $this->assertEquals(25, $this->total());
    }

    public function testRebuildCoversEveryTypeCurrencyAndDateAndMatchesLiveTotals()
    {
        $r1 = $this->receipt('2025-03-02', 'R1');
        $r2 = $this->receipt('2025-03-09', 'R2');
        $this->give($r1, $this->tithe, 100);
        $this->give($r1, $this->offering, 30);          // second type, same date
        $this->give($r1, $this->tithe, 5, 1);           // second currency, same date
        $this->give($r2, $this->tithe, 70);
        $this->give($r2, $this->tithe, 999)->delete();  // inactive must not be counted

        // corrupt the table: wrong amount + a stale extra row
        ContributionSummary::query()->first()->update(['amount' => 12345]);
        (new ContributionSummary())->createSummary('2025-01-05', 777, $this->give($r1, $this->tithe, 0));

        $this->service->rebuildContributionSummaries();

        $this->assertEquals(100, $this->totalOn('2025-03-02', $this->tithe));
        $this->assertEquals(30, $this->totalOn('2025-03-02', $this->offering));
        $this->assertEquals(5, $this->totalOn('2025-03-02', $this->tithe, 1));
        $this->assertEquals(70, $this->totalOn('2025-03-09', $this->tithe));
        $this->assertEquals(200, $this->total(2025, 80));

        $live = (float) Contribution::byYear(2025)->byCurrencyId(80)->sum('amount');
        $this->assertEquals($live, $this->total(2025, 80));
    }

    public function testRebuildReproducesExactlyWhatTheObserverBuilds()
    {
        // spread across month boundaries and weekdays so the SQL week expression is exercised
        foreach (['2025-01-01', '2025-01-06', '2025-01-31', '2025-03-02', '2025-03-03', '2025-06-30', '2025-12-28'] as $i => $dt) {
            $r = $this->receipt($dt, "W$i");
            $this->give($r, $this->tithe, 10 + $i);
            $this->give($r, $this->offering, 5);
        }

        $snapshot = fn () => ContributionSummary::orderBy('receipt_dt')->orderBy('module_contribution_type_id')->get()
            ->map(fn ($s) => [substr((string) $s->receipt_dt, 0, 10), $s->module_contribution_type_id, $s->currency_id,
                (int) $s->week, (int) $s->month, (int) $s->year, (float) $s->amount])->all();

        $before = $snapshot();
        $rows = $this->service->rebuildContributionSummaries();

        $this->assertCount(14, $before);
        $this->assertSame(14, $rows);
        $this->assertSame($before, $snapshot());
    }

    public function testRebuildLeavesOtherTenantsUntouched()
    {
        $this->give($this->receipt('2025-03-02', 'T1'), $this->tithe, 10);

        // creating another organisation switches the active tenant, so restore ours afterwards
        $otherUser = MemberAccount::factory()->create();
        $other = Organisation::factory()->create(['name' => 'Other Org', 'member_account_id' => $otherUser->id]);
        \Landlord::addTenant($this->org);
        \Landlord::applyTenantScopesToDeferredModels();

        // seed a row for another tenant, bypassing the tenant scope
        $row = ContributionSummary::withoutGlobalScopes()->create([
            'organisation_id' => $other->id, 'receipt_dt' => '2025-03-02', 'module_contribution_type_id' => $this->tithe->id,
            'week' => 1, 'month' => 3, 'year' => 2025, 'currency_id' => 80, 'amount' => 500,
        ]);

        $this->service->rebuildContributionSummaries();

        $this->assertNotNull(ContributionSummary::withoutGlobalScopes()->find($row->id));
        $this->assertEquals(10, $this->total());
    }
}
