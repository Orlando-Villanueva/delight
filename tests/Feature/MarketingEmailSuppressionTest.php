<?php

use App\Mail\AnnouncementEmail;
use App\Mail\ChurnRecoveryEmail;
use App\Mail\OnboardingReminderEmail;
use App\Models\Announcement;
use App\Models\ReadingLog;
use App\Models\User;
use App\Notifications\CustomResetPasswordNotification;
use App\Services\AnnouncementEmailDeliveryService;
use App\Services\AutomatedEmailCapacityService;
use App\Services\MarketingEmailSuppression;
use App\Services\OnboardingReminderProcessor;
use App\Services\RecapEmailCampaign;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 15:00:00', 'UTC'));
    Mail::fake();
});

function suppressMarketingAddress(User $user, string $reason = 'hard-bounce', ?string $until = null): void
{
    $options = ['action' => $reason, 'email_hash' => MarketingEmailSuppression::emailHash($user->email), '--apply' => true];
    if ($until !== null) {
        $options['--until'] = $until;
    }
    test()->artisan('marketing:email-suppression', $options)->assertSuccessful();
}

it('previews safely, validates expiry, and never downgrades permanent suppression', function () {
    $user = User::factory()->create(['email' => 'reader@example.com']);
    $hash = MarketingEmailSuppression::emailHash($user->email);
    $service = app(MarketingEmailSuppression::class);
    $params = ['action' => 'hard-bounce', 'email_hash' => $hash];

    $this->artisan('marketing:email-suppression', $params)->expectsOutput('Preview: hard-bounce')->assertSuccessful();
    $this->assertDatabaseCount('marketing_email_suppressions', 0);
    $this->artisan('marketing:email-suppression', $params + ['--apply' => true])->assertSuccessful();
    expect($service->isSuppressed(' READER@EXAMPLE.COM '))->toBeTrue();

    $this->artisan('marketing:email-suppression', ['action' => 'repeated-soft-bounce', 'email_hash' => $hash, '--apply' => true, '--until' => '2027-01-21'])->expectsOutput('Applied: unchanged')->assertSuccessful();
    expect(DB::table('marketing_email_suppressions')->first()->expires_at)->toBeNull();
    expect($user->fresh()->marketing_emails_opted_out_at)->toBeNull();

    $this->artisan('marketing:email-suppression', ['action' => 'release', 'email_hash' => $hash])->assertSuccessful();
    expect($service->isSuppressed($user->email))->toBeTrue();
    $this->artisan('marketing:email-suppression', ['action' => 'release', 'email_hash' => $hash, '--apply' => true])->assertSuccessful();
    expect($service->isSuppressed($user->email))->toBeFalse();
});

it('requires valid explicit cooldown dates and automatically expires them', function () {
    $user = User::factory()->create();
    $hash = MarketingEmailSuppression::emailHash($user->email);
    $base = ['action' => 'repeated-soft-bounce', 'email_hash' => $hash, '--apply' => true];
    foreach (['2026-12-21', '2027-02-30', '2028-01-01', 'nonsense'] as $badDate) {
        $this->artisan('marketing:email-suppression', $base + ['--until' => $badDate])->assertFailed();
    }
    $this->assertDatabaseCount('marketing_email_suppressions', 0);
    $this->artisan('marketing:email-suppression', $base + ['--until' => '2027-01-21'])->assertSuccessful();
    $this->artisan('marketing:email-suppression', $base + ['--until' => '2027-01-15'])->expectsOutput('Applied: unchanged')->assertSuccessful();
    expect(app(MarketingEmailSuppression::class)->isSuppressed($user->email))->toBeTrue();
    $this->travelTo(CarbonImmutable::parse('2027-01-21 00:00:00', 'UTC'));
    expect(app(MarketingEmailSuppression::class)->isSuppressed($user->email))->toBeFalse();
});

