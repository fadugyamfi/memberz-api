<?php

namespace Tests\Feature\Admin;

use App\Models\MemberAccount;
use App\Models\Organisation;
use Illuminate\Support\Facades\DB;
use NunoMazer\Samehouse\Facades\Landlord;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ActivityLogSearchTest extends TestCase
{
    public function testActivitiesRouteIsGone()
    {
        $this->get('/activities')->assertStatus(404);
    }

    public function testAdminSearchSpansOrgsAndPlatformRows()
    {
        Mail::fake();
        $admin = MemberAccount::factory()->create();
        $admin->forceFill(['is_system_admin' => 1, 'email_2fa' => 1])->save();
        $a = Organisation::factory()->create(['member_account_id' => $admin->id, 'country_id' => 23]);
        $b = Organisation::factory()->create(['member_account_id' => $admin->id, 'country_id' => 23]);
        // OrganisationObserver leaves the last created org as the tenant; a real admin request has none.
        foreach (array_keys(Landlord::getTenants()->toArray()) as $col) { Landlord::removeTenant($col); }
        $tag = 'adm-' . uniqid();
        foreach ([$a->id, $b->id, null] as $org) {
            DB::table('activity_log')->insert([
                'organisation_id' => $org, 'log_name' => $tag, 'description' => 'x',
                'causer_id' => $admin->id, 'causer_type' => MemberAccount::class,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $get = fn ($q = '') => $this->actingAs($admin, 'api')->getJson("/api/admin/activity_logs/search?log_name={$tag}&limit=50{$q}");

        $r = $get()->assertStatus(200)->json('data'); fwrite(STDERR, json_encode(array_column($r, 'organisation_id'))."
"); $this->assertCount(3, $r);
        $this->assertCount(1, $get("&organisation_id={$a->id}")->json('data'));
        $only = $get('&organisation_id_isNull=1')->json('data');
        $this->assertCount(1, $only);
        $this->assertNull($only[0]['organisation_id']);

        $row = $get("&organisation_id={$a->id}&contain=organisation,causer.member")->assertStatus(200)->json('data.0');
        $this->assertSame($a->id, $row['organisation']['id']);
        $this->assertSame($admin->id, $row['causer']['id']);
    }

    public function testOrdinaryUserForbidden()
    {
        Mail::fake();
        $u = MemberAccount::factory()->create();
        $this->actingAs($u, 'api')->getJson('/api/admin/activity_logs/search')->assertStatus(403);
        $this->actingAs($u, 'api')->getJson('/api/admin/activity_logs/log_groups')->assertStatus(403);
    }
}
