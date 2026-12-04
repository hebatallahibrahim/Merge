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

// pxlrbt/filament-excel (the CRS's Excel exports) schedules its daily
// clean-up as a command, which needs proc_open as well. Its entry is taken
// out and the same command runs in-process instead.
(function (): void {
    $this->events = array_values(array_filter(
        $this->events,
        fn ($event): bool => ! str_contains((string) $event->command, 'filament-excel:prune'),
    ));
})->call(app(Illuminate\Console\Scheduling\Schedule::class));

Schedule::call(fn () => Artisan::call('filament-excel:prune'))
    ->name('filament-excel:prune')
    ->daily();
