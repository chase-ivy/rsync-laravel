<?php

/*
| Bill reminders (see App\Support\BillReminders and `php artisan bills:remind`).
|
| BILL_REMIND_DAYS: how many days before the due date the tenant is reminded, comma separated.
| "7,1" = a reminder a week before and another the day before. Use "14,7,1" for two weeks' notice.
| On the due day and once after it (overdue) a reminder is always sent.
*/
return [
    'remind_days' => array_values(array_unique(array_filter(
        array_map('intval', explode(',', (string) env('BILL_REMIND_DAYS', '7,1'))),
        fn (int $d) => $d > 0 && $d <= 60,
    ))) ?: [7, 1],

    // Optional: run the daily job on the first landlord or tenant page visit of the day. OFF by default:
    // under Apache mod_php the browser keeps waiting until the job (and its emails) finish, so that first
    // visit can take a minute. Prefer the free outside scheduler (cron_token below).
    'run_on_visit' => (bool) env('BILLS_RUN_ON_VISIT', false),

    // POST /cron/bills with the header "Authorization: Bearer <token>" runs the daily job (for a free outside
    // scheduler such as cron-job.org or a GitHub Actions schedule). Empty = the address does not exist (404).
    'cron_token' => (string) env('BILLS_CRON_TOKEN', ''),
];
