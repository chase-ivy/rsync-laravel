<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Bills: rent bills are made and reminders go out once a day, at 8:00 AM Philippine time.
// (The live site needs a cron job for this: see docs/BILLS.md.)
Schedule::command('bills:remind')->dailyAt('08:00')->timezone('Asia/Manila');
