<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationAccount;
use App\Models\OrganisationInvoice;
use App\Models\OrganisationSubscription;
use App\Models\OrganisationRole;
use App\Models\SubscriptionType;
use App\Models\TransactionType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use NunoMazer\Samehouse\Facades\Landlord;
use Tests\TestCase;

class AdminApiTest extends TestCase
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

    private function org(array $attrs = []): Organisation
    {
        // withoutEvents: OrganisationObserver would leave the new org as the active tenant, which a real admin request never has.
        $org = Organisation::withoutEvents(fn () => Organisation::factory()->create($attrs + self::orgDefaults() + ['member_account_id' => $this->admin->id]));
        return $org;
    }

    private function as($user = null)
    {
        $this->app['auth']->forgetGuards();
        return $this->actingAs($user ?? $this->admin, 'api');
    }

    public function testEveryAdminEndpointIsForbiddenForOrdinaryUsers()
    {
        $user = MemberAccount::factory()->create();
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/admin/'));
        $this->assertGreaterThan(15, $routes->count());

        foreach ($routes as $r) {
            $uri = preg_replace('/\{[^}]+\}/', '1', $r->uri());
            $this->as($user)->json($r->methods()[0], '/' . $uri)->assertStatus(403);
        }
    }

    public function testStatsShape()
    {
        $this->as()->getJson('/api/admin/stats')->assertStatus(200)
            ->assertJsonStructure(['members', 'member_accounts', 'organisations' => ['active', 'inactive'], 'subscriptions_by_plan', 'sms', 'invoices', 'new_last_30_days']);
    }

    public function testInactiveOrgsListedOnlyInAdminAndActivationDoesNotCascade()
    {
        $org = $this->org(['active' => 1]);
        $role = OrganisationRole::create(['organisation_id' => $org->id, 'name' => 'Staff', 'admin_access' => 0, 'guard_name' => 'api', 'active' => 1]);
        $seat = OrganisationAccount::create(['organisation_id' => $org->id, 'member_account_id' => $this->admin->id, 'organisation_role_id' => $role->id, 'active' => 0]);

        $this->as()->postJson("/api/admin/organisations/{$org->id}/activation", ['active' => false])->assertStatus(200);
        $this->assertSame(0, (int) DB::table('organisations')->where('id', $org->id)->value('active'));

        $ids = array_column($this->as()->getJson('/api/admin/organisations?active=0&limit=100')->json('data'), 'id');
        $this->assertContains($org->id, $ids);
        $this->assertNull(Organisation::find($org->id), 'ordinary scoped query must not see an inactive org');

        $this->as()->postJson("/api/admin/organisations/{$org->id}/activation", ['active' => true])->assertStatus(200);
        $this->assertSame(1, (int) DB::table('organisations')->where('id', $org->id)->value('active'));
        $this->assertSame(0, (int) DB::table('organisation_accounts')->where('id', $seat->id)->value('active'));
    }

    public function testMutationsAreAudited()
    {
        $org = $this->org();
        $before = ActivityLog::where('log_name', 'system_admin')->where('causer_id', $this->admin->id)->count();
        $this->as()->putJson("/api/admin/organisations/{$org->id}", ['name' => 'Renamed Org'])->assertStatus(200);
        $this->assertSame($before + 1, ActivityLog::where('log_name', 'system_admin')->where('causer_id', $this->admin->id)->count());
    }

    public function testMemberAccountUpdateIgnoresProtectedFields()
    {
        $target = MemberAccount::factory()->create();
        $hash = $target->fresh()->password;

        $this->as()->putJson("/api/admin/member_accounts/{$target->id}", ['password' => 'x12345678', 'is_system_admin' => 1, 'timezone' => 'Africa/Accra'])->assertStatus(200);

        $target->refresh();
        $this->assertSame($hash, $target->password);
        $this->assertFalse($target->isSystemAdmin());
        $this->assertSame('Africa/Accra', $target->timezone);

        $this->as()->deleteJson("/api/admin/member_accounts/{$this->admin->id}")->assertStatus(422);
    }

    private function invoice(float $total = 100): OrganisationInvoice
    {
        $org = $this->org();
        return OrganisationInvoice::create([
            'organisation_id' => $org->id,
            'transaction_type_id' => TransactionType::first()->id,
            'currency_id' => 1,
            'paid' => 0,
            'total_due' => $total,
            'member_account_id' => $this->admin->id,
            'due_date' => now()->addDays(7)->format('Y-m-d'),
        ]);
    }

    public function testPartPaymentsThenPaidAndCancelRules()
    {
        $invoice = $this->invoice(100);
        $pt = DB::table('payment_types')->value('id');
        $pay = fn ($amount) => $this->as()->postJson("/api/admin/invoices/{$invoice->id}/payments", [
            'payment_type_id' => $pt, 'amount' => $amount, 'payment_date' => now()->toDateString(), 'payee_name' => 'Ama',
        ]);

        $pay(40)->assertStatus(200);
        $this->assertSame(0, (int) DB::table('organisation_invoices')->where('id', $invoice->id)->value('paid'));
        $pay(60)->assertStatus(200);
        $this->assertSame(1, (int) DB::table('organisation_invoices')->where('id', $invoice->id)->value('paid'));

        $pay(10)->assertStatus(422);
        $this->as()->deleteJson("/api/admin/invoices/{$invoice->id}")->assertStatus(422);

        $unpaid = $this->invoice(50);
        $this->as()->deleteJson("/api/admin/invoices/{$unpaid->id}")->assertStatus(200);
        $this->assertSame(1, (int) DB::table('organisation_invoices')->where('id', $unpaid->id)->value('deleted'));
    }

    public function testPlanChangeCreatesPaidZeroInvoiceAndNewCurrentSubscription()
    {
        $org = $this->org();
        $types = SubscriptionType::orderBy('id')->take(2)->get();
        $this->assertCount(2, $types);

        foreach ($types as $t) {
            $this->as()->postJson("/api/admin/organisations/{$org->id}/subscription", ['subscription_type_id' => $t->id])->assertStatus(200);
        }

        $subs = OrganisationSubscription::withoutGlobalScopes()->where('organisation_id', $org->id)->orderByDesc('id')->get();
        $this->assertSame(1, $subs->where('current', 1)->count());
        $this->assertSame($types[1]->id, $subs->first()->subscription_type_id);
        $invoice = OrganisationInvoice::find($subs->first()->organisation_invoice_id);
        $this->assertTrue($invoice->isPaid());
        $this->assertEquals(0, $invoice->total_due);
    }
}
