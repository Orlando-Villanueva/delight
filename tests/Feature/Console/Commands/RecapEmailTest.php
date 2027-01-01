<?php

use App\Mail\AnnouncementEmail;
use App\Models\AnnouncementEmailDelivery;
use App\Models\ReadingLog;
use App\Models\User;
use App\Services\AnnouncementEmailDeliveryService;
use App\Services\AnnualRecapService;
use App\Services\OperationalFailureReporter;
use App\Services\RecapEmailCampaign;
use App\Services\RecapEmailSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

function recapEmailLog(User $user, string $date, array $attributes = []): void
{
    ReadingLog::factory()->for($user)->create(['date_read' => $date, ...$attributes]);
}

function authorizeRecapEmail(?string $start = '2026-12-22 10:00', ?string $end = '2026-12-22 18:00', bool $scheduled = false): void
{
    test()->partialMock(AnnualRecapService::class)->shouldReceive('getDashboardCardState')
        ->andReturn(['year' => 2026, 'show' => true]);

    Artisan::call('recap:email-2026', ['--json' => true]);
    $preview = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect(Artisan::call('recap:email-2026', [
        'action' => 'authorize',
        '--from' => $start,
        '--until' => $end,
        '--scheduled' => $scheduled,
        '--live-recap-verified' => true,
        '--reviewed' => $preview['copy_digest'],
        '--yes' => true,
    ]))->toBe(0);
}

it('previews locale counts, mutually exclusive exclusions and capacity without preparing deliveries', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 00:30', 'America/Toronto'));
    Mail::fake();
    Http::preventStrayRequests();

    recapEmailLog(User::factory()->unverified()->create(['preferred_locale' => 'fr-CA']), '2026-01-01');
    recapEmailLog(User::factory()->create(['preferred_locale' => 'xx', 'reading_timezone' => 'Asia/Tokyo']), '2026-12-22');
    recapEmailLog(User::factory()->create(['reading_timezone' => 'America/Los_Angeles']), '2026-12-22');
    recapEmailLog(User::factory()->create(['reading_timezone' => 'Asia/Tokyo']), '2026-12-22', ['created_at' => now()->addHour()]);
    $outsideYear = User::factory()->create();
    recapEmailLog($outsideYear, '2025-12-31');
    recapEmailLog($outsideYear, '2027-01-01');
    recapEmailLog(User::factory()->create(['marketing_emails_opted_out_at' => now()]), '2026-01-02');
    recapEmailLog(User::factory()->create(['email' => 'invalid-email']), '2026-01-02');
    User::factory()->create();
    User::factory()->create(['created_at' => now()->addHour()]);
    DB::table('automated_email_reservations')->insert(array_fill(0, 199, [
        'purpose' => 'onboarding-reminder', 'reserved_at' => now()->utc(),
    ]));

    expect(Artisan::call('recap:email-2026', ['--credits' => 130, '--json' => true]))->toBe(0);
    $preview = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($preview)->toMatchArray([
        'eligible_total' => 2, 'en' => 1, 'fr' => 1, 'locale_fallback' => 'en',
        'opted_out' => 1, 'invalid_email' => 1, 'account_after_cutoff' => 1, 'no_qualifying_log' => 4,
        'recap_url' => url('/recap/2026'), 'remaining_shared_rolling_allowance' => 1,
        'estimated_immediate_capacity' => 1, 'fits_observed_capacity' => false, 'estimated_overflow' => 1,
    ]);
    $this->assertDatabaseCount('announcements', 0);
    $this->assertDatabaseCount('announcement_email_deliveries', 0);
    $this->assertDatabaseCount('automated_email_reservations', 199);
    Mail::assertNothingSent();
});

