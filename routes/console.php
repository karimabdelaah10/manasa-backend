<?php

use App\Actions\Halaqas\AlertUnreported;
use App\Actions\Halaqas\AutoApproveReported;
use App\Actions\Halaqas\EscalatePostponements;
use App\Actions\Halaqas\RenewalAlerts;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Halaqa jobs (brief 097, part B). The `scheduler` container runs `schedule:work`.
 * Every job is idempotent (it marks what it did), so overlapping or repeated runs change nothing twice.
 */
Artisan::command('halaqas:auto-approve', function (AutoApproveReported $job) {
    $this->info('approved: '.$job());
})->purpose('Approve halaqas reported more than 48 hours ago (never unreported ones)');

Artisan::command('halaqas:alert-unreported', function (AlertUnreported $job) {
    $this->info('alerted: '.$job());
})->purpose('Alert the admins about halaqas nobody reported, at midnight at the end of the halaqa day');

Artisan::command('halaqas:escalate-postponements', function (EscalatePostponements $job) {
    $this->info('escalated: '.$job());
})->purpose('Escalate postponement requests still unanswered 2 hours before the halaqa');

Artisan::command('halaqas:renewal-alerts', function (RenewalAlerts $job) {
    $this->info('alerted: '.$job());
})->purpose('Tell the admins and the teacher a new batch is needed (2 halaqas left)');

Schedule::command('halaqas:escalate-postponements')->everyMinute()->withoutOverlapping(5);
Schedule::command('halaqas:alert-unreported')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('halaqas:auto-approve')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('halaqas:renewal-alerts')->everyTenMinutes()->withoutOverlapping(10);
