<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationAccount;
use App\Models\OrganisationRole;
use Illuminate\Support\Facades\Mail;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    // withoutEvents skips OrganisationObserver, so set what it would (it also leaves a leaked tenant behind).
    private static function orgDefaults(): array
    {
        return ['active' => 1, 'trashed' => 0, 'created' => now(), 'country_id' => 80, 'currency_id' => 80, 'uuid' => (string) \Illuminate\Support\Str::uuid(), 'slug' => 'o' . uniqid()];
    }

    private MemberAccount $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = MemberAccount::factory()->create();
        $this->admin->forceFill(['is_system_admin' => 1, 'email_2fa' => 1])->save();
    }

    private function eligibleTarget(): MemberAccount
    {
        $target = MemberAccount::factory()->create();
        $org = Organisation::withoutEvents(fn () => Organisation::factory()->create(self::orgDefaults() + ['member_account_id' => $target->id]));
        $role = OrganisationRole::create(['organisation_id' => $org->id, 'name' => 'Staff', 'admin_access' => 0, 'guard_name' => 'api', 'active' => 1]);
        OrganisationAccount::create(['organisation_id' => $org->id, 'member_account_id' => $target->id, 'organisation_role_id' => $role->id, 'active' => 1]);
        return $target;
    }

    private function fresh(): static
    {
        // One process serves every request in a test, so clear what the JWT singletons would not carry between real requests.
        $this->app['auth']->forgetGuards();
        JWTAuth::unsetToken();
        app('tymon.jwt')->unsetToken();
        JWTAuth::factory()->emptyClaims();
        return $this;
    }

    private function impersonate(MemberAccount $target)
    {
        return $this->fresh()->actingAs($this->admin, 'api')->postJson("/api/admin/impersonations/{$target->id}");
    }

    private function token(MemberAccount $target): string
    {
        return $this->impersonate($target)->assertStatus(200)->json('access_token');
    }

    private function withImpersonation(string $token)
    {
        $this->fresh();
        $this->app['auth']->forgetGuards();
        return $this->withHeader('Authorization', "Bearer {$token}");
    }

    public function testAdminGetsShortLivedTokenForTarget()
    {
        $target = $this->eligibleTarget();
        $res = $this->impersonate($target)->assertStatus(200)
            ->assertJsonStructure(['access_token', 'token_type', 'expires_in', 'impersonating' => ['id', 'name']]);
        $this->assertSame(3600, $res->json('expires_in'));

        $payload = JWTAuth::setToken($res->json('access_token'))->getPayload();
        $this->assertSame($target->id, (int) $payload->get('sub'));
        $this->assertSame($this->admin->id, $payload->get('impersonator_id'));
        $this->assertSame(3600, $payload->get('exp') - $payload->get('iat'));

        $this->withImpersonation($res->json('access_token'))->getJson('/api/auth/me')->assertStatus(200)->assertJsonPath('id', $target->id);
    }

    public function testIneligibleTargets()
    {
        $this->impersonate($this->admin)->assertStatus(422);

        $other = $this->eligibleTarget();
        $other->forceFill(['is_system_admin' => 1])->save();
        $this->impersonate($other)->assertStatus(422);

        $inactive = $this->eligibleTarget();
        $inactive->forceFill(['active' => 0])->save();
        $this->impersonate($inactive)->assertStatus(422);

        $this->impersonate(MemberAccount::factory()->create())->assertStatus(422);

        $user = MemberAccount::factory()->create();
        $this->fresh()->actingAs($user, 'api')->postJson("/api/admin/impersonations/{$other->id}")->assertStatus(403);
    }

    public function testImpersonationTokenIsBlockedFromSensitiveRoutes()
    {
        $target = $this->eligibleTarget();
        $token = $this->token($target);

        $this->withImpersonation($token)->postJson('/api/auth/refresh')->assertStatus(403);
        $this->withImpersonation($token)->postJson('/api/2fa/disable')->assertStatus(403);
        $this->withImpersonation($token)->putJson("/api/member_accounts/{$target->id}", ['timezone' => 'UTC'])->assertStatus(403);
        $this->withImpersonation($token)->getJson('/api/admin/stats')->assertStatus(403);
        $this->withImpersonation($token)->postJson("/api/admin/impersonations/{$this->admin->id}")->assertStatus(403);
    }

    public function testStartAndEndAreAudited()
    {
        $target = $this->eligibleTarget();
        $token = $this->token($target);

        $start = ActivityLog::where('event', 'impersonate_start')->where('causer_id', $this->admin->id)->latest('id')->first();
        $this->assertSame('auth', $start->log_name);
        $this->assertSame($target->id, (int) $start->subject_id);

        $this->withImpersonation($token)->postJson('/api/auth/logout')->assertStatus(200);
        $end = ActivityLog::where('event', 'impersonate_end')->where('causer_id', $this->admin->id)->latest('id')->first();
        $this->assertNotNull($end);
        $this->assertSame($target->id, (int) $end->subject_id);
    }

    public function testEndingSessionReturnsAdminTokenAndKillsImpersonationToken()
    {
        $target = $this->eligibleTarget();
        $token = $this->token($target);

        $res = $this->withImpersonation($token)->deleteJson('/api/impersonations')->assertStatus(200)
            ->assertJsonStructure(['access_token', 'token_type', 'expires_in']);

        // decode() merges into the shared payload factory, which a one-process test run never resets.
        JWTAuth::factory()->emptyClaims();
        $payload = JWTAuth::setToken($res->json('access_token'))->getPayload();
        $this->assertSame($this->admin->id, (int) $payload->get('sub'));
        $this->assertNull($payload->get('impersonator_id'));
        $this->assertGreaterThan(3600, $res->json('expires_in') - 1);

        $this->withImpersonation($res->json('access_token'))->getJson('/api/auth/me')->assertStatus(200)->assertJsonPath('id', $this->admin->id);
        $this->withImpersonation($token)->getJson('/api/notifications/unread')->assertStatus(401); // old token is blacklisted

        $end = ActivityLog::where('event', 'impersonate_end')->where('causer_id', $this->admin->id)->latest('id')->first();
        $this->assertSame($target->id, (int) $end->subject_id);
    }

    public function testEndingRequiresASupportSessionAndAStillValidAdmin()
    {
        $this->fresh()->actingAs($this->admin, 'api')->deleteJson('/api/impersonations')->assertStatus(422);

        $token = $this->token($this->eligibleTarget());
        $this->admin->forceFill(['is_system_admin' => 0])->save();
        $this->withImpersonation($token)->deleteJson('/api/impersonations')->assertStatus(403);
    }
}
