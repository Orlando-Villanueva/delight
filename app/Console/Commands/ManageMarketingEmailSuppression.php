<?php

namespace App\Console\Commands;

use App\Services\MarketingEmailSuppression;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ManageMarketingEmailSuppression extends Command
{
    protected $signature = 'marketing:email-suppression
        {action : hard-bounce, repeated-soft-bounce, or release}
        {email_hash : SHA-256 of the trimmed, lowercase email from verified provider evidence}
        {--until= : Exact UTC calendar date for cooldown expiry (YYYY-MM-DD)}
        {--apply : Persist the reviewed change; otherwise preview only}';

    protected $description = 'Review or apply address-scoped marketing suppression from verified delivery evidence';

    public function handle(): int
    {
        $action = $this->argument('action');
        $hash = strtolower($this->argument('email_hash'));
        $until = $this->option('until');
        $expiresAt = null;
        if (is_string($until) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $until)) {
            try {
                $candidate = CarbonImmutable::createFromFormat('!Y-m-d', $until, 'UTC');
                if ($candidate && $candidate->toDateString() === $until && $candidate->isFuture()
                    && $candidate->lte(now()->utc()->addDays(90))) {
                    $expiresAt = $candidate;
                }
            } catch (\InvalidArgumentException) {
                // Invalid calendar date.
            }
        }

        if (! preg_match('/\A[a-f0-9]{64}\z/', $hash)
            || ! in_array($action, [MarketingEmailSuppression::HARD_BOUNCE, MarketingEmailSuppression::REPEATED_SOFT_BOUNCE, 'release'], true)
            || ($action === MarketingEmailSuppression::REPEATED_SOFT_BOUNCE && $expiresAt === null)
            || ($action !== MarketingEmailSuppression::REPEATED_SOFT_BOUNCE && $this->input->hasParameterOption('--until', true))) {
            $this->error('Supply a valid address hash and action, with an explicit future UTC expiry (up to 90 days) for a repeated soft bounce only.');

            return self::FAILURE;
        }

        $now = now()->utc();
        $apply = (bool) $this->option('apply');

        $lock = Cache::lock('marketing-email-suppression-'.$hash, 30);
        if (! $lock->get()) {
            $this->error('Another suppression change is in progress. Try again.');

            return self::FAILURE;
        }

        try {
            $result = DB::transaction(function () use ($action, $hash, $now, $expiresAt, $apply): string {
                $row = DB::table('marketing_email_suppressions')->where('email_hash', $hash)->lockForUpdate()->first();

                if ($action === 'release') {
                    if ($apply) {
                        DB::table('marketing_email_suppressions')->where('email_hash', $hash)->delete();
                    }

                    return $row ? 'release' : 'unchanged';
                }

                // Never downgrade a permanent bounce or shorten an existing cooldown during import.
                if ($row && ($row->reason === MarketingEmailSuppression::HARD_BOUNCE
                    || ($expiresAt && $row->expires_at && CarbonImmutable::parse($row->expires_at, 'UTC')->gte($expiresAt)))) {
                    return 'unchanged';
                }

                if ($apply) {
                    DB::table('marketing_email_suppressions')->upsert([
                        'email_hash' => $hash,
                        'reason' => $action,
                        'expires_at' => $expiresAt,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], ['email_hash'], ['reason', 'expires_at', 'updated_at']);
                }

                return $action;
            });
        } finally {
            $lock->release();
        }

        $this->info(($apply ? 'Applied: ' : 'Preview: ').$result);

        return self::SUCCESS;
    }
}
