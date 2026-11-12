<?php

namespace Tests\Feature;

use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationAccount;
use App\Models\OrganisationRole;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    private function user(): MemberAccount
    {
        Mail::fake();
        return MemberAccount::factory()->create();
    }

    public function testCannotUpdateOrDeleteAnotherAccount()
    {
        $a = $this->user();
        $b = $this->user();
        $hash = $b->fresh()->password;

        $this->actingAs($a, 'api')->putJson("/api/member_accounts/{$b->id}", ['password' => 'hacked123', 'username' => 'x'])->assertStatus(403);
        $this->actingAs($a, 'api')->deleteJson("/api/member_accounts/{$b->id}")->assertStatus(403);

        $b->refresh();
        $this->assertSame($hash, $b->password);
        $this->assertNotSame('x', $b->username);
    }

    public function testOwnAccountUpdateWorksButProtectedFieldsIgnored()
    {
        $a = $this->user();
        $before = $a->fresh()->only(['account_type', 'pass_salt']);

        $this->actingAs($a, 'api')->putJson("/api/member_accounts/{$a->id}", [
            'timezone' => 'Africa/Accra', 'password' => 'NewPass#12345',
            'account_type' => 'support', 'pass_salt' => 'zzz', 'is_system_admin' => 1,
        ])->assertStatus(200);

        $a->refresh();
        $this->assertSame('Africa/Accra', $a->timezone);
        $this->assertTrue(Hash::check('NewPass#12345', $a->password));
        $this->assertSame($before, $a->only(['account_type', 'pass_salt']));
        $this->assertFalse($a->isSystemAdmin());
    }

    public function testOrganisationUpdateNeedsOrgAdmin()
    {
        $owner = $this->user();
        $stranger = $this->user();
        $org = Organisation::factory()->create(['member_account_id' => $owner->id, 'country_id' => 23]);

        $valid = ['organisation_type_id' => $org->organisation_type_id, 'name' => 'Pwned', 'email' => 'a@b.co', 'phone' => '0200000000', 'country_id' => 1];
        $this->actingAs($stranger, 'api')->putJson("/api/organisations/{$org->id}", $valid)->assertStatus(403);
        $this->actingAs($stranger, 'api')->deleteJson("/api/organisations/{$org->id}")->assertStatus(403);
        $this->assertNotSame('Pwned', $org->fresh()->name);

        // an admin_access org account passes the check (only 403 matters here)
        $role = OrganisationRole::create(['organisation_id' => $org->id, 'name' => 'Admin', 'admin_access' => 1, 'guard_name' => 'api', 'active' => 1]);
        OrganisationAccount::create(['organisation_id' => $org->id, 'member_account_id' => $stranger->id, 'organisation_role_id' => $role->id, 'active' => 1]);
        $this->assertNotSame(403, $this->actingAs($stranger, 'api')->putJson("/api/organisations/{$org->id}", $valid)->status());
        $this->assertNotSame(403, $this->actingAs($owner, 'api')->putJson("/api/organisations/{$org->id}", $valid)->status());
    }

    public function testReferenceDataReadOpenWriteAdminOnly()
    {
        $u = $this->user();
        $this->actingAs($u, 'api')->getJson('/api/subscription_types')->assertStatus(200);
        $this->actingAs($u, 'api')->putJson('/api/subscription_types/1', ['price' => 0])->assertStatus(403);
        $this->actingAs($u, 'api')->postJson('/api/banks', ['name' => 'x'])->assertStatus(403);
    }
}
