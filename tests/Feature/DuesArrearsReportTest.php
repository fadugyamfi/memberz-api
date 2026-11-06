<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\ContributionReceipt;
use App\Models\ContributionType;
use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationMember;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DuesArrearsReportTest extends TestCase
{
    public function testArrearsAreComputedPerMemberAndNonFixedTypeIsRejected()
    {
        Mail::fake();
        $user = MemberAccount::factory()->create();
        $org = Organisation::factory()->create(['name' => 'Dues Org', 'member_account_id' => $user->id]);
        $c = 80;
        $year = 2025;
        $type = ContributionType::factory()->recycle($org)->create([
            'name' => 'Dues', 'fix_amount_per_period' => true, 'fixed_amount' => 50, 'period' => 'Monthly', 'currency_id' => $c,
        ]);
        $receipt = ContributionReceipt::factory()->recycle($org)->create([
            'organisation_account_id' => $org->organisationAccounts()->first()?->id,
        ]);

        $mk = fn (array $attrs = []) => OrganisationMember::factory()->recycle($org)->create($attrs + ['approved' => 1, 'active' => 1]);
        $full = $mk();
        $part = $mk();
        $joiner = $mk(['membership_start_dt' => "{$year}-07-01 00:00:00"]);

        foreach ([[$full, 600], [$part, 200]] as [$m, $amt]) {
            Contribution::factory()->recycle(collect([$org, $receipt, $m, $type]))->create([
                'year' => $year, 'month' => 1, 'amount' => $amt, 'currency_id' => $c,
            ]);
        }

        $headers = ['X-Tenant-Id' => $org->uuid];
        $res = $this->actingAs($user, 'api')->withHeaders($headers)
            ->getJson("/api/finance_reporting/dues_arrears?contribution_type_id={$type->id}&year={$year}");
        $res->assertStatus(200);
        $rows = collect($res->json('rows'))->keyBy('organisation_member_id');

        $this->assertEquals(0, $rows[$full->id]['outstanding']);
        $this->assertEquals(12, $rows[$full->id]['periods_paid']);
        $this->assertEquals(400, $rows[$part->id]['outstanding']);
        $this->assertEquals(6, $rows[$joiner->id]['periods_due']);
        $this->assertEquals(300, $rows[$joiner->id]['outstanding']);

        $flat = ContributionType::factory()->recycle($org)->create(['name' => 'Flat', 'fix_amount_per_period' => false]);
        $this->actingAs($user, 'api')->withHeaders($headers)
            ->getJson("/api/finance_reporting/dues_arrears?contribution_type_id={$flat->id}&year={$year}")
            ->assertStatus(422);
    }
}
