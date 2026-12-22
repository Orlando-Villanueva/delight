<?php

use App\Mail\AnnouncementEmail;
use App\Mail\ChurnRecoveryEmail;
use App\Models\Announcement;
use App\Models\ReadingLog;
use App\Models\User;
use App\Notifications\CustomResetPasswordNotification;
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
