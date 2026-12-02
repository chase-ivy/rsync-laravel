<?php

namespace App\Console\Commands;

use App\Support\BillReminders;
use Illuminate\Console\Command;

/**
 * php artisan bills:remind — the daily bill job (see App\Support\BillReminders). Scheduled in routes/console.php.
 * Safe to run again at any time: reminders already sent are never sent twice.
 */
class SendBillReminders extends Command
{
    protected $signature = 'bills:remind';

    protected $description = 'Make rent bills and send tenants and landlords their bill reminders';

    public function handle(): int
    {
        $r = BillReminders::run();
        $this->info("Rent bills made: {$r['rent_created']}. Tenant notices: {$r['tenant_notices']}. Landlord notices: {$r['landlord_notices']}.");

        return self::SUCCESS;
    }
}
