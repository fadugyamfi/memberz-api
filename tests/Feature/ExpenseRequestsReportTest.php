<?php

namespace Tests\Feature;

use App\Models\Expenditure\Expense;
use App\Models\Expenditure\ExpenseAccount;
use App\Models\Expenditure\ExpenseRequest;
use App\Models\Expenditure\ExpenseType;
use App\Models\MemberAccount;
use App\Models\Organisation;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ExpenseRequestsReportTest extends TestCase
{
    public function testReportSummarisesByStatusAndExcludesOutOfScope()
    {
        Mail::fake();
        $user = MemberAccount::factory()->create();
        $org = Organisation::factory()->create(['name' => 'ER Org', 'member_account_id' => $user->id]);
        $c = 80;
        $rent = ExpenseType::create(['organisation_id' => $org->id, 'name' => 'Rent']);
        $power = ExpenseType::create(['organisation_id' => $org->id, 'name' => 'Power']);

        $make = function (array $attrs, array $items = []) use ($org, $c) {
            $r = ExpenseRequest::create($attrs + [
                'organisation_id' => $org->id, 'currency_id' => $c, 'request_dt' => '2026-03-10', 'amount' => 100,
            ]);
            foreach ($items as [$typeId, $total]) {
                $r->items()->create([
                    'organisation_id' => $org->id, 'description' => 'x', 'currency_id' => $c,
                    'quantity' => 1, 'unit_price' => $total, 'total' => $total, 'expense_type_id' => $typeId,
                ]);
            }
            return $r;
        };

        $pendingOld = $make(['voucher_no' => 'P1', 'request_dt' => '2026-03-01', 'amount' => 100], [[$rent->id, 100]]);
        $make(['voucher_no' => 'P2', 'request_dt' => '2026-03-05', 'amount' => 50], [[null, 50]]);
        $make(['voucher_no' => 'A1', 'amount' => 200, 'approved_at' => '2026-03-12'], [[$power->id, 200]]);
        $make(['voucher_no' => 'R1', 'amount' => 30, 'rejected_at' => '2026-03-11'], [[$rent->id, 30]]);
        $posted = $make(['voucher_no' => 'S1', 'amount' => 300, 'approved_at' => '2026-03-14'], [[$rent->id, 300]]);
        $make(['voucher_no' => 'OUT', 'request_dt' => '2025-01-01', 'amount' => 999]);
        $make(['voucher_no' => 'CUR', 'currency_id' => 79, 'amount' => 888]);

        $account = ExpenseAccount::create([
            'organisation_id' => $org->id, 'name' => 'Main', 'account_type' => 'Current', 'balance' => 0, 'currency_id' => $c,
        ]);
        Expense::create([
            'organisation_id' => $org->id, 'account_id' => $account->id, 'currency_id' => $c, 'transaction_dt' => '2026-03-15',
            'amount' => 300, 'transaction_type' => 'Debit', 'expense_type_id' => $rent->id, 'expense_request_id' => $posted->id,
        ]);

        $res = $this->actingAs($user, 'api')->withHeaders(['X-Tenant-Id' => $org->uuid])
            ->getJson("/api/finance_reporting/expense_requests_report?start_date=2026-01-01&end_date=2026-12-31&currency_id={$c}");

        $res->assertStatus(200);
        $d = $res->json();
        $this->assertEquals(['pending', 'approved', 'rejected', 'posted'], array_column($d['summary'], 'status'));
        $this->assertEquals([2, 1, 1, 1], array_column($d['summary'], 'count'));
        $this->assertEquals([150, 200, 30, 300], array_column($d['summary'], 'amount'));
        $this->assertEquals(['P1', 'P2'], array_column($d['pending'], 'voucher_no'));
        $this->assertEquals($pendingOld->id, $d['pending'][0]['id']);
        $this->assertEquals(2, $d['turnaround']['approved_count']);
        $this->assertEquals('Rent', $d['by_type'][0]['expense_type_name']);
        $this->assertEquals(430, $d['by_type'][0]['requested']);
        $this->assertEquals(300, $d['by_type'][0]['posted']);
        $this->assertContains('Uncategorised', array_column($d['by_type'], 'expense_type_name'));
    }
}
