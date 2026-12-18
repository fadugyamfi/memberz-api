<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\ContributionReceipt;
use App\Models\ContributionType;
use App\Models\Expenditure\Expense;
use App\Models\Expenditure\ExpenseAccount;
use App\Models\Expenditure\ExpenseType;
use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationMember;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class IncomeAndExpenditureReportTest extends TestCase
{
    public function testMonthlyReportGroupsByMonthAndExcludesNonExpenditure()
    {
        Mail::fake();

        $user = MemberAccount::factory()->create();
        $organisation = Organisation::factory()->create([
            'name' => 'I&E Test Org',
            'member_account_id' => $user->id,
        ]);
        $membership = OrganisationMember::factory()->recycle(collect([$organisation, $user->member]))->create();
        $type = ContributionType::factory()->recycle($organisation)->create(['name' => 'Tithe']);

        $year = 2025;
        $currencyId = 80;

        foreach ([[1, 100], [3, 250]] as [$month, $amount]) {
            // income is bucketed by receipt date, so each contribution gets a receipt dated in its month
            $receipt = ContributionReceipt::factory()->recycle($organisation)->create([
                'receipt_dt' => sprintf('%d-%02d-15', $year, $month),
                'organisation_account_id' => $organisation->organisationAccounts()->first()?->id,
            ]);
            Contribution::factory()->recycle(collect([$organisation, $receipt, $membership, $type]))->create([
                'year' => $year, 'month' => $month, 'amount' => $amount, 'currency_id' => $currencyId,
            ]);
        }

        $expenseType = ExpenseType::create(['organisation_id' => $organisation->id, 'name' => 'Rent']);
        $account = ExpenseAccount::create([
            'organisation_id' => $organisation->id, 'name' => 'Main', 'account_type' => 'Other',
            'balance' => 0, 'currency_id' => $currencyId,
        ]);

        $base = [
            'organisation_id' => $organisation->id, 'account_id' => $account->id,
            'currency_id' => $currencyId, 'transaction_dt' => "{$year}-03-10", 'amount' => 40,
        ];
        Expense::create($base + ['transaction_type' => 'Debit', 'expense_type_id' => $expenseType->id]);
        Expense::create($base + ['transaction_type' => 'Credit', 'expense_type_id' => $expenseType->id]);
        Expense::create($base + ['transaction_type' => 'Debit', 'expense_type_id' => null]);

        $headers = ['X-Tenant-Id' => $organisation->uuid];
        $url = "/api/finance_reporting/income_and_expenditure_report?group_by=month&year={$year}&currency_id={$currencyId}";

        $response = $this->actingAs($user, 'api')->withHeaders($headers)->getJson($url);

        $response->assertStatus(200)->assertJsonPath('group_by', 'month');
        $data = $response->json();

        $this->assertEquals(range(1, 12), array_map('intval', array_keys($data['income'])));
        $this->assertEquals(range(1, 12), array_map('intval', array_keys($data['expenses'])));
        $this->assertEquals(100, $data['income']['1'][0]['amount']);
        $this->assertEquals(250, $data['income']['3'][0]['amount']);
        $this->assertCount(1, $data['expenses']['3']);
        $this->assertEquals(40, $data['expenses']['3'][0]['amount']);

        $this->actingAs($user, 'api')->withHeaders($headers)
            ->getJson($url . '&month=3')->assertJsonCount(1, 'income')->assertJsonCount(1, 'expenses');

        $this->actingAs($user, 'api')->withHeaders($headers)
            ->getJson('/api/finance_reporting/income_and_expenditure_report')->assertStatus(422);
    }
}