it('filters new announcement audiences and rechecks a frozen recipient before submitting', function () {
    $suppressed = User::factory()->create(['created_at' => now()->subDay()]);
    $frozen = User::factory()->create(['created_at' => now()->subDay()]);
    $eligible = User::factory()->create(['created_at' => now()->subDay()]);
    suppressMarketingAddress($suppressed);
    $new = Announcement::factory()->create(['starts_at' => now(), 'email_broadcast_authorized_at' => now()]);
    $previous = Announcement::factory()->create([
        'starts_at' => now(), 'email_broadcast_authorized_at' => now(), 'email_audience_finalized_at' => now(),
    ]);
    $delivery = $previous->emailDeliveries()->create(['user_id' => $frozen->id, 'recipient_email' => $frozen->email]);
    suppressMarketingAddress($frozen);

    $this->artisan('announcements:send-published-emails')->assertSuccessful();
    expect($new->emailDeliveries()->pluck('user_id')->all())->toBe([$eligible->id]);
    expect($delivery->fresh()->skipped_at)->not->toBeNull();
    expect($delivery->fresh()->attempt_count)->toBe(0);
    Mail::assertSentCount(1);
    Mail::assertSent(AnnouncementEmail::class, fn ($mail) => $mail->hasTo($eligible->email));
});

it('excludes suppressed readers from the recap preview without changing consent or accounts', function () {
    $reader = User::factory()->create(['created_at' => now()->subMonths(3)]);
    ReadingLog::factory()->for($reader)->create(['date_read' => '2026-12-01', 'created_at' => now()->subDays(5)]);
    suppressMarketingAddress($reader);
    $summary = app(RecapEmailCampaign::class)->preview(now());
    expect($summary['suppressed'])->toBe(1)->and($summary['eligible_total'])->toBe(0);
    expect($reader->fresh()->marketing_emails_opted_out_at)->toBeNull();
});

it('skips suppressed churn outreach but allows a corrected email address', function () {
    $reader = User::factory()->create(['created_at' => now()->subMonths(3)]);
    ReadingLog::factory()->for($reader)->create(['date_read' => now()->subDays(14)->toDateString(), 'created_at' => now()->subDays(14)]);
    suppressMarketingAddress($reader);
    $this->artisan('churn:send-recovery')->assertSuccessful();
    Mail::assertNothingSent();
    $reader->update(['email' => 'corrected@example.com']);
    $this->artisan('churn:send-recovery')->assertSuccessful();
    Mail::assertSent(ChurnRecoveryEmail::class, fn ($mail) => $mail->hasTo('corrected@example.com'));
});

it('does not send a suppressed onboarding reminder or change account email privileges', function () {
    $user = User::factory()->create(['onboarding_reminder_requested_at' => now()->subDay()]);
    suppressMarketingAddress($user);
    expect(app(OnboardingReminderProcessor::class)->process($user->id))->toBe(OnboardingReminderProcessor::STATUS_SKIPPED);
    Mail::assertNothingSent();
    Notification::fake();
    $user->sendPasswordResetNotification('test-token');
    Notification::assertSentTo($user, CustomResetPasswordNotification::class);
    expect($user->fresh()->marketing_emails_opted_out_at)->toBeNull();
});

it('does not follow up an existing churn sequence while the address is suppressed', function () {
    $reader = User::factory()->create(['created_at' => now()->subMonths(3)]);
    ReadingLog::factory()->for($reader)->create(['date_read' => now()->subDays(7)->toDateString(), 'created_at' => now()->subDays(7)]);
    $this->artisan('churn:send-recovery')->assertSuccessful();
    Mail::assertSentCount(1);
    suppressMarketingAddress($reader, 'repeated-soft-bounce', '2027-01-21');
    $this->travelTo(CarbonImmutable::parse('2026-12-29 15:00:00', 'UTC'));
    $this->artisan('churn:send-recovery')->assertSuccessful();
    Mail::assertSentCount(1);
    $this->assertDatabaseCount('churn_recovery_emails', 1);
});

it('shows suppression as a distinct private-safe skip reason on the campaign dashboard', function () {
    config(['mail.admin_address' => 'operator@example.test']);
    $reader = User::factory()->create(['created_at' => now()->subDay()]);
    $campaign = Announcement::factory()->create([
        'starts_at' => now(), 'email_broadcast_authorized_at' => now(), 'email_audience_finalized_at' => now(),
    ]);
    $campaign->emailDeliveries()->create(['user_id' => $reader->id, 'recipient_email' => $reader->email]);
    suppressMarketingAddress($reader);
    $this->artisan('announcements:send-published-emails')->assertSuccessful();
    $this->actingAs(User::factory()->create(['email' => config('mail.admin_address')]))
        ->get('/admin/email-campaigns?outcome=skipped')->assertOk()
        ->assertSee('Delivery suppression')->assertDontSee($reader->email);
});

