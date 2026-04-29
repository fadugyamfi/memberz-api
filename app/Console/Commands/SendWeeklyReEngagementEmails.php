<?php

namespace App\Console\Commands;

use App\Mail\WeeklyReEngagementDigest;
use App\Models\MemberAccount;
use App\Services\Engagement\ReEngagementAudienceService;
use App\Services\Engagement\ReEngagementStatsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class SendWeeklyReEngagementEmails extends Command
{
    protected $signature = 'engagement:send-weekly-reengagement {--dry-run : Show who would receive the email without queueing any mail} {--chunk=200 : Number of users to process per chunk}';

    protected $description = 'Send weekly re-engagement emails to users who logged in within 6 months but have been inactive for 14 days.';

    public function __construct(
        protected ReEngagementAudienceService $audienceService,
        protected ReEngagementStatsService $statsService
    ) {
        parent::__construct();
    }

    private function writeToLineAndLog(string $message, $context = array()): void {
        $this->line($message);
        Log::info($message, $context);
    }

    public function handle(): int
    {
        $asOf = now();
        $chunkSize = max(1, (int) $this->option('chunk'));
        $isDryRun = (bool) $this->option('dry-run');

        $eligibleQuery = $this->audienceService->eligibleQuery($asOf);
        $eligibleCount = (clone $eligibleQuery)->count();

        $this->info("Weekly re-engagement run started. Eligible users: {$eligibleCount}. Dry-run: " . ($isDryRun ? 'yes' : 'no'));

        $stats = [
            'eligible' => $eligibleCount,
            'sent' => 0,
            'skipped_duplicate' => 0,
            'skipped_no_organisations' => 0,
            'failed' => 0,
        ];

        $eligibleQuery->chunkById($chunkSize, function ($rows) use (&$stats, $asOf, $isDryRun) {
            $memberAccountIds = collect($rows)->pluck('id')->all();

            $accounts = MemberAccount::with('member')
                ->whereIn('id', $memberAccountIds)
                ->get()
                ->keyBy('id');

            foreach ($memberAccountIds as $memberAccountId) {
                $account = $accounts->get($memberAccountId);

                if (!$account) {
                    continue;
                }

                try {
                    $payload = $this->statsService->buildPayloadForAccount($account, $asOf);
                    $maskedUsername = Str::mask($account->username, '*', 4, strpos($account->username, '@') - 4);

                    if (($payload['totals']['organisations'] ?? 0) === 0) {
                        $stats['skipped_no_organisations']++;
                        $this->writeToLineAndLog("Skipping {$maskedUsername}: No active organisations in the last 14 days");
                        continue;
                    }

                    $cacheKey = sprintf(
                        'campaign:weekly-reengagement:%s:user:%d',
                        $asOf->copy()->startOfWeek()->format('Ymd'),
                        $account->id
                    );

                    if (!$isDryRun && !Cache::add($cacheKey, true, $asOf->copy()->addDays(8))) {
                        $stats['skipped_duplicate']++;
                        $this->writeToLineAndLog("Skipping {$maskedUsername}: Recently received engagement email in the last 7 days");
                        continue;
                    }

                    if ($isDryRun) {
                        $this->writeToLineAndLog("[dry-run] Would send re-engagement email to {$maskedUsername}");
                        $stats['sent']++;
                        continue;
                    }

                    Mail::to($account->username)->queue(new WeeklyReEngagementDigest($account, $payload, $asOf));
                    $stats['sent']++;
                } catch (Throwable $exception) {
                    $stats['failed']++;

                    Log::error('Failed to queue weekly re-engagement email', [
                        'member_account_id' => $account->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }, 'id');

        $summary = [
            'eligible' => $stats['eligible'],
            'sent' => $stats['sent'],
            'skipped_duplicate' => $stats['skipped_duplicate'],
            'skipped_no_organisations' => $stats['skipped_no_organisations'],
            'failed' => $stats['failed'],
        ];

        $this->table(['Metric', 'Count'], collect($summary)->map(fn ($value, $key) => [$key, $value]));

        $this->writeToLineAndLog('Weekly re-engagement run finished', $summary);

        return self::SUCCESS;
    }
}
