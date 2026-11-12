<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\MemberAccount;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServerLogsTest extends TestCase
{
    private function admin(): MemberAccount
    {
        Mail::fake();
        $a = MemberAccount::factory()->create();
        $a->forceFill(['is_system_admin' => 1, 'email_2fa' => 1])->save();
        return $a;
    }

    private function link(MemberAccount $admin): string
    {
        return $this->actingAs($admin, 'api')->postJson('/api/admin/server_logs/link')->assertStatus(200)->json('url');
    }

    public function testNoSessionOrNonAdminSessionIsForbidden()
    {
        $this->get('/logs')->assertStatus(403);
        Mail::fake();
        $plain = MemberAccount::factory()->create();
        $this->withSession(['system_admin_id' => $plain->id])->get('/logs')->assertStatus(403);
    }

    public function testLinkIsSingleUseAndOpensLogs()
    {
        $admin = $this->admin();
        $url = $this->link($admin);
        $before = ActivityLog::where('event', 'server_logs.opened')->count();

        $this->get($url)->assertRedirect('/logs');
        $this->get('/logs')->assertStatus(200);
        $this->assertSame($before + 1, ActivityLog::where('event', 'server_logs.opened')->count());
        $this->assertSame('system_admin', ActivityLog::where('event', 'server_logs.opened')->latest('id')->first()->log_name);

        $this->flushSession();
        $this->get($url)->assertStatus(403);
    }

    public function testTamperedOrExpiredLinkIsForbidden()
    {
        $admin = $this->admin();
        $url = $this->link($admin);
        $other = MemberAccount::factory()->create();
        $this->get(str_replace("/login/{$admin->id}", "/login/{$other->id}", $url))->assertStatus(403);

        $this->travel(6)->minutes();
        $this->get($url)->assertStatus(403);
    }

    public function testDeleteIsBlockedAndRevokeEndsSession()
    {
        $admin = $this->admin();
        $this->get($this->link($admin));
        $this->get('/logs?delall=true')->assertStatus(403);
        $this->get('/logs?del=x')->assertStatus(403);

        $admin->forceFill(['is_system_admin' => 0])->save();
        $this->get('/logs')->assertStatus(403);
    }
}