it('rejects a bare expiry option without applying a permanent change', function (string $action) {
    $hash = MarketingEmailSuppression::emailHash('reader@example.test');
    $this->artisan("marketing:email-suppression {$action} {$hash} --until --apply")->assertFailed();
    $this->assertDatabaseCount('marketing_email_suppressions', 0);
})->with(['hard-bounce', 'release']);

it('honours an unsubscribe during ordinary announcement capacity verification', function () {
    $reader = User::factory()->create();
    $broadcast = Announcement::factory()->create(['email_broadcast_authorized_at' => now(), 'email_audience_finalized_at' => now()]);
    $delivery = $broadcast->emailDeliveries()->create(['user_id' => $reader->id, 'recipient_email' => $reader->email]);
    $this->mock(AutomatedEmailCapacityService::class)->shouldReceive('reserve')->once()->andReturnUsing(function () use ($reader): void {
        $reader->update(['marketing_emails_opted_out_at' => now()]);
    });

    expect(app(AnnouncementEmailDeliveryService::class)->processDelivery($delivery))->toBe('skipped');
    expect($delivery->refresh()->attempt_count)->toBe(0)
        ->and($delivery->failure_reason)->toBe('Recipient opted out before delivery.');
    Mail::assertNothingSent();
});

it('retains only onboarding reminders that can outlast suppression', function (bool $duringCapacity, ?string $until, bool $retry, int $age = 16) {
    $requested = now()->subHours($age);
    $reader = User::factory()->create(['onboarding_reminder_requested_at' => $requested]);
    $suppress = function () use ($reader, $until): void {
        suppressMarketingAddress($reader, $until ? 'repeated-soft-bounce' : 'hard-bounce', $until);
    };
    if ($duringCapacity) {
        $this->mock(AutomatedEmailCapacityService::class)->shouldReceive('reserve')->once()->andReturnUsing($suppress);
    } else {
        $suppress();
    }

    $processor = app(OnboardingReminderProcessor::class);
    $status = $processor->process($reader->id);
    Mail::assertNothingSent();
    if (! $retry) {
        expect($status)->toBe(OnboardingReminderProcessor::STATUS_SKIPPED)
            ->and($reader->fresh()->onboarding_reminder_requested_at)->toBeNull();

        return;
    }

    expect($status)->toBe(OnboardingReminderProcessor::STATUS_DEFERRED)
        ->and($reader->fresh()->onboarding_reminder_requested_at->equalTo($requested))->toBeTrue();
    app()->forgetInstance(AutomatedEmailCapacityService::class);
    $this->travel(24)->hours();
    expect($processor->process($reader->id))->toBe(OnboardingReminderProcessor::STATUS_SENT)
        ->and($reader->fresh()->onboarding_reminder_requested_at)->toBeNull();
    Mail::assertSent(OnboardingReminderEmail::class, 1);
})->with([
    'short cooldown' => [false, '2026-12-23', true],
    'short cooldown during verification' => [true, '2026-12-23', true],
    'expiry exactly at deadline' => [false, '2026-12-23', false, 39],
    'long cooldown' => [false, '2026-12-24', false],
    'permanent bounce during verification' => [true, null, false],
]);

it('loads suppression once per audience chunk for both previews', function () {
    $readers = User::factory(201)->create(['created_at' => now()->subDay()]);
    suppressMarketingAddress($readers->first());
    suppressMarketingAddress($readers->last());
    $lookups = 0;
    DB::listen(function ($query) use (&$lookups): void {
        if (str_contains($query->sql, 'marketing_email_suppressions')) {
            $lookups++;
        }
    });

    expect(app(AnnouncementEmailDeliveryService::class)->estimateAudience(now())['eligible_recipients'])->toBe(199);
    expect($lookups)->toBe(3);
    $lookups = 0;
    expect(app(RecapEmailCampaign::class)->preview(now())['suppressed'])->toBe(2);
    expect($lookups)->toBe(2);
});
