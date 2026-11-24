<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs the server's cron to call `php artisan schedule:run` every minute.
Schedule::command('wms:agreement-renewals')->dailyAt('08:00');
Schedule::command('wms:due-alerts')->dailyAt('08:15');