it('requires confirmation, the registered recap and reviewed copy before authorizing', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    $options = ['action' => 'authorize', '--from' => '2026-12-22 10:00', '--until' => '2026-12-22 18:00'];

    $this->artisan('recap:email-2026', $options)
        ->expectsOutputToContain('approved delivery window with --yes')->assertFailed();

    $this->artisan('recap:email-2026', $options + ['--yes' => true])
        ->expectsOutputToContain('Verify the live 2026 recap in English and French')->assertFailed();

    $options['--live-recap-verified'] = true;
    $this->partialMock(AnnualRecapService::class)->shouldReceive('getDashboardCardState')
        ->andReturn(['year' => 2026, 'show' => false], ['year' => 2026, 'show' => true]);

    $this->artisan('recap:email-2026', $options + ['--yes' => true])
        ->expectsOutputToContain('must register the 2026 recap')->assertFailed();
    $this->artisan('recap:email-2026', $options + ['--yes' => true, '--reviewed' => 'wrong'])
        ->expectsOutputToContain('copy digest from the reviewed preview')->assertFailed();

    $this->assertDatabaseCount('announcements', 0);
    Mail::assertNothingSent();
});

it('includes December 31 activity and excludes January 1 of the following year', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 10:00', 'America/Toronto'));
    $lastDay = User::factory()->create(['preferred_locale' => 'fr']);
    recapEmailLog($lastDay, '2026-12-31');
    recapEmailLog(User::factory()->create(), '2027-01-01');

    $preview = app(RecapEmailCampaign::class)->preview(now());

    expect($preview)->toMatchArray(['eligible_total' => 1, 'fr' => 1, 'no_qualifying_log' => 1]);
    expect(app(AnnualRecapService::class)->getRecap($lastDay, 2026)['total_chapters_read'])->toBe(1);
});

it('authorizes one unpublished audience and keeps the campaign out of ordinary processing', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    $reader = User::factory()->create(['preferred_locale' => 'fr']);
    recapEmailLog($reader, '2026-01-01');

    authorizeRecapEmail();
    $reader->update(['preferred_locale' => 'en']);
    recapEmailLog(User::factory()->create(), '2026-04-01');
    authorizeRecapEmail();
    $this->artisan('announcements:send-published-emails')->assertSuccessful();
    $campaign = app(RecapEmailCampaign::class)->find();

    expect($campaign->is_draft)->toBeTrue();
    expect($campaign->emailDeliveries()->sole()->recipient_locale)->toBe('fr');
    $this->get(route('announcements.show', $campaign->slug))->assertNotFound();
    Mail::assertNothingSent();
});

it('uses the saved language for both variants and rechecks consent before transport handoff', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    $french = User::factory()->create(['preferred_locale' => 'fr']);
    $english = User::factory()->create(['preferred_locale' => null]);
    $unsubscribed = User::factory()->create();
    foreach ([$french, $english, $unsubscribed] as $reader) {
        recapEmailLog($reader, '2026-01-01');
    }

    authorizeRecapEmail();
    $unsubscribed->update(['marketing_emails_opted_out_at' => now()]);
    $french->update(['preferred_locale' => 'en']);
    $this->artisan('recap:email-2026', ['action' => 'process', '--yes' => true])->assertSuccessful();
    $this->artisan('recap:email-2026', ['action' => 'process', '--yes' => true])->assertSuccessful();

    $deliveries = app(RecapEmailCampaign::class)->find()->emailDeliveries();
    expect((clone $deliveries)->whereNotNull('sent_at')->count())->toBe(2);
    expect((clone $deliveries)->whereBelongsTo($unsubscribed)->sole()->skipped_at)->not->toBeNull();
    Mail::assertSentCount(2);
    $sentFrench = Mail::sent(AnnouncementEmail::class, fn (AnnouncementEmail $mail) => $mail->hasTo($french->email))->sole();
    $sentEnglish = Mail::sent(AnnouncementEmail::class, fn (AnnouncementEmail $mail) => $mail->hasTo($english->email))->sole();
    expect($sentEnglish->envelope()->subject)->toBe('Your 2026 reading recap is ready');
    expect($sentFrench->envelope()->subject)->toBe('Votre bilan de lecture 2026 est prêt');
    $teaserPath = 'images/recap-2026-email-teaser.png';
    expect(public_path($teaserPath))->toBeFile();
    $sentEnglish->assertSeeInOrderInHtml(['Your 2026 reading recap is ready</h1>', asset($teaserPath), 'Look back on your Bible reading'], false)
        ->assertDontSeeInText($teaserPath);
    $sentFrench->assertSeeInOrderInHtml(['Votre bilan de lecture 2026 est prêt</h1>', asset($teaserPath), 'Revenez sur vos lectures'], false)
        ->assertDontSeeInText($teaserPath);
    $sentFrench->assertSeeInHtml('Voir mon bilan')->assertSeeInHtml(url('/recap/2026'))
        ->assertSeeInHtml('Se désabonner des courriels marketing')->assertSeeInText(url('/recap/2026'));
    expect($sentFrench->headers()->text)->toBe([
        'List-Unsubscribe' => "<{$sentFrench->oneClickUnsubscribeUrl}>",
        'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
    ]);
    $this->post($sentFrench->oneClickUnsubscribeUrl, ['List-Unsubscribe' => 'One-Click'])->assertNoContent();
    expect($french->fresh()->marketing_emails_opted_out_at)->not->toBeNull();
});

