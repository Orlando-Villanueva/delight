<?php

namespace App\Services;

use Carbon\CarbonInterface;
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
        return DB::table('marketing_email_suppressions')
            ->where('email_hash', self::emailHash($email))
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', ($at ?? now())->copy()->utc()))
            ->exists();
    }
}
