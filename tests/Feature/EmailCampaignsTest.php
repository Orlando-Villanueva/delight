<?php

use App\Models\Announcement;
use App\Models\AnnouncementEmailDelivery;
use App\Models\User;

beforeEach(function () {
    config(['mail.admin_address' => 'operator@example.test']);
});

it('protects the monitor and shows the empty state only to admins', function () {
    $this->get('/admin/email-campaigns')->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get('/admin/email-campaigns')->assertForbidden();
    $this->actingAs(User::factory()->create(['email' => config('mail.admin_address')]))
        ->get('/admin/email-campaigns')->assertOk()->assertSee('awaiting authorization');
});

it('opens the recap first and scopes diagnostics to the chosen campaign and outcome', function () {
    $this->travelTo(now()->parse('2026-12-22 16:00:00'));
    $this->actingAs(User::factory()->create(['email' => config('mail.admin_address')]));
    $recap = Announcement::factory()->create([
        'title' => 'Your 2026 reading recap is ready',
        'slug' => '2026-recap-email-campaign',
        'is_draft' => true,
        'is_recap_email_campaign' => true,
        'recap_email_scheduled' => true,
        'email_broadcast_authorized_at' => now()->subDay(),
        'email_audience_finalized_at' => now()->subDay(),
        'starts_at' => now()->subHour(),
        'ends_at' => now()->addDays(4),
    ]);
    $recap->forceFill(['recap_email_last_run_at' => now(), 'recap_email_resume_at' => now()->addHour(),
        'recap_email_wait_reason' => 'Waiting for the shared 200-email rolling 24-hour allowance.'])->save();
    $rows = AnnouncementEmailDelivery::factory()->for($recap)->count(6)->sequence(
        ['recipient_locale' => 'en', 'sent_at' => now(), 'attempt_count' => 1],
        ['recipient_locale' => 'fr', 'failed_at' => now(), 'attempt_count' => 3, 'failure_reason' => 'SMTP error private@example.test'],
        ['recipient_locale' => 'en', 'uncertain_at' => now(), 'attempt_count' => 1],
        ['recipient_locale' => 'fr', 'next_attempt_at' => now()->addHour()],
        ['recipient_locale' => 'es', 'skipped_at' => now(), 'failure_reason' => 'Recap campaign delivery window closed.'],
        ['next_attempt_at' => now()->subMinute()],
    )->create();
    $past = Announcement::factory()->create(['email_broadcast_completed_at' => now()->subWeek()]);
    AnnouncementEmailDelivery::factory()->for($past)->create(['sent_at' => now()->subWeek()]);
    $draft = Announcement::factory()->draft()->create();

    $this->get('/admin')->assertOk()->assertSee('/admin/email-campaigns');
    $this->get('/admin/email-campaigns')->assertOk()
        ->assertSee('Hourly scheduler')->assertSee('Waiting to resume')->assertSee('rolling 24-hour allowance')
        ->assertSeeInOrder(['Next eligible run', 'Dec 22, 2026, 12:00 pm', '1 of 6 submitted to transport', '4 of 6 handled'])
        ->assertSeeInOrder(['EN', '2 included', '2 handled', '1 submitted', 'FR', '2 included', '1 handled', '0 submitted', 'Unknown', '2 included', '1 handled', '0 submitted'])
        ->assertSee('Recorded retry time')->assertSee('1 deferred')->assertSee('1 expired')
        ->assertSee('Dec 28, 2026, 10:00 am')->assertSee('email-attributed returns are unavailable')
        ->assertDontSee('private@example.test')->assertDontSee($rows[0]->recipient_email)
        ->assertDontSee($draft->title);
    $this->get('/admin/email-campaigns?outcome=deferred')->assertOk()
        ->assertSee('1 of 6 submitted to transport')->assertSee('2 included')->assertSee("#{$rows[3]->id} · Pending")->assertDontSee("#{$rows[5]->id} · Pending");
    $this->get('/admin/email-campaigns?outcome=expired')->assertOk()
        ->assertSee("#{$rows[4]->id} · Skipped")->assertDontSee('Recorded retry time');
    $this->get("/admin/email-campaigns?campaign={$past->id}")->assertOk()
        ->assertSee('Language unavailable')->assertSee('1 of 1 handled')->assertSee('Final totals')->assertDontSee('Scheduler cutoff');
    $this->get("/admin/email-campaigns?campaign={$draft->id}")->assertNotFound();
});