it('defers when other automated mail exhausts capacity and closes overflow at the deadline', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    Http::preventStrayRequests();
    Http::fake(['https://api.brevo.com/v3/account' => Http::response([
        'plan' => [['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 300]],
    ])]);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp-relay.brevo.com', 'services.brevo.capacity_api_key' => 'fake-key']);
    recapEmailLog(User::factory()->create(), '2026-01-01');
    DB::table('automated_email_reservations')->insert(array_fill(0, 200, [
        'purpose' => 'onboarding-reminder', 'reserved_at' => now()->utc(),
    ]));

    authorizeRecapEmail();
    $this->artisan('recap:email-2026', ['action' => 'process', '--yes' => true])->assertSuccessful();
    $delivery = AnnouncementEmailDelivery::query()->sole();
    expect($delivery->attempt_count)->toBe(0);
    expect($delivery->next_attempt_at)->not->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-12-22 18:00', 'America/Toronto'));
    $this->artisan('recap:email-2026', ['action' => 'process', '--yes' => true])->assertSuccessful();

    expect($delivery->fresh()->failure_reason)->toBe('Recap campaign delivery window closed.');
    expect(app(RecapEmailCampaign::class)->find()->email_broadcast_completed_at)->not->toBeNull();
    Mail::assertNothingSent();
});

it('honors an unsubscribe recorded while the provider capacity check is in progress', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    $reader = User::factory()->create();
    recapEmailLog($reader, '2026-01-01');
    authorizeRecapEmail();
    Mail::fake();
    Http::preventStrayRequests();
    Http::fake(['https://api.brevo.com/v3/account' => function () use ($reader) {
        $reader->update(['marketing_emails_opted_out_at' => now()]);

        return Http::response(['plan' => [['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 300]]]);
    }]);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp-relay.brevo.com', 'services.brevo.capacity_api_key' => 'fake-key']);

    $this->artisan('recap:email-2026', ['action' => 'process', '--yes' => true])->assertSuccessful();

    expect(AnnouncementEmailDelivery::query()->sole()->failure_reason)->toBe('Recipient opted out before delivery.');
    Mail::assertNothingSent();
});

it('retries an explicit transient failure with the same message ID and holds uncertain outcomes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    recapEmailLog(User::factory()->create(), '2026-01-01');
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail();
    $firstMessageId = null;
    Mail::shouldReceive('to->send')->once()->withArgs(function (AnnouncementEmail $mail) use (&$firstMessageId): bool {
        $firstMessageId = $mail->delivery->message_id;

        return true;
    })->andThrow(new UnexpectedResponseException('Try again', 451));
    Mail::shouldReceive('to->send')->once()->andThrow(new TransportException('Disconnected'));
    Mail::shouldReceive('to->send')->once()->withArgs(fn (AnnouncementEmail $mail): bool => $mail->delivery->attempt_count === 2)
        ->andReturnNull();

    $this->artisan('recap:email-2026', ['action' => 'process', '--yes' => true])->assertSuccessful();
    $this->travel(5)->minutes();
    $this->artisan('recap:email-2026', ['action' => 'process', '--yes' => true])->assertSuccessful();

    expect(AnnouncementEmailDelivery::query()->whereNotNull('sent_at')->sole()->message_id)->toBe($firstMessageId);
    expect(AnnouncementEmailDelivery::query()->whereNotNull('uncertain_at')->sole()->attempt_count)->toBe(1);
});

it('returns a signed-out email reader to the 2026 recap URL after password sign-in', function () {
    $user = User::factory()->create();

    $this->get('/recap/2026')->assertRedirect(route('login'))->assertSessionHas('url.intended', url('/recap/2026'));
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect(url('/recap/2026'));
    $this->assertAuthenticatedAs($user);
});

it('returns a signed-out email reader to the 2026 recap URL after Google sign-in', function () {
    $user = User::factory()->create(['google_subject' => 'recap-reader']);
    Socialite::fake('google', SocialiteUser::fake([
        'id' => $user->google_subject,
        'email' => $user->email,
        'name' => $user->name,
    ]));

    $this->get('/recap/2026')->assertRedirect(route('login'));
    $this->get('/auth/google/callback')->assertRedirect(url('/recap/2026'));
    $this->assertAuthenticatedAs($user);
});

it('freezes the audience at authorization and opens manual processing at the approved start', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'America/Toronto'));
    Mail::fake();
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail();
    $campaign = app(RecapEmailCampaign::class)->find();
    $run = ['action' => 'process', '--yes' => true];

    $this->travelTo(CarbonImmutable::parse('2026-12-22 09:59:59', 'America/Toronto'));
    recapEmailLog(User::factory()->create(), '2026-01-01');
    $this->artisan('recap:email-2026', $run)->assertFailed();
    Mail::assertNothingSent();
    expect($campaign->email_broadcast_authorized_at->setTimezone('America/Toronto')->format('m-d H:i'))->toBe('12-21 12:00');
    expect($campaign->emailDeliveries()->sole()->attempt_count)->toBe(0);

    $this->travel(1)->second();
    $this->artisan('recap:email-2026', $run)->assertSuccessful();
    Mail::assertSentCount(1);
});

