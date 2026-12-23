<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('facility:send-pm-reminders')->dailyAt('08:00');
Schedule::command('facility:prune-idempotency-keys')->dailyAt('02:30');

