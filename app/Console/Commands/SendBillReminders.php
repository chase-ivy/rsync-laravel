<?php

namespace App\Console\Commands;

use App\Support\BillReminders;
use Illuminate\Console\Command;

/**
 * php artisan bills:remind — the daily bill job (see App\Support\BillReminders). Scheduled in routes/console.php;
 * how to run it on Render: docs/BILLS.md.
 * Safe to run again at any time: reminders already sent are never sent twice.
 */
class SendBillReminders extends Command
{
    protected $signature = 'bills:remind';

    protected $description = 'Make rent bills and send tenants and landlords their bill reminders';

    public function handle(): int
    {
        $r = BillReminders::run();
        \Illuminate\Support\Facades\Cache::put(BillReminders::LAST_RUN_KEY, now('Asia/Manila')->toDateString(), now()->addDays(2));   // the page visits skip today
        $this->info("Rent bills made: {$r['rent_created']}. Tenant notices: {$r['tenant_notices']}. Landlord notices: {$r['landlord_notices']}. Contracts ended: {$r['contracts_ended']}. Old records removed: {$r['removed']}.");

        return self::SUCCESS;
    }
}
