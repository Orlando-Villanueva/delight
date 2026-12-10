<div class="space-y-2">
    <div class="cf-turnstile"
        data-sitekey="{{ config('services.turnstile.site_key') }}"
        data-action="{{ \App\Services\RegistrationProtectionService::TURNSTILE_ACTION }}"
        data-size="compact"
        data-appearance="interaction-only"
        data-theme="auto"></div>
    <noscript>
        <p class="text-sm text-gray-600 dark:text-gray-300">
            {{ __('Enable JavaScript to complete the signup security check, or continue with Google.') }}
        </p>
    </noscript>
</div>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
