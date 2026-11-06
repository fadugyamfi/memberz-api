<?php

namespace Tests\Feature;

use App\Models\Expenditure\Expense;
use App\Models\Expenditure\ExpenseAccount;
use App\Models\MemberAccount;
use App\Models\Organisation;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccountStatementReportTest extends TestCase
{
    public function testStatementOpeningRunningAndClosingBalances()
    {
        Mail::fake();
        $user = MemberAccount::factory()->create();
        $org = Organisation::factory()->create(['name' => 'AS Org', 'member_account_id' => $user->id]);
        $c = 80;
        $account = ExpenseAccount::create([
            'organisation_id' => $org->id, 'name' => 'Main', 'account_type' => 'Current', 'balance' => 0, 'currency_id' => $c,
        ]);

        foreach ([['Credit', '2026-02-15', 1000], ['Debit', '2026-03-10', 200], ['Credit', '2026-03-20', 50], ['Debit', '2026-04-05', 30]] as [$t, $dt, $amt]) {
            Expense::create([
                'organisation_id' => $org->id, 'account_id' => $account->id, 'currency_id' => $c,
                'transaction_dt' => $dt, 'amount' => $amt, 'transaction_type' => $t,
            ]);
        }

        $url = "/api/finance_reporting/account_statement?account_id={$account->id}&start_date=2026-03-01&end_date=2026-03-31";
        $res = $this->actingAs($user, 'api')->withHeaders(['X-Tenant-Id' => $org->uuid])->getJson($url);

        $res->assertStatus(200);
        $d = $res->json();
        $this->assertEquals(1000, $d['opening_balance']);
        $this->assertEquals(50, $d['total_credits']);
        $this->assertEquals(200, $d['total_debits']);
        $this->assertEquals(850, $d['closing_balance']);
        $this->assertEquals([800, 850], array_column($d['transactions'], 'running_balance'));

        // another tenant cannot see this account
        $otherUser = MemberAccount::factory()->create();
        $otherOrg = Organisation::factory()->create(['name' => 'Other Org', 'member_account_id' => $otherUser->id]);
        $this->actingAs($otherUser, 'api')->withHeaders(['X-Tenant-Id' => $otherOrg->uuid])
            ->getJson($url)->assertStatus(404);
    }
}
