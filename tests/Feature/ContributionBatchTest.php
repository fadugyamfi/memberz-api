<?php

namespace Tests\Feature;

use App\Models\Contribution;
use App\Models\ContributionReceipt;
use App\Models\ContributionReceiptSetting;
use App\Models\ContributionType;
use App\Models\MemberAccount;
use App\Models\Organisation;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * POST /api/contributions/batch: many contributions, one receipt, all-or-nothing.
 */
class ContributionBatchTest extends TestCase
{
    private MemberAccount $user;
    private Organisation $org;
    private ContributionType $tithe;
    private ContributionType $offering;
    private ContributionReceiptSetting $settings;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->user = MemberAccount::factory()->create();
        $this->org = Organisation::factory()->create(['name' => 'Batch Org', 'member_account_id' => $this->user->id]);
        $this->tithe = ContributionType::factory()->recycle($this->org)->create(['name' => 'Tithe', 'member_required' => 'Not Required']);
        $this->offering = ContributionType::factory()->recycle($this->org)->create(['name' => 'Offering', 'member_required' => 'Not Required']);

        \Landlord::addTenant($this->org);
        \Landlord::applyTenantScopesToDeferredModels();

        $this->settings = ContributionReceiptSetting::first();
    }

    private function line(ContributionType $type, float $amount, array $extra = []): array
    {
        return array_merge([
            'module_contribution_type_id' => $type->id,
            'module_contribution_payment_type_id' => 1,
            'currency_id' => 80,
            'amount' => $amount,
            'week' => 2, 'month' => 12, 'year' => 2026,
        ], $extra);
    }

    private function postBatch(array $payload)
    {
        return $this->actingAs($this->user, 'api')
            ->withHeaders(['X-Tenant-Id' => $this->org->uuid])
            ->postJson('/api/contributions/batch', array_merge([
                'organisation_id' => $this->org->id,
                'receipt_dt' => '2026-12-14',
                'receipt_no' => 'B-100',
                'send_sms' => false,
            ], $payload));
    }

    private function assertValidationMessage($response, string $fragment): void
    {
        $response->assertStatus(422);
        $this->assertStringContainsString($fragment, implode(' ', $response->json('message')));
    }

    private function receiptCount(): int
    {
        return ContributionReceipt::where('organisation_id', $this->org->id)->count();
    }

    public function testAutoModeCreatesOneReceiptAndAdvancesCounterOnce()
    {
        $this->settings->update(['receipt_mode' => 'auto', 'receipt_counter' => 10]);

        $response = $this->postBatch([
            'counted_by' => 'J. Mensah, A. Owusu',
            'contributions' => [
                $this->line($this->tithe, 100),
                $this->line($this->offering, 50),
                $this->line($this->offering, 25),
            ],
        ]);

        $response->assertStatus(201)->assertJsonCount(3, 'data');
        $this->assertSame(1, $this->receiptCount());
        $this->assertSame(11, $this->settings->fresh()->receipt_counter);

        $receipt = ContributionReceipt::where('organisation_id', $this->org->id)->first();
        $this->assertSame('J. Mensah, A. Owusu', $receipt->counted_by);
        $this->assertSame(3, Contribution::where('module_contribution_receipt_id', $receipt->id)->count());
        $response->assertJsonPath('data.0.counted_by', 'J. Mensah, A. Owusu');
        $response->assertJsonPath('data.0.receipt_id', $receipt->id);
    }

    public function testAutoModeAppliesPrefixAndPostfix()
    {
        $this->settings->update(['receipt_mode' => 'auto', 'receipt_counter' => 7, 'receipt_prefix' => 'R-', 'receipt_postfix' => '/26']);

        $this->postBatch(['contributions' => [$this->line($this->tithe, 10)]])->assertStatus(201);

        $this->assertSame('R-7/26', ContributionReceipt::where('organisation_id', $this->org->id)->first()->receipt_no);
    }

    public function testManualModeUsesTheGivenReceiptNumber()
    {
        $this->settings->update(['receipt_mode' => 'manual']);

        $this->postBatch(['contributions' => [$this->line($this->tithe, 10), $this->line($this->offering, 20)]])
            ->assertStatus(201);

        $this->assertSame(1, $this->receiptCount());
        $this->assertSame('B-100', ContributionReceipt::where('organisation_id', $this->org->id)->first()->receipt_no);
    }

    public function testManualModeRequiresReceiptNumber()
    {
        $this->settings->update(['receipt_mode' => 'manual']);

        $this->assertValidationMessage(
            $this->postBatch(['receipt_no' => null, 'contributions' => [$this->line($this->tithe, 10)]]),
            'receipt no'
        );
    }

    public function testInvalidLineSavesNothingAndKeepsTheCounter()
    {
        $this->settings->update(['receipt_mode' => 'auto', 'receipt_counter' => 10]);

        $this->postBatch([
            'contributions' => [$this->line($this->tithe, 100), $this->line($this->offering, 50, ['currency_id' => 999999])],
        ])->assertStatus(422);

        $this->assertSame(0, $this->receiptCount());
        $this->assertSame(10, $this->settings->fresh()->receipt_counter);
    }

    public function testFailureWhileSavingRollsBackReceiptAndEarlierLines()
    {
        $this->settings->update(['receipt_mode' => 'auto', 'receipt_counter' => 10]);

        // Passes validation, then fails at insert time (week column is numeric)
        $this->postBatch([
            'contributions' => [$this->line($this->tithe, 100), $this->line($this->offering, 50, ['amount' => 1e30])],
        ])->assertStatus(500);

        $this->assertSame(0, $this->receiptCount());
        $this->assertSame(0, Contribution::where('organisation_id', $this->org->id)->count());
        $this->assertSame(10, $this->settings->fresh()->receipt_counter);
    }

    public function testCountedByRequiredOnlyWhenSettingIsOn()
    {
        $payload = ['contributions' => [$this->line($this->tithe, 10)]];

        $this->settings->update(['require_counted_by' => false]);
        $this->postBatch($payload)->assertStatus(201);

        $this->settings->update(['require_counted_by' => true, 'receipt_mode' => 'auto']);
        $this->assertValidationMessage($this->postBatch($payload), 'counted by');
        $this->postBatch($payload + ['counted_by' => 'A. Owusu'])->assertStatus(201);
    }

    public function testMixedPaymentMethodsInOneBatch()
    {
        $this->postBatch([
            'counted_by' => 'A. Owusu',
            'contributions' => [
                $this->line($this->tithe, 100),
                $this->line($this->offering, 200, ['module_contribution_payment_type_id' => 2, 'cheque_number' => '001010', 'cheque_status' => 'Not Cleared']),
            ],
        ])->assertStatus(201)->assertJsonPath('data.1.cheque_number', '001010');

        $this->assertSame(1, $this->receiptCount());
    }

    public function testSettingsCanBeSavedWhenRequireCountedByIsNull()
    {
        // The settings form sends null for a flag the organisation has never set
        $this->actingAs($this->user, 'api')
            ->withHeaders(['X-Tenant-Id' => $this->org->uuid])
            ->putJson("/api/contribution_receipt_settings/{$this->settings->id}", [
                'organisation_id' => $this->org->id,
                'receipt_mode' => 'manual',
                'receipt_counter' => 5,
                'require_counted_by' => null,
            ])->assertStatus(200);

        $this->assertFalse($this->settings->fresh()->require_counted_by);
    }

    public function testEditingAContributionUpdatesCountedByOnItsReceipt()
    {
        $this->postBatch(['counted_by' => 'Old Name', 'contributions' => [$this->line($this->tithe, 10)]])->assertStatus(201);
        $contribution = Contribution::where('organisation_id', $this->org->id)->first();

        $this->actingAs($this->user, 'api')
            ->withHeaders(['X-Tenant-Id' => $this->org->uuid])
            ->putJson("/api/contributions/{$contribution->id}", $this->line($this->tithe, 10) + [
                'organisation_id' => $this->org->id, 'counted_by' => 'New Name', 'send_sms' => false,
            ])->assertStatus(200);

        $this->assertSame('New Name', $contribution->contributionReceipt()->first()->counted_by);
    }
}
