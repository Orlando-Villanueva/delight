<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

class RegistrationProtectionService
{
    private const MAX_ATTEMPTS = 5;

    private const WINDOW_SECONDS = 600;

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const TURNSTILE_ACTION = 'register';

    public function throttle(?string $ip): void
    {
        $key = 'registration:'.hash('sha256', $ip ?? 'unknown');

        if (RateLimiter::increment($key, self::WINDOW_SECONDS) > self::MAX_ATTEMPTS) {
            throw new ThrottleRequestsException(
                __('Too many signup attempts. Please wait and try again.'),
                headers: ['Retry-After' => (string) max(1, RateLimiter::availableIn($key))],
            );
        }
    }

    public function turnstileEnabled(): bool
    {
        return (bool) config('services.turnstile.enabled');
    }

    public function turnstileConfigured(): bool
    {
        return filled(config('services.turnstile.site_key'))
            && filled(config('services.turnstile.secret_key'))
            && $this->expectedHostname() !== '';
    }

    public function verifyTurnstile(#[SensitiveParameter] mixed $token): void
    {
        if (! $this->turnstileEnabled()) {
            return;
        }

        if (! $this->turnstileConfigured()) {
            throw $this->unavailable();
        }

        if (! is_string($token) || trim($token) === '' || strlen($token) > 2048) {
            throw $this->verificationFailed();
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(2)
                ->timeout(5)
                ->post(self::VERIFY_URL, [
                    'secret' => config('services.turnstile.secret_key'),
                    'response' => $token,
                ]);
        } catch (ConnectionException) {
            throw $this->unavailable();
        }

        if (! $response->successful()) {
            throw $this->unavailable();
        }

        $verification = $response->json();

        if (! is_array($verification)
            || ($verification['success'] ?? false) !== true
            || ($verification['action'] ?? null) !== self::TURNSTILE_ACTION
            || ($verification['hostname'] ?? null) !== $this->expectedHostname()) {
            throw $this->verificationFailed();
        }
    }

    private function expectedHostname(): string
    {
        return strtolower(trim((string) (config('services.turnstile.hostname') ?: parse_url((string) config('app.url'), PHP_URL_HOST))));
    }

    private function verificationFailed(): ValidationException
    {
        return ValidationException::withMessages([
            'cf-turnstile-response' => __('Please complete the signup security check and try again. If it does not load, refresh the page or continue with Google.'),
        ]);
    }

    private function unavailable(): ValidationException
    {
        return ValidationException::withMessages([
            'cf-turnstile-response' => __('The email signup security check is temporarily unavailable. Try again later or continue with Google.'),
        ]);
    }
}
