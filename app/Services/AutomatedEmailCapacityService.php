<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Telescope\Telescope;

class AutomatedEmailCapacityService
{
    private const int ACCOUNT_EMAIL_HEADROOM = 100;

    private const int ROLLING_LIMIT = 200;

    private const string HEADROOM_DEFERRAL = 'Waiting for Brevo email capacity while preserving account-email headroom.';

    private const string ROLLING_LIMIT_DEFERRAL = 'Waiting for the shared 200-email rolling 24-hour allowance.';

    private const string UNKNOWN_TRANSPORT = 'Email capacity is unknown for the configured transport.';

    private const string ACCESS_NOT_CONFIGURED = 'Brevo capacity access is not configured.';

    private const string CAPACITY_UNAVAILABLE = 'Brevo capacity is unavailable; waiting for a fresh check.';

    private const string VERIFICATION_FAILED = 'Brevo capacity could not be verified.';

    private const string INVALID_ALLOWANCE = 'Brevo returned an unknown or invalid email allowance.';

    public static function isCapacityCheckFailure(string $reason): bool
    {
        return in_array($reason, [
            self::UNKNOWN_TRANSPORT,
            self::ACCESS_NOT_CONFIGURED,
            self::CAPACITY_UNAVAILABLE,
            self::VERIFICATION_FAILED,
            self::INVALID_ALLOWANCE,
        ], true);
    }

    public static function isRoutineDeferral(string $reason): bool
    {
        return in_array($reason, [self::HEADROOM_DEFERRAL, self::ROLLING_LIMIT_DEFERRAL], true);
    }

    public function remainingRollingAllowance(): int
    {
        return max(0, self::ROLLING_LIMIT - DB::table('automated_email_reservations')
            ->where('reserved_at', '>', now()->utc()->subHours(24))->count());
    }

    public function estimateRemainingFromProviderCredits(int $credits): int
    {
        return min($this->remainingRollingAllowance(), max(0, $credits - self::ACCOUNT_EMAIL_HEADROOM));
    }

    public function reserve(string $purpose): ?string
    {
        $mailer = config('mail.default');
        $host = config('mail.mailers.smtp.host');

        if (in_array($mailer, ['array', 'log'], true)
            || ($mailer === 'smtp' && in_array($host, ['localhost', '127.0.0.1', '::1'], true))) {
            return null;
        }

        if ($mailer !== 'smtp' || ! in_array($host, ['smtp-relay.brevo.com', 'smtp-relay.sendinblue.com'], true)) {
            return self::UNKNOWN_TRANSPORT;
        }

        $key = config('services.brevo.capacity_api_key');

        if (! is_string($key) || trim($key) === '' || preg_match('/\s/', $key) === 1) {
            return self::ACCESS_NOT_CONFIGURED;
        }

        try {
            $response = Telescope::withoutRecording(fn () => Http::withHeaders(['api-key' => $key])
                ->acceptJson()->connectTimeout(3)->timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->get('https://api.brevo.com/v3/account'));
        } catch (ConnectionException) {
            return self::CAPACITY_UNAVAILABLE;
        }

        $plans = $response->json('plan');

        if (! $response->ok() || ! is_array($plans)) {
            return self::VERIFICATION_FAILED;
        }

        $emailPlans = collect($plans)->filter(fn ($plan): bool => is_array($plan)
            && ($plan['type'] ?? null) === 'free'
            && ($plan['creditsType'] ?? null) === 'sendLimit')->values();
        $credits = $emailPlans->count() === 1 ? ($emailPlans[0]['credits'] ?? null) : null;

        if ((! is_int($credits) && ! is_float($credits)) || ! is_finite((float) $credits)
            || $credits < 0 || floor($credits) !== (float) $credits) {
            return self::INVALID_ALLOWANCE;
        }

        if ($credits <= self::ACCOUNT_EMAIL_HEADROOM) {
            return self::HEADROOM_DEFERRAL;
        }

        return DB::transaction(function () use ($purpose): ?string {
            DB::table('automated_email_capacity_guards')->where('id', 1)->lockForUpdate()->firstOrFail();

            if ($this->remainingRollingAllowance() === 0) {
                return self::ROLLING_LIMIT_DEFERRAL;
            }

            DB::table('automated_email_reservations')->insert([
                'purpose' => $purpose,
                'reserved_at' => now()->utc(),
            ]);

            return null;
        });
    }
}
