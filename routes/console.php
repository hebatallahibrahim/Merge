<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the server's cron to call `php artisan schedule:run` every minute.
// The tasks run in-process (Schedule::call) rather than Schedule::command:
// the live host disables proc_open, so a command run as a child process
// failed every morning (audit R-03, 2 December 2026).
Schedule::call(fn () => Artisan::call('wms:agreement-renewals'))
    ->name('wms:agreement-renewals')
    ->dailyAt('08:00');
Schedule::call(fn () => Artisan::call('wms:due-alerts'))
    ->name('wms:due-alerts')
    ->dailyAt('08:15');
