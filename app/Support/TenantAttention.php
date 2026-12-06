<?php

namespace App\Support;

use App\Models\Tenancy;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * "Needs your attention" on the tenant's My room page: a short list of things to do next, each with one button.
 * Built only from data the page already loaded (no extra queries). Every text is plain; the view escapes it.
 *
 * Each item: ['key', 'tone' => 'due'|'plain', 'icon', 'title', 'text', 'action', 'url'].
 */
class TenantAttention
{
    /** Rent shows up this many days before it is due. */
    public const SOON_DAYS = 3;

    /** A payment recorded up to this many days before a due date counts for that due date. */
    public const EARLY_DAYS = 7;

    /** At most this many bills in the list (the Payments page has them all). */
    public const MAX_BILLS = 2;

    /** At most this many repairs in the list (the Repairs page has them all). */
    public const MAX_REPAIRS = 2;

    /**
     * @param  Collection  $bookings  the tenant's Active tenancies (room loaded), oldest start first
     * @param  Collection  $payments  the tenant's payments (any status)
     * @param  Collection  $maintenance  the tenant's repair requests, newest first
     * @param  Collection  $applications  the tenant's applications, newest first
     * @param  array<int>  $archivedApps  applications that became a contract (no viewing any more)
     * @param  Collection|null  $bills  the tenant's unpaid / reported bills (App\Models\Bill), soonest first
     */
    public static function items(Collection $bookings, Collection $payments, Collection $maintenance, Collection $applications, array $archivedApps, ?CarbonInterface $today = null, ?Collection $bills = null): array
    {
        $today = Carbon::parse(($today ?? now('Asia/Manila'))->toDateString());
        $items = [];
        $peso = fn ($v) => '₱' . number_format((float) $v, 0);

        // Phase B: a tenant can rent several rooms. Every item says which contract it belongs to ('tenancy_id', null =
        // not about one room, like a viewing time), so each room button can show its own count.
        $roomUrl = fn (string $route, $b, string $hash = '') => route($route, $bookings->count() > 1 && $b ? ['room' => $b->tenant_id] : []) . $hash;

        // 1. Rent of each room: due today, late, or due within a few days, unless a payment was already recorded for it.
        $rentFor = [];
        foreach ($bookings as $b) {
            $mine = $payments->filter(fn ($p) => (int) ($p->tenancy_id ?? 0) === (int) $b->tenant_id
                || ($p->tenancy_id === null && $bookings->count() === 1));
            $rent = self::rentItem($b, $mine, $today, $peso, $roomUrl('tenant.payments', $b), $bookings->count() > 1);
            if ($rent) {
                $items[] = $rent;
                $rentFor[(int) $b->tenant_id] = true;
            }
        }

        // 1b. Bills from the landlord: late, or due within a few days, and not reported as paid yet.
        //     A rent bill is skipped when the rent line above already covers that room's rent.
        $dueBills = ($bills ?? collect())
            ->filter(fn ($b) => $b->status === \App\Models\Bill::UNPAID && $b->due_date && $b->daysLeft($today) <= self::SOON_DAYS)
            ->reject(fn ($b) => $b->type === 'rent' && isset($rentFor[(int) $b->tenancy_id]))
            ->take(self::MAX_BILLS * max(1, $bookings->count()));
        foreach ($dueBills as $bill) {
            $days = $bill->daysLeft($today);
            $when = match (true) {
                $days < 0 => 'was due on ' . $bill->due_date->format('M j'),
                $days === 0 => 'is due today',
                $days === 1 => 'is due tomorrow',
                default => 'is due in ' . $days . ' days',
            };
            $stay = $bookings->first(fn ($b) => (int) $b->tenant_id === (int) $bill->tenancy_id);
            $items[] = [
                'key' => 'bill-' . $bill->bill_id,
                'tenancy_id' => (int) $bill->tenancy_id,
                'tone' => 'due',
                'icon' => 'bx-receipt',
                'title' => ($days < 0 ? 'Bill late: ' : 'Bill due: ') . $bill->title(),
                'text' => '₱' . number_format((float) $bill->amount, fmod((float) $bill->amount, 1.0) === 0.0 ? 0 : 2) . ' for ' . ($bill->tenancy?->room?->room_name ?? 'your room') . ' ' . $when . '. Paid already? Tell ' . TenantRooms::landlordFirst($stay) . ' on the Payments page.',
                'action' => 'See bill',
                'url' => $roomUrl('tenant.payments', $stay, '#bill-' . $bill->bill_id),
            ];
        }

        // 2. Contracts the tenant has not accepted yet.
        foreach ($bookings as $b) {
            if (! $b->isAccepted()) {
                $items[] = [
                    'key' => 'contract-' . $b->tenant_id,
                    'tenancy_id' => (int) $b->tenant_id,
                    'tone' => 'due',
                    'icon' => 'bx-file',
                    'title' => 'Review and accept your contract',
                    'text' => 'Read the rental contract for ' . $b->room?->room_name . ' and accept it if everything is right.',
                    'action' => 'Review and accept',
                    'url' => route('contracts.show', $b->tenant_id),
                ];
            }
        }

        // 2b. The landlord asked to end a contract early: confirm it, or it ends after the notice period.
        foreach ($bookings as $b) {
            if ($b->termination_requested_at && $b->termination_requested_by === 'landlord' && ! $b->tenant_termination_confirmed_at) {
                $items[] = [
                    'key' => 'ending-' . $b->tenant_id,
                    'tenancy_id' => (int) $b->tenant_id,
                    'tone' => 'due',
                    'icon' => 'bx-calendar-x',
                    'title' => TenantRooms::landlordFirst($b, 'Your landlord') . ' asked to end the contract',
                    'text' => 'They asked to end the contract for ' . $b->room?->room_name . ' on ' . $b->termination_end_date?->format('M j, Y') . '. Read it and confirm, or it ends after the notice period.',
                    'action' => 'Read the request',
                    'url' => route('contracts.show', $b->tenant_id) . '#ending',
                ];
            }
        }

        // 3. Open repairs the landlord answered or started on.
        $repairs = $maintenance->filter(fn ($m) => $m->status === 'In Progress' || ($m->status === 'Pending' && filled($m->landlord_note)))
            ->take(self::MAX_REPAIRS * max(1, $bookings->count()));
        foreach ($repairs as $m) {
            $what = \Illuminate\Support\Str::limit(trim((string) $m->description), 70);
            $who = $m->room?->owner?->name ? self::firstName($m->room->owner->name) : 'Your landlord';
            $text = rtrim($what, '.') . '.';
            if (filled($m->landlord_note)) {
                $text .= ' ' . $who . ' replied: “' . \Illuminate\Support\Str::limit(trim((string) $m->landlord_note), 120) . '”';
            }
            $stay = $bookings->first(fn ($b) => (int) $b->room_id === (int) $m->room_id);
            $items[] = [
                'key' => 'repair-' . $m->request_id,
                'tenancy_id' => $stay ? (int) $stay->tenant_id : null,
                'tone' => 'plain',
                'icon' => 'bx-wrench',
                'title' => $m->status === 'In Progress' ? 'Your repair is in progress' : $who . ' replied about a repair',
                'text' => $text,
                'action' => 'See repair',
                'url' => $roomUrl('tenant.repairs', $stay, '#repair-' . $m->request_id),
            ];
        }

        // 4. A viewing time from the landlord that waits for the tenant's answer.
        foreach ($applications as $app) {
            if (! $app->isActive() || in_array((int) $app->application_id, $archivedApps, true) || ! $app->hasViewing() || $app->viewingIsPast()) {
                continue;
            }
            if ($app->viewingWaitsFor('tenant')) {
                $items[] = [
                    'key' => 'viewing-' . $app->application_id,
                    'tenancy_id' => null,
                    'tone' => 'due',
                    'icon' => 'bx-calendar-event',
                    'title' => 'The landlord suggests a viewing time',
                    'text' => $app->room_name . ': ' . $app->viewingWords() . '. Accept it or pick another time.',
                    'action' => 'See application',
                    'url' => route('tenant.applications') . '#application-' . $app->application_id,
                ];
            }
        }

        return $items;
    }