it('stops a batch when capacity checking reaches the deadline and accounts for the remaining audience', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 17:59:59', 'America/Toronto'));
    Mail::fake();
    recapEmailLog(User::factory()->create(), '2026-01-01');
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail();
    Http::preventStrayRequests();
    Http::fake(['https://api.brevo.com/v3/account' => function () {
        $this->travel(1)->second();

        return Http::response(['plan' => [['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 300]]]);
    }]);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp-relay.brevo.com', 'services.brevo.capacity_api_key' => 'fake-key']);

    $this->artisan('recap:email-2026', ['action' => 'process', '--yes' => true])->assertSuccessful();

    $deliveries = AnnouncementEmailDelivery::query()->get();
    expect($deliveries->pluck('attempt_count')->all())->toBe([0, 0]);
    expect($deliveries->whereNotNull('skipped_at'))->toHaveCount(2);
    Mail::assertNothingSent();
});

it('resumes the same authorized window in a second batch without resubmitting the first batch', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    User::factory()->count(101)->has(ReadingLog::factory()->state(['date_read' => '2026-01-01']))->create();
    authorizeRecapEmail();
    $run = ['action' => 'process', '--yes' => true];

    $this->artisan('recap:email-2026', $run)->assertSuccessful();
    Mail::assertSentCount(100);

    $this->travel(1)->hour();
    $this->artisan('recap:email-2026', $run)->assertSuccessful();

    Mail::assertSentCount(101);
    $campaign = app(RecapEmailCampaign::class)->find();
    expect($campaign->emailDeliveries()->where('attempt_count', 1)->whereNotNull('sent_at')->count())->toBe(101);
    expect($campaign->email_broadcast_completed_at)->not->toBeNull();
});

function announcementEmailScheduledEvent(): Event
{
    // A new scheduler invocation builds a fresh task list.
    app()->forgetInstance(Schedule::class);
    Illuminate\Support\Facades\Schedule::clearResolvedInstance(Schedule::class);
    require base_path('routes/console.php');

    return collect(app(Schedule::class)->events())
        ->sole(fn (Event $event) => str_contains($event->command ?? '', 'announcements:send-published-emails'));
}

it('schedules only opted-in campaigns and drains multiple batches at the approved start', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 09:00', 'America/Toronto'));
    Mail::fake();
    $event = announcementEmailScheduledEvent();
    expect(app(RecapEmailSchedule::class)->dueCampaign())->toBeNull();
    User::factory()->count(101)->has(ReadingLog::factory()->state(['date_read' => '2026-01-01']))->create();
    authorizeRecapEmail(start: null, end: null, scheduled: true);
    $campaign = app(RecapEmailCampaign::class)->find();
    expect($campaign->ends_at->copy()->setTimezone('America/Toronto')->toIso8601String())->toBe('2026-12-27T10:00:00-05:00');
    expect(app(RecapEmailSchedule::class)->dueCampaign())->toBeNull();
    $this->artisan('recap:email-2026', ['action' => 'scheduled'])->assertSuccessful();
    Mail::assertNothingSent();

    $this->travel(1)->hour();
    expect($event->isDue(app()))->toBeTrue();
    expect(app(RecapEmailSchedule::class)->dueCampaign())->not->toBeNull();
    $lock = Cache::lock(AnnouncementEmailDeliveryService::PROCESSING_LOCK, 1200);
    expect($lock->get())->toBeTrue();
    try {
        $this->artisan('recap:email-2026', ['action' => 'scheduled'])
            ->expectsOutputToContain('processing_already_running')->assertSuccessful();
        Mail::assertNothingSent();
    } finally {
        $lock->release();
    }

    $event->finish(app(), 0);

    Mail::assertSentCount(101);
    expect(app(RecapEmailSchedule::class)->dueCampaign())->toBeNull();
    expect(app(RecapEmailCampaign::class)->find()->email_broadcast_completed_at)->not->toBeNull();
});

it('leaves manual authorization out of the scheduler', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail();

    expect(app(RecapEmailSchedule::class)->dueCampaign())->toBeNull();
    $this->artisan('recap:email-2026', ['action' => 'scheduled'])->assertSuccessful();

    Mail::assertNothingSent();
});

