<?php

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const REGISTRATION_PROTECTION_TEST_EMAIL = 'new-reader@example.test';
const REGISTRATION_PROTECTION_WIDGET_SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js';

function configureRegistrationTurnstile(): void
{
    config([
        'services.turnstile.enabled' => true,
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
        'services.turnstile.hostname' => 'signup.example.test',
    ]);
}

function registrationProtectionPayload(array $overrides = []): array
{
    return array_replace([
        'name' => 'New Reader',
        'email' => REGISTRATION_PROTECTION_TEST_EMAIL,
        'password' => 'ValidPass123!',
        'password_confirmation' => 'ValidPass123!',
    ], $overrides);
}

it('renders the signup widget with the public key only when enabled', function (): void {
    $this->withoutVite();
    configureRegistrationTurnstile();

    $this->get(route('register'))
        ->assertOk()
        ->assertSee(REGISTRATION_PROTECTION_WIDGET_SCRIPT)
        ->assertSee('data-sitekey="test-site-key"', false)
        ->assertDontSee('test-secret-key');

    config(['services.turnstile.enabled' => false]);

    $this->get(route('register'))
        ->assertOk()
        ->assertDontSee(REGISTRATION_PROTECTION_WIDGET_SCRIPT);
});

it('does not create an account without a signup security token', function (): void {
    configureRegistrationTurnstile();
    Http::preventStrayRequests();

    $this->postJson(route('register.store'), registrationProtectionPayload())
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cf-turnstile-response'])
        ->assertJsonPath('errors.cf-turnstile-response.0', 'Please complete the signup security check and try again. If it does not load, refresh the page or continue with Google.');

    Http::assertNothingSent();
    $this->assertDatabaseMissing('users', ['email' => REGISTRATION_PROTECTION_TEST_EMAIL]);
});

it('creates and signs in a user after Cloudflare verifies the registration token', function (): void {
    configureRegistrationTurnstile();
    Http::preventStrayRequests()->fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
            'success' => true,
            'hostname' => 'signup.example.test',
            'action' => 'register',
        ]),
    ]);

    $this->postJson(route('register.store'), registrationProtectionPayload([
        'cf-turnstile-response' => 'one-time-proof',
    ]))->assertCreated();

    $this->assertAuthenticatedAs(User::whereEmail(REGISTRATION_PROTECTION_TEST_EMAIL)->firstOrFail());
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request['secret'] === 'test-secret-key'
        && $request['response'] === 'one-time-proof'
        && ! isset($request['remoteip']));
});

it('leaves the database unchanged when the signup verification is not accepted', function (array $verification): void {
    configureRegistrationTurnstile();
    Http::preventStrayRequests()->fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response($verification),
    ]);

    $this->postJson(route('register.store'), registrationProtectionPayload([
        'cf-turnstile-response' => 'unaccepted-proof',
    ]))->assertUnprocessable()->assertJsonValidationErrors(['cf-turnstile-response']);

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => REGISTRATION_PROTECTION_TEST_EMAIL]);
})->with([
    'expired or already used token' => [['success' => false, 'error-codes' => ['timeout-or-duplicate']]],
    'wrong hostname' => [['success' => true, 'action' => 'register', 'hostname' => 'other.example.test']],
    'wrong action' => [['success' => true, 'action' => 'another-form', 'hostname' => 'signup.example.test']],
]);

it('blocks signup when verification is enabled but a key is missing', function (): void {
    configureRegistrationTurnstile();
    config(['services.turnstile.secret_key' => null]);
    Http::preventStrayRequests();

    $this->withoutVite()->get(route('register'))
        ->assertOk()
        ->assertSee('<output', false)
        ->assertSee('The email signup security check is temporarily unavailable.')
        ->assertDontSee(REGISTRATION_PROTECTION_WIDGET_SCRIPT);

    $this->postJson(route('register.store'), registrationProtectionPayload([
        'cf-turnstile-response' => 'one-time-proof',
    ]))->assertUnprocessable()
        ->assertJsonPath('errors.cf-turnstile-response.0', 'The email signup security check is temporarily unavailable. Try again later or continue with Google.');

    Http::assertNothingSent();
    $this->assertDatabaseMissing('users', ['email' => REGISTRATION_PROTECTION_TEST_EMAIL]);
});

it('blocks signup when Cloudflare cannot be reached', function (): void {
    configureRegistrationTurnstile();
    Http::preventStrayRequests()->fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::failedConnection(),
    ]);

    $this->postJson(route('register.store'), registrationProtectionPayload([
        'cf-turnstile-response' => 'one-time-proof',
    ]))->assertUnprocessable()
        ->assertJsonPath('errors.cf-turnstile-response.0', 'The email signup security check is temporarily unavailable. Try again later or continue with Google.');

    $this->assertDatabaseMissing('users', ['email' => REGISTRATION_PROTECTION_TEST_EMAIL]);
});

it('does not flash rejected Turnstile tokens back to the browser', function (): void {
    configureRegistrationTurnstile();
    Http::preventStrayRequests()->fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => false]),
    ]);

    $this->from(route('register'))->post(route('register.store'), registrationProtectionPayload([
        'cf-turnstile-response' => 'rejected-proof',
    ]))
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors('cf-turnstile-response')
        ->assertSessionMissing('_old_input.cf-turnstile-response');
});

it('rate limits repeated signup attempts from one IP for ten minutes', function (): void {
    $this->freezeSecond();
    configureRegistrationTurnstile();
    Http::preventStrayRequests()->fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => false]),
    ]);
    $payload = registrationProtectionPayload(['cf-turnstile-response' => 'rejected-proof']);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55']);

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $this->postJson(route('register.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cf-turnstile-response']);
    }

    $this->postJson(route('register.store'), $payload)
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', '600');

    Http::assertSentCount(5);

    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.56'])
        ->postJson(route('register.store'), $payload)
        ->assertUnprocessable();

    Http::assertSentCount(6);

    $this->travel(599)->seconds();
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.55'])
        ->postJson(route('register.store'), $payload)
        ->assertTooManyRequests()
        ->assertHeader('Retry-After', '1');

    Http::assertSentCount(6);

    $this->travel(1)->seconds();
    $this->postJson(route('register.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['cf-turnstile-response']);

    Http::assertSentCount(7);
    $this->assertDatabaseMissing('users', ['email' => REGISTRATION_PROTECTION_TEST_EMAIL]);
});