it('keeps the campaign and outcome selected across pages of delivery records', function () {
    $this->actingAs(User::factory()->create(['email' => config('mail.admin_address')]));
    $campaign = Announcement::factory()->create();
    $rows = AnnouncementEmailDelivery::factory()->for($campaign)->count(21)->create(['failed_at' => now()]);
    $url = "/admin/email-campaigns?campaign={$campaign->id}&outcome=failed";
    $this->get($url)->assertOk()->assertSee($url.'&page=2')->assertDontSee("#{$rows[20]->id} · Failed");
    $this->get($url.'&page=2')->assertOk()->assertSee("#{$rows[20]->id} · Failed")->assertSee('Previous records');
});

it('distinguishes missing historical evidence from zero submissions while the recap awaits authorization', function () {
    Announcement::factory()->create(['sent_via_email_at' => now()->subYear()]);
    $this->actingAs(User::factory()->create(['email' => config('mail.admin_address')]))
        ->get('/admin/email-campaigns')->assertOk()->assertSee('awaiting authorization')
        ->assertSee('Language unavailable')->assertSee('Recorded send')->assertSee('Recipient outcomes are unavailable')
        ->assertDontSee('0 of 0 handled');
});

it('identifies capacity deferrals without exposing arbitrary errors or treating elapsed waits as active', function () {
    $this->actingAs(User::factory()->create(['email' => config('mail.admin_address')]));
    $campaign = Announcement::factory()->create(['email_broadcast_authorized_at' => now()->subDay()]);
    AnnouncementEmailDelivery::factory()->for($campaign)->count(3)->sequence(
        ['next_attempt_at' => now()->addHour(), 'failure_reason' => 'Brevo capacity access is not configured.'],
        ['next_attempt_at' => now()->subHour(), 'failure_reason' => 'Waiting for the shared 200-email rolling 24-hour allowance.'],
        ['next_attempt_at' => now()->addHour(), 'failure_reason' => 'SMTP error private@example.test'],
    )->create();

    $this->get('/admin/email-campaigns')->assertOk()
        ->assertSee('Capacity check failed')->assertSee('Previous capacity wait')
        ->assertDontSee('private@example.test');
    $this->get('/admin/email-campaigns?outcome=deferred')->assertOk()
        ->assertSee('Capacity check failed')->assertDontSee('Previous capacity wait');
});

it('shows zero retained totals for a completed manual recap with no remaining records', function () {
    Announcement::factory()->create([
        'is_recap_email_campaign' => true,
        'recap_email_scheduled' => false,
        'starts_at' => now()->subDays(2),
        'ends_at' => now()->subDay(),
        'email_broadcast_authorized_at' => now()->subDays(3),
        'email_audience_finalized_at' => now()->subDays(3),
        'email_broadcast_completed_at' => now()->subDay(),
    ]);

    $this->actingAs(User::factory()->create(['email' => config('mail.admin_address')]))
        ->get('/admin/email-campaigns')->assertOk()->assertSee('Manual processing')
        ->assertSee('Delivery window closed')->assertSee('0 of 0 handled')
        ->assertSee('Final totals for retained records')->assertDontSee('Recipient outcomes are unavailable');
});

it('does not promise automatic processing for a future manual recap', function () {
    Announcement::factory()->create([
        'is_recap_email_campaign' => true,
        'recap_email_scheduled' => false,
        'starts_at' => now()->addDay(),
        'ends_at' => now()->addDays(2),
        'email_broadcast_authorized_at' => now(),
        'email_audience_finalized_at' => now(),
    ]);

    $this->actingAs(User::factory()->create(['email' => config('mail.admin_address')]))
        ->get('/admin/email-campaigns')->assertOk()
        ->assertSee('Manual processing')->assertSee('Awaiting delivery window')->assertDontSee('Scheduled');
});