it('waits for a later tick when capacity pauses the whole campaign and shows the wait in Admin', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    Http::preventStrayRequests();
    $plan = fn (int $credits): array => ['plan' => [['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => $credits]]];
    Http::fake(['https://api.brevo.com/v3/account' => Http::sequence()->push($plan(100))->push($plan(300))->push($plan(300))]);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp-relay.brevo.com', 'services.brevo.capacity_api_key' => 'fake-key', 'mail.admin_address' => 'admin@example.com']);
    $admin = User::factory()->create(['email' => 'admin@example.com']);
    $recipient = User::factory()->create();
    recapEmailLog($recipient, '2026-01-01');
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail(scheduled: true);

    $this->artisan('recap:email-2026', ['action' => 'scheduled'])->assertSuccessful();
    expect(app(RecapEmailSchedule::class)->dueCampaign())->toBeNull();
    Mail::assertNothingSent();
    $this->actingAs($admin)->get('/admin')->assertOk()
        ->assertSee('Waiting to resume')->assertSee('preserving account-email headroom')
        ->assertSee('Dec 22, 11:00 am')->assertDontSee($recipient->email);
    $this->actingAs($recipient)->get('/admin')->assertForbidden();

    $this->travel(1)->hour();
    expect(app(RecapEmailSchedule::class)->dueCampaign())->not->toBeNull();
    $this->artisan('recap:email-2026', ['action' => 'scheduled'])->assertSuccessful();

    Mail::assertSentCount(2);
    $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Processing completed');
});

it('reconciles at the deadline without sending', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail(start: null, end: null, scheduled: true);

    $this->travelTo(CarbonImmutable::parse('2026-12-27 10:00', 'America/Toronto'));
    expect(app(RecapEmailSchedule::class)->dueCampaign())->not->toBeNull();
    $this->artisan('recap:email-2026', ['action' => 'scheduled'])->assertSuccessful();

    expect(AnnouncementEmailDelivery::query()->sole()->skipped_at)->not->toBeNull();
    Mail::assertNothingSent();
});

it('removes the recap from the schedule at the cutoff even if reconciliation never ran', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail(start: null, end: null, scheduled: true);

    $this->travelTo(CarbonImmutable::parse('2026-12-28 10:00', 'America/Toronto'));
    expect(app(RecapEmailSchedule::class)->dueCampaign())->toBeNull();
    announcementEmailScheduledEvent()->finish(app(), 0);
    $this->artisan('recap:email-2026', ['action' => 'scheduled'])
        ->expectsOutputToContain('nothing_due')->assertSuccessful();

    expect(AnnouncementEmailDelivery::query()->sole()->skipped_at)->toBeNull();
    Mail::assertNothingSent();
});

