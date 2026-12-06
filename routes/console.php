<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Bills: rent bills are made and reminders go out once a day, at 8:00 AM Philippine time.
// Needs something that runs `php artisan schedule:run` every minute (or `schedule:work`). Render's free plan has
// no cron, so the app also runs it on the first page visit of the day: see docs/BILLS.md.
Schedule::command('bills:remind')->dailyAt('08:00')->timezone('Asia/Manila')->withoutOverlapping();
