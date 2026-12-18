<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\MemberAccount;
use App\Models\Organisation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ActivityLogTenancyTest extends TestCase
{
    private function seed2(): array
    {
        Mail::fake();
        $user = MemberAccount::factory()->create();
        $a = Organisation::factory()->create(['name' => 'Org A', 'member_account_id' => $user->id]);
        $b = Organisation::factory()->create(['name' => 'Org B', 'member_account_id' => MemberAccount::factory()->create()->id]);
        foreach ([[$a, 'group_a'], [$b, 'group_b']] as [$org, $name]) {
            DB::table('activity_log')->insert([
                'organisation_id' => $org->id, 'log_name' => $name, 'description' => "row of {$org->name}",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        // creating organisations leaves the last one (B) as the active tenant, which hides the user's account on A
        // from MultiTenant's membership check; point it back at A, the tenant these requests target
        \NunoMazer\Samehouse\Facades\Landlord::addTenant($a);

        return [$user, $a, $b];
    }

    public function testSearchReturnsOnlyActiveTenantRows()
    {
        [$user, $a] = $this->seed2();
        $res = $this->actingAs($user, 'api')->withHeaders(['X-Tenant-Id' => $a->uuid])->getJson('/api/activity_logs/search');
        $res->assertStatus(200);
        $descriptions = array_column($res->json('data'), 'description');
        $this->assertContains('row of Org A', $descriptions);
        $this->assertNotContains('row of Org B', $descriptions);
    }

    public function testLogGroupsAreScoped()
    {
        [$user, $a] = $this->seed2();
        $res = $this->actingAs($user, 'api')->withHeaders(['X-Tenant-Id' => $a->uuid])->getJson('/api/activity_logs/log_groups');
        $res->assertStatus(200);
        $names = array_column($res->json(), 'log_name');
        $this->assertContains('group_a', $names);
        $this->assertNotContains('group_b', $names);
    }

    public function testMissingTenantHeaderIsForbidden()
    {
        [$user] = $this->seed2();
        $this->actingAs($user, 'api')->getJson('/api/activity_logs/search')->assertStatus(403);
    }
}
