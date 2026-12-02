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
];
