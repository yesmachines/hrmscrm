<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('events:sync-system')->dailyAt('00:05');
Schedule::command('benefits:expire-claim-forms')->dailyAt('00:10');
Schedule::command('documents:send-expiry-reminders')->dailyAt('08:00');
