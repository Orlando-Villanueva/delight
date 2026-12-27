<?php

use App\Models\AnnualRecapMetric;
use App\Models\ChurnRecoveryCampaign;
use App\Models\ReadingLog;
use App\Models\User;
use App\Services\AdminGrowthService;
use App\Services\AnnualRecapService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    config(['mail.admin_address' => 'admin@example.com']);

    $this->travelTo(Carbon::create(2026, 2, 6, 12));
    $this->admin = User::factory()->create([
        'email' => 'admin@example.com',
    ]);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('can show the analytics dashboard for admins', function () {
    $now = now();
    Cache::flush();

    $userA = User::factory()->create([
        'created_at' => $now->copy()->subDays(2),
    ]);
    ReadingLog::factory()->for($userA)->create([
        'date_read' => $now->copy()->subDays(1)->toDateString(),
        'created_at' => $now->copy()->subDays(1),
        'updated_at' => $now->copy()->subDays(1),
    ]);

    $userB = User::factory()->create([
        'created_at' => $now->copy()->subHours(10),
    ]);
    ReadingLog::factory()->for($userB)->create([
        'date_read' => $now->copy()->subHours(2)->toDateString(),
        'created_at' => $now->copy()->subHours(2),
        'updated_at' => $now->copy()->subHours(2),
    ]);

    User::factory()->create([
        'created_at' => $now->copy()->subDay(),
    ]);

    ChurnRecoveryCampaign::factory()->for($userA)->create([
        'campaign_key' => 'reading_log_reengagement_v1',
        'last_touch_sent_at' => $now->copy()->subDay(),
        'observed_until' => $now->copy()->addDays(4),
    ]);
    AnnualRecapMetric::record(AnnualRecapService::VUE_RECAP_YEAR, 'native_handoff');
    AnnualRecapMetric::record(AnnualRecapService::VUE_RECAP_YEAR - 1, 'save_initiated');

    $response = $this->actingAs($this->admin)->get('/admin/analytics');

    $response->assertOk()
        ->assertSeeInOrder(['Weekly active readers', 'New / returning', 'Week-two retention', 'No eligible readers in this window', 'Cumulative signups among retained accounts'])
        ->assertSee('2026-02-04 to 2026-02-06 · 4 signups')
        ->assertSee('50.0%')
        ->assertSee('16.0h')
        ->assertSeeTextInOrder(['Provisional', 'Campaigns with a sent touch', '1', 'Reactivation recorded by cutoff', '0'])
        ->assertDontSee('Churn recovery is weak')
        ->assertDontSee('Weekly activity is low')
        ->assertSeeTextInOrder(['Native share handoffs', '1', 'Save initiations', '0'])
        ->assertDontSee($userA->email)
        ->assertDontSee('htmx.org');
});

it('can block non-admins from admin analytics', function () {
    $user = User::factory()->create([
        'email' => 'user@example.com',
    ]);

    $response = $this->actingAs($user)->get(route('filament.admin.pages.analytics'));

    $response->assertForbidden();
});

it('can redirect guests from admin analytics', function () {
    $response = $this->get(route('filament.admin.pages.analytics'));

    $response->assertRedirect(route('login'));
});

it('keeps snapshot tokens out of the interactive report', function () {
    config(['analytics.export_token' => 'snapshot-only']);
    $this->withToken('snapshot-only')->get('/admin/analytics')->assertRedirect(route('login'));
});

it('keeps the existing overview available if growth reporting fails', function () {
    $this->mock(AdminGrowthService::class)->shouldReceive('report')->once()->andThrow(new RuntimeException('private query details'));
    $this->actingAs($this->admin)->get('/admin/analytics')
        ->assertOk()->assertSee('Growth data is unavailable')
        ->assertSee('Current stats')->assertDontSee('private query details');
});

it('shows an empty chart state for accounts without signup timestamps', function () {
    $this->admin->forceFill(['created_at' => null])->saveQuietly();
    $this->actingAs($this->admin)->get('/admin/analytics')
        ->assertOk()->assertSee('No dated signups through today')->assertDontSee('<canvas', false);
});

it('keeps growth labels and data on the same reporting date across midnight', function () {
    config(['analytics.snapshot_timezone' => 'UTC']);
    $this->travelTo(Carbon::parse('2026-02-06 23:59:59 UTC'));
    ReadingLog::factory()->for($this->admin)->create(['date_read' => '2026-01-31']);

    $this->app->resolving(AdminGrowthService::class, function () {
        $this->travelTo(Carbon::parse('2026-02-07 00:00:01 UTC'));
    });

    $this->actingAs($this->admin)->get('/admin/analytics')
        ->assertOk()
        ->assertSeeTextInOrder(['Weekly active readers', '1', 'Jan 31 – Feb 6'])
        ->assertSee('2026-02-06 to 2026-02-06 · 1 signup');

    $this->get('/admin/analytics')
        ->assertOk()
        ->assertSeeTextInOrder(['Weekly active readers', '0', 'Feb 1 – Feb 7'])
        ->assertSee('2026-02-06 to 2026-02-07 · 1 signup');
});
