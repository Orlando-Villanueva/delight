<?php

use App\Console\Commands\DispatchNativeReadingReminderPushes;
use App\Console\Commands\DispatchReadingReminderPushes;
use App\Console\Commands\ProcessNativeReadingReminderReceipts;
use App\Console\Commands\SendOnboardingReminders;
use App\Console\Commands\SendPublishedAnnouncementEmails;
use App\Services\RecapEmailCampaign;
use App\Services\RecapEmailSchedule;
use App\Services\SentryCheckInSanitizer;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command(SendOnboardingReminders::class)
    ->dailyAt('09:00')
    ->timezone(config('app.timezone'))
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command('churn:send-recovery')
    ->dailyAt('14:00')
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command(DispatchReadingReminderPushes::class)
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command(DispatchNativeReadingReminderPushes::class)
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping();

Schedule::command(ProcessNativeReadingReminderReceipts::class)
    ->everyFifteenMinutes()
    ->onOneServer()
    ->withoutOverlapping();

$announcementSchedule = Schedule::command(SendPublishedAnnouncementEmails::class)
    ->hourly()
    ->onOneServer()
    ->withoutOverlapping(30)
    ->runInBackground();

if (config('services.sentry.announcement_cron_enabled') && config('sentry.dsn')) {
    $announcementSchedule->sentryMonitor(SentryCheckInSanitizer::ANNOUNCEMENT_MONITOR_SLUG, updateMonitorConfig: false);
}

if (now()->lt(RecapEmailSchedule::cutoff())) {
    Schedule::command('recap:email-2026 scheduled')
        ->hourly()
        ->timezone(RecapEmailCampaign::TIMEZONE)
        ->when(fn (): bool => app(RecapEmailSchedule::class)->dueCampaign() !== null)
        ->onOneServer()
        ->withoutOverlapping(30)
        ->runInBackground();
}
