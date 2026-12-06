<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\BillNotice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The daily job behind `php artisan bills:remind`.
 *
 *  1. Makes the rent bill of every running contract whose next rent day is inside the reminder window.
 *  2. Reminds each tenant about their unpaid bills (a week before, the day before, on the day, once when late).
 *  3. Tells each landlord ONE notice about their tenants' bills: what is coming up, and what is overdue.
 *
 * Safe to run more than once a day or to miss a day: every reminder is remembered on the bill (reminders_sent),
 * and a bill that missed a step gets the closest current one, once.
 * Bills the tenant already reported as paid, paid bills, and contracts that ended get nothing.
 *
 * What starts it (docs/BILLS.md): the scheduler (`php artisan schedule:work` or a cron running `schedule:run`),
 * a Render Cron Job or any daily caller of `php artisan bills:remind`, POST /cron/bills with BILLS_CRON_TOKEN,
 * and, so the free Render plan works with no cron at all, the first landlord or tenant page visit of the day
 * (runOncePerDay, BILLS_RUN_ON_VISIT=true).
 */
class BillReminders
{
    /** @return array{rent_created: int, tenant_notices: int, landlord_notices: int, contracts_ended: int, removed: int} */
    public static function run(?Carbon $now = null): array
    {
        $today = Carbon::parse(($now ?? now('Asia/Manila'))->toDateString());
        $remindDays = self::remindDays();
        $furthest = max($remindDays);
        $firstStage = 'lead_' . $furthest;

        // Contracts whose early-end day has come end first, so no rent bill is made for after their last day.
        $ended = Terminations::endDue($today);
        $stats = ['rent_created' => self::makeRentBills($today, $furthest), 'tenant_notices' => 0, 'landlord_notices' => 0, 'contracts_ended' => $ended];
        // Phase A: the retention rules of the Privacy notice (old reset codes, read notices, old inquiries).
        $stats['removed'] = array_sum(Retention::purge());

        $bills = Bill::with(['tenancy.user', 'tenancy.room.owner'])
            ->where('status', Bill::UNPAID)
            ->where('due_date', '<=', $today->copy()->addDays($furthest)->toDateString())
            ->whereHas('tenancy', fn ($q) => $q->where('status', 'Active'))
            ->orderBy('due_date')->orderBy('bill_id')
            ->get();

        $forLandlords = [];   // owner_id => ['owner' => User, 'upcoming' => Bill[], 'overdue' => Bill[]]
        foreach ($bills as $bill) {
            $days = $bill->daysLeft($today);
            $stage = Bill::stageFor($days, $remindDays);
            $tenant = $bill->tenancy?->user;
            if ($stage === null || $bill->hasReminded($stage) || ! $tenant) {
                continue;
            }

            $kind = $days < 0 ? BillNotice::OVERDUE : ($days === 0 ? BillNotice::DUE_TODAY : BillNotice::UPCOMING);
            if (! BillNotifier::now($tenant, BillNotice::forBill($bill, $kind, 'tenant', $days))) {
                continue;   // not saved: try again tomorrow
            }
            $bill->markReminded($stage);
            $stats['tenant_notices']++;

            // The landlord hears when a bill first comes into view and when it turns overdue (not on every step).
            $owner = $bill->tenancy?->room?->owner;
            if ($owner && ($stage === $firstStage || $stage === 'overdue')) {
                $forLandlords[$owner->user_id]['owner'] = $owner;
                $forLandlords[$owner->user_id][$stage === 'overdue' ? 'overdue' : 'upcoming'][] = $bill;
            }
        }

        foreach ($forLandlords as $group) {
            foreach (['upcoming' => BillNotice::DIGEST_UPCOMING, 'overdue' => BillNotice::DIGEST_OVERDUE] as $key => $kind) {
                $list = $group[$key] ?? [];
                if (! $list) {
                    continue;
                }
                $total = array_sum(array_map(fn (Bill $b) => (float) $b->amount, $list));
                BillNotifier::now($group['owner'], BillNotice::digest($kind, count($list), $total, $furthest));
                $stats['landlord_notices']++;
            }
        }

        return $stats;
    }

    /** Cache key: the last day (Manila) the run finished. */
    public const LAST_RUN_KEY = 'bills:last-run';

    /**
     * Called by the landlord and tenant pages: when today's run has not happened yet, it runs once,
     * AFTER the page was sent (the visitor never waits for it). A lock keeps two visits from running it together.
     * Never throws. Off with BILLS_RUN_ON_VISIT=false (for example when a real cron runs `bills:remind`).
     */
    public static function runOncePerDay(): void
    {
        if (! config('bills.run_on_visit')) {
            return;
        }
        $day = now('Asia/Manila')->toDateString();
        try {
            if (Cache::get(self::LAST_RUN_KEY) === $day) {
                return;
            }
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        app()->terminating(function () use ($day) {
            try {
                $lock = Cache::lock('bills:running', 600);
                if (! $lock->get()) {
                    return;   // another visit is running it right now
                }
                try {
                    if (Cache::get(self::LAST_RUN_KEY) !== $day) {
                        self::run();
                        Cache::put(self::LAST_RUN_KEY, $day, now()->addDays(2));
                    }
                } finally {
                    $lock->release();
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** The configured "days before" steps, biggest first (a safe default when the setting is empty). */
    public static function remindDays(): array
    {
        $days = array_values(array_unique(array_filter(array_map('intval', (array) config('bills.remind_days', [7, 1])), fn (int $d) => $d > 0)));
        rsort($days);

        return $days ?: [7, 1];
    }

    /**
     * The rent bill for each running contract's next rent day, once that day is within $furthest days.
     * Same "next rent day" the tenant's pages show (TenantAttention::nextDue: the contract's last day is not a rent day,
     * so Dec 1 to Jan 1 is one month of rent, not two). Returns how many bills were made.
     */
    public static function makeRentBills(Carbon $today, int $furthest): int
    {
        $made = 0;
        $contracts = Tenancy::with('room:room_id,room_name,price')
            ->where('status', 'Active')->whereNotNull('start_date')->whereNotNull('end_date')
            ->get();

        foreach ($contracts as $c) {
            $due = TenantAttention::nextDue($c, $today);
            $amount = (float) ($c->monthly_rent ?? $c->room?->price ?? 0);
            if (! $due || $amount <= 0 || (int) round($today->diffInDays($due, false)) > $furthest) {
                continue;
            }
            $bill = Bill::firstOrCreate(
                ['tenancy_id' => $c->tenant_id, 'type' => 'rent', 'due_date' => $due->toDateString()],
                ['amount' => $amount, 'status' => Bill::UNPAID],
            );
            if ($bill->wasRecentlyCreated) {
                $made++;
            }
        }

        return $made;
    }
}