    /** The rent line, or null when nothing is due soon or it was already recorded. */
    private static function rentItem(Tenancy $b, Collection $payments, Carbon $today, \Closure $peso, string $url, bool $nameRoom = false): ?array
    {
        $who = TenantRooms::landlordFirst($b, 'Your landlord');
        $for = $nameRoom ? ' for ' . $b->room?->room_name : '';
        if (! $b->start_date || ! $b->end_date || $b->start_date->copy()->startOfDay()->gt($today)) {
            return null;   // the stay has not started yet
        }
        $amount = $peso($b->monthly_rent ?? $b->room?->price);
        $recordedFor = fn (Carbon $due) => $payments->contains(fn ($p) => $p->date && $p->date->copy()->startOfDay()->gte($due->copy()->subDays(self::EARLY_DAYS)));

        // The last due date on or before today (rent is due on the same day each month, from the first day).
        $start = $b->start_date->copy()->startOfDay();
        $last = $start->copy();
        for ($n = 1; ($next = $start->copy()->addMonthsNoOverflow($n))->lte($today) && $next->lte($b->end_date); $n++) {
            $last = $next;
        }
        if ($last->lt($b->end_date->copy()->startOfDay()) && ! $recordedFor($last)) {
            $late = $last->lt($today);
            $month = $last->format('F');

            return [
                'key' => 'rent-' . $b->tenant_id,
                'tenancy_id' => (int) $b->tenant_id,
                'tone' => 'due',
                'icon' => 'bx-wallet',
                'title' => ($late ? 'Rent was due on ' . $last->format('M j') : 'Rent is due today') . $for,
                'text' => $amount . ' for ' . $month . '. Paid already? Record it so ' . $who . ' can confirm it.',
                'action' => 'Record payment',
                'url' => $url,
            ];
        }

        $next = self::nextDue($b, $today);
        if ($next && $next->gt($today)) {
            $in = (int) $today->diffInDays($next);
            if ($in <= self::SOON_DAYS && ! $recordedFor($next)) {
                return [
                    'key' => 'rent-' . $b->tenant_id,
                    'tenancy_id' => (int) $b->tenant_id,
                    'tone' => 'due',
                    'icon' => 'bx-wallet',
                    'title' => ($in === 1 ? 'Rent is due tomorrow' : 'Rent is due in ' . $in . ' days') . $for,
                    'text' => $amount . ' for ' . $next->format('F') . ', due ' . $next->format('D, M j') . '. Paid already? Record it so ' . $who . ' can confirm it.',
                    'action' => 'Record payment',
                    'url' => $url,
                ];
            }
        }

        return null;
    }

    /** How many items belong to each contract: [tenancy_id => n]. */
    public static function countsByRoom(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            if (! empty($item['tenancy_id'])) {
                $out[$item['tenancy_id']] = ($out[$item['tenancy_id']] ?? 0) + 1;
            }
        }

        return $out;
    }

    /** The items of one contract plus the ones about no room (viewing times). */
    public static function forRoom(array $items, ?int $tenancyId): array
    {
        return array_values(array_filter($items, fn ($i) => empty($i['tenancy_id']) || (int) $i['tenancy_id'] === (int) $tenancyId));
    }

    /**
     * The next day rent is due (today or later), or null when no more rent is due under this contract.
     * Like Tenancy::nextRentDue(), but the last day of the stay is not a due day (Dec 1 to Jan 1 is one month).
     */
    public static function nextDue(Tenancy $b, ?CarbonInterface $today = null): ?Carbon
    {
        $next = $b->nextRentDue($today);

        return $next && $b->end_date && $next->lt($b->end_date->copy()->startOfDay()) ? $next : null;
    }

    private static function firstName(string $name): string
    {
        return explode(' ', trim($name))[0] ?: $name;
    }
}
