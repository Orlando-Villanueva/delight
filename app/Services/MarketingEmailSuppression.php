<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class MarketingEmailSuppression
{
    public const HARD_BOUNCE = 'hard-bounce';

    public const REPEATED_SOFT_BOUNCE = 'repeated-soft-bounce';

    public const SKIP_REASON = 'Recipient is suppressed from marketing email due to delivery failures.';

    public static function emailHash(string $email): string
    {
        return hash('sha256', mb_strtolower(trim($email)));
    }

    public function isSuppressed(string $email, ?CarbonInterface $at = null): bool
    {
        return $this->active($at)->where('email_hash', self::emailHash($email))->exists();
    }

    /** @return object{expires_at: ?string}|null */
    public function activeSuppression(string $email, CarbonInterface $at): ?object
    {
        return $this->active($at)->where('email_hash', self::emailHash($email))->first(['expires_at']);
    }

    /**
     * @param  list<string>  $emails
     * @return array<string, true>
     */
    public function suppressedHashes(array $emails, ?CarbonInterface $at = null): array
    {
        $hashes = $this->active($at)
            ->whereIn('email_hash', array_map(self::emailHash(...), $emails))
            ->pluck('email_hash');

        return array_fill_keys($hashes->all(), true);
    }

    private function active(?CarbonInterface $at): Builder
    {
        return DB::table('marketing_email_suppressions')
            ->where(fn (Builder $query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', ($at ?? now())->copy()->utc()));
    }
}
