<?php

namespace Tests\Feature\Admin;

use App\Models\MemberAccount;
use App\Models\OrganisationInvoice;
use Illuminate\Support\Facades\Mail;
use NunoMazer\Samehouse\Facades\Landlord;
use Tests\TestCase;

class SystemAdminAccessTest extends TestCase
{
    private function account(array $attrs = []): MemberAccount
    {
        Mail::fake();
        $a = MemberAccount::factory()->create();
        $a->forceFill($attrs)->save();
        return $a;
    }

    private function ping($user = null)
    {
        $req = $user ? $this->actingAs($user, 'api') : $this;
        return $req->postJson('/api/admin/server_logs/link');
    }

    public function testAccessMatrix()
    {
        $this->ping()->assertStatus(401);
        $this->ping($this->account())->assertStatus(403);
        $this->ping($this->account(['is_system_admin' => 1, 'email_2fa' => 0]))->assertStatus(403)->assertSee('two-factor');
        $this->ping($this->account(['is_system_admin' => 1, 'email_2fa' => 1]))->assertStatus(200);
    }

    public function testLocalEnvBypassesTwoFactorOnly()
    {
        $admin = $this->account(['is_system_admin' => 1, 'email_2fa' => 0]);
        $this->app['env'] = 'local';
        $this->ping($admin)->assertStatus(200);
        $this->ping($this->account())->assertStatus(403);
    }

    public function testFlagIsNotWritableAndShownOnMe()
    {
        $u = $this->account();
        $this->actingAs($u, 'api')->putJson("/api/member_accounts/{$u->id}", ['is_system_admin' => 1])->assertStatus(200);
        $this->assertFalse($u->fresh()->isSystemAdmin());
        $this->actingAs($u, 'api')->getJson('/api/auth/me')->assertJsonPath('is_system_admin', false);
    }

    public function testNoTenantScopingWithoutTenant()
    {
        // Earlier tests in this process may have leaked a tenant (OrganisationObserver); a real admin request has none.
        Landlord::getTenants()->keys()->each(fn ($k) => Landlord::removeTenant($k));
        // The admin group never adds a tenant, so a scoped query must see every org's rows.
        $this->assertSame(OrganisationInvoice::withoutGlobalScopes()->where('deleted', 0)->count(), OrganisationInvoice::count());
    }

    public function testCommandGrantsAndRevokes()
    {
        $u = $this->account();
        $this->artisan('memberz:system-admin', ['username' => $u->username])->assertExitCode(0);
        $this->assertTrue($u->fresh()->isSystemAdmin());
        $this->artisan('memberz:system-admin', ['username' => $u->username, '--revoke' => true])->assertExitCode(0);
        $this->assertFalse($u->fresh()->isSystemAdmin());
        $this->artisan('memberz:system-admin', ['username' => 'nobody-xyz'])->assertExitCode(1);
    }
}
