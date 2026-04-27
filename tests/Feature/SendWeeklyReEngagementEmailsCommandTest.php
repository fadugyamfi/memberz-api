<?php

namespace Tests\Feature;

use App\Mail\WeeklyReEngagementDigest;
use App\Models\Member;
use App\Models\MemberAccount;
use App\Models\Organisation;
use App\Models\OrganisationMember;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendWeeklyReEngagementEmailsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('organisation_types')->insert([
            'id' => 1,
            'name' => 'Test Type',
            'organisation_count' => 0,
        ]);

        Mail::fake();
    }

    public function test_it_queues_email_for_eligible_inactive_user(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-04-21 09:00:00'));

        $account = MemberAccount::withoutEvents(function () {
            return MemberAccount::factory()->create([
                'username' => 'eligible@example.com',
                'active' => 1,
            ]);
        });

        $organisation = Organisation::withoutEvents(function () {
            return Organisation::factory()->create([
                'name' => 'Alpha Org',
                'country_id' => null,
                'active' => 1,
                'trashed' => 0,
            ]);
        });

        OrganisationMember::factory()->create([
            'organisation_id' => $organisation->id,
            'member_id' => $account->member_id,
            'organisation_member_category_id' => null,
            'active' => 1,
            'approved' => 1,
        ]);

        $this->insertActivity([
            'causer_id' => $account->id,
            'causer_type' => MemberAccount::class,
            'log_name' => 'auth',
            'event' => 'login',
            'description' => 'User login by John Doe successful',
            'created_at' => now()->subMonths(2),
        ]);

        $this->insertRecentOrganisationStats($organisation->id);

        $this->artisan('engagement:send-weekly-reengagement')->assertExitCode(0);

        Mail::assertQueued(WeeklyReEngagementDigest::class, function (WeeklyReEngagementDigest $mail) use ($account) {
            return $mail->hasTo($account->username)
                && ($mail->payload['totals']['organisations'] ?? 0) === 1
                && ($mail->payload['totals']['new_members'] ?? 0) > 0;
        });

        Carbon::setTestNow();
    }

    public function test_it_does_not_queue_for_recently_active_user(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-04-21 09:00:00'));

        $account = MemberAccount::withoutEvents(function () {
            return MemberAccount::factory()->create([
                'username' => 'active@example.com',
                'active' => 1,
            ]);
        });

        $organisation = Organisation::withoutEvents(function () {
            return Organisation::factory()->create([
                'country_id' => null,
                'active' => 1,
                'trashed' => 0,
            ]);
        });

        OrganisationMember::factory()->create([
            'organisation_id' => $organisation->id,
            'member_id' => $account->member_id,
            'organisation_member_category_id' => null,
            'active' => 1,
            'approved' => 1,
        ]);

        $this->insertActivity([
            'causer_id' => $account->id,
            'causer_type' => MemberAccount::class,
            'log_name' => 'auth',
            'event' => 'login',
            'description' => 'User login by Jane Doe successful',
            'created_at' => now()->subMonths(1),
        ]);

        $this->insertActivity([
            'causer_id' => $account->id,
            'causer_type' => MemberAccount::class,
            'log_name' => 'memberships',
            'event' => 'updated',
            'description' => 'Updated member profile',
            'created_at' => now()->subDays(3),
        ]);

        $this->artisan('engagement:send-weekly-reengagement')->assertExitCode(0);

        Mail::assertNotQueued(WeeklyReEngagementDigest::class);

        Carbon::setTestNow();
    }

    protected function insertRecentOrganisationStats(int $organisationId): void
    {
        $newMember = Member::factory()->create();

        OrganisationMember::factory()->create([
            'organisation_id' => $organisationId,
            'member_id' => $newMember->id,
            'organisation_member_category_id' => null,
            'active' => 1,
            'approved' => 1,
            'created' => now()->subDays(5),
        ]);

        DB::table('module_member_contributions')->insert([
            'organisation_id' => $organisationId,
            'organisation_member_id' => null,
            'module_contribution_type_id' => null,
            'module_contribution_receipt_id' => null,
            'description' => 'Test contribution',
            'week' => null,
            'month' => null,
            'year' => null,
            'module_contribution_payment_type_id' => 1,
            'cheque_status' => null,
            'cheque_number' => null,
            'bank_id' => null,
            'amount' => 120.5,
            'currency_id' => 80,
            'organisation_file_import_id' => null,
            'created' => now()->subDays(4),
            'modified' => now()->subDays(4),
            'active' => 1,
        ]);

        DB::table('organisation_events')->insert([
            'organisation_id' => $organisationId,
            'organisation_calendar_id' => null,
            'event_name' => 'Town Hall',
            'slug' => 'town-hall-' . uniqid(),
            'short_description' => null,
            'long_description' => null,
            'photo' => null,
            'photo_thumb' => null,
            'start_dt' => now()->subDays(2),
            'end_dt' => now()->subDays(2),
            'all_day' => 0,
            'venue' => null,
            'gps_location' => null,
            'cost' => '0.00',
            'currency_id' => null,
            'registration_enabled' => 0,
            'capacity' => 0,
            'attendee_self_reporting' => 0,
            'require_session_code' => 0,
            'organisation_event_attendee_count' => 0,
            'organisation_event_interested_count' => 0,
            'created' => now()->subDays(3),
            'modified' => now()->subDays(3),
            'active' => 1,
        ]);
    }

    protected function insertActivity(array $overrides): void
    {
        DB::table('activity_log')->insert(array_merge([
            'log_name' => 'default',
            'description' => 'activity',
            'subject_type' => MemberAccount::class,
            'subject_id' => null,
            'event' => null,
            'causer_type' => MemberAccount::class,
            'causer_id' => null,
            'properties' => json_encode([]),
            'batch_uuid' => null,
            'ip_address' => null,
            'user_agent' => null,
            'organisation_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