it('leaves additional deliveries for a later tick after the scheduled run budget elapses', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    Http::preventStrayRequests();
    Http::fake(['https://api.brevo.com/v3/account' => function () {
        test()->travel(2)->minutes();

        return Http::response(['plan' => [['type' => 'free', 'creditsType' => 'sendLimit', 'credits' => 300]]]);
    }]);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp-relay.brevo.com', 'services.brevo.capacity_api_key' => 'fake-key']);
    recapEmailLog(User::factory()->create(), '2026-01-01');
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail(scheduled: true);

    $this->artisan('recap:email-2026', ['action' => 'scheduled'])->assertSuccessful();

    Mail::assertSentCount(1);
    expect(AnnouncementEmailDelivery::query()->whereNull('sent_at')->sole()->attempt_count)->toBe(0);
});

it('records a failed scheduled preflight without attempting a delivery', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    Mail::fake();
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail(scheduled: true);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp-relay.brevo.com', 'services.brevo.capacity_api_key' => null]);
    $reporter = $this->mock(OperationalFailureReporter::class);
    $reporter->shouldReceive('reportRecapEmailPreflightFailure')->once();

    $this->artisan('recap:email-2026', ['action' => 'scheduled'])->assertSuccessful();

    expect(AnnouncementEmailDelivery::query()->sole()->attempt_count)->toBe(0);
    expect(app(RecapEmailCampaign::class)->find()->recap_email_wait_reason)->toBe('Brevo capacity access is not configured.');
    Mail::assertNothingSent();
});

it('rejects reauthorization when the reviewed copy differs from the frozen copy', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));
    recapEmailLog(User::factory()->create(), '2026-01-01');
    authorizeRecapEmail(scheduled: true);
    $campaign = app(RecapEmailCampaign::class)->find();
    $oldCopy = str_replace('Your 2026 reading recap is ready', 'Previously approved subject', $campaign->content);
    $campaign->update(['content' => $oldCopy]);
    $original = $campaign->fresh()->getAttributes();
    $digest = app(RecapEmailCampaign::class)->preview(now())['copy_digest'];

    $this->artisan('recap:email-2026', [
        'action' => 'authorize', '--scheduled' => true, '--yes' => true, '--live-recap-verified' => true,
        '--from' => '2026-12-22 10:00', '--until' => '2026-12-22 18:00', '--reviewed' => $digest,
    ])->expectsOutputToContain('The reviewed copy differs from the already authorized copy.')->assertFailed();

    expect($campaign->fresh()->getAttributes())->toBe($original)
        ->and($campaign->emailDeliveries()->count())->toBe(1);
});

it('rejects a scheduled deadline with no hourly reconciliation slot before cutoff', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 10:00', 'America/Toronto'));

    $this->artisan('recap:email-2026', [
        'action' => 'authorize', '--scheduled' => true, '--yes' => true, '--until' => '2026-12-28 09:30',
    ])->expectsOutputToContain('The deadline must allow an hourly reconciliation run')->assertFailed();

    expect(app(RecapEmailCampaign::class)->find())->toBeNull();
});
