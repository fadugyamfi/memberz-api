<?php

namespace Tests\Feature;

use App\Models\Expenditure\Expense;
use App\Models\Expenditure\ExpenseAccount;
use App\Models\Expenditure\ExpenseType;
use App\Models\MemberAccount;
use App\Models\Organisation;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ExpenseLedgerReportTest extends TestCase
{
    public function testLedgerReturnsOnlyInRangeTypedDebitsAndFilters()
    {
        Mail::fake();
        $user = MemberAccount::factory()->create();
        $org = Organisation::factory()->create(['name' => 'EL Org', 'member_account_id' => $user->id]);
        $c = 80;
        $rent = ExpenseType::create(['organisation_id' => $org->id, 'name' => 'Rent']);
        $power = ExpenseType::create(['organisation_id' => $org->id, 'name' => 'Power']);
        $acc = fn ($n) => ExpenseAccount::create([
            'organisation_id' => $org->id, 'name' => $n, 'account_type' => 'Current', 'balance' => 0, 'currency_id' => $c,
        ]);
        $a1 = $acc('A1');
        $a2 = $acc('A2');

        $mk = fn ($acct, $type, $dt, $typeId, $amt) => Expense::create([
            'organisation_id' => $org->id, 'account_id' => $acct->id, 'currency_id' => $c, 'transaction_dt' => $dt,
            'amount' => $amt, 'transaction_type' => $type, 'expense_type_id' => $typeId,
        ]);
        $in = $mk($a1, 'Debit', '2026-03-10', $rent->id, 40);
        $mk($a1, 'Credit', '2026-03-11', $rent->id, 500);
        $mk($a1, 'Debit', '2026-03-12', null, 70);
        $mk($a1, 'Debit', '2026-05-10', $rent->id, 90);
        $other = $mk($a2, 'Debit', '2026-03-15', $power->id, 25);

        $url = "/api/finance_reporting/expense_ledger?start_date=2026-03-01&end_date=2026-03-31&currency_id={$c}";
        $get = fn ($extra = '') => $this->actingAs($user, 'api')->withHeaders(['X-Tenant-Id' => $org->uuid])->getJson($url . $extra);

        $all = $get()->assertStatus(200)->json();
        $this->assertEqualsCanonicalizing([$in->id, $other->id], array_column($all, 'id'));

        $byType = $get("&expense_type_id={$power->id}")->json();
        $this->assertEquals([$other->id], array_column($byType, 'id'));

        $byAccount = $get("&account_id={$a1->id}")->json();
        $this->assertEquals([$in->id], array_column($byAccount, 'id'));
        $this->assertEquals(40, $byAccount[0]['amount']);
        $this->assertEquals('Rent', $byAccount[0]['expense_type_name']);
    }
}
