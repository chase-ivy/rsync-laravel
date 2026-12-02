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

    /** At most this many repairs in the list (the Repairs page has them all). */
    public const MAX_REPAIRS = 2;

    /**
     * @param  Collection  $bookings  the tenant's Active tenancies (room loaded), oldest start first
     * @param  Collection  $payments  the tenant's payments (any status)
     * @param  Collection  $maintenance  the tenant's repair requests, newest first
     * @param  Collection  $applications  the tenant's applications, newest first
     * @param  array<int>  $archivedApps  applications that became a contract (no viewing any more)
     */
    public static function items(Collection $bookings, Collection $payments, Collection $maintenance, Collection $applications, array $archivedApps, ?CarbonInterface $today = null): array
    {
        $today = Carbon::parse(($today ?? now('Asia/Manila'))->toDateString());
        $items = [];
        $peso = fn ($v) => '₱' . number_format((float) $v, 0);

        // 1. Rent: due today, late, or due within a few days, unless a payment was already recorded for it.
        $first = $bookings->first();
        if ($first && ($rent = self::rentItem($first, $payments, $today, $peso))) {
            $items[] = $rent;
        }

        // 2. Contracts the tenant has not accepted yet.
        foreach ($bookings as $b) {
            if (! $b->isAccepted()) {
                $items[] = [
                    'key' => 'contract-' . $b->tenant_id,
                    'tone' => 'due',
                    'icon' => 'bx-file',
                    'title' => 'Review and accept your contract',
                    'text' => 'Read the rental contract for ' . $b->room?->room_name . ' and accept it if everything is right.',
                    'action' => 'Review and accept',
                    'url' => route('contracts.show', $b->tenant_id),
                ];
            }
        }

        // 3. Open repairs the landlord answered or started on.
        $repairs = $maintenance->filter(fn ($m) => $m->status === 'In Progress' || ($m->status === 'Pending' && filled($m->landlord_note)))
            ->take(self::MAX_REPAIRS);
        foreach ($repairs as $m) {
            $what = \Illuminate\Support\Str::limit(trim((string) $m->description), 70);
            $who = $m->room?->owner?->name ? self::firstName($m->room->owner->name) : 'Your landlord';
            $text = rtrim($what, '.') . '.';
            if (filled($m->landlord_note)) {
                $text .= ' ' . $who . ' replied: “' . \Illuminate\Support\Str::limit(trim((string) $m->landlord_note), 120) . '”';
            }
            $items[] = [
                'key' => 'repair-' . $m->request_id,
                'tone' => 'plain',
                'icon' => 'bx-wrench',
                'title' => $m->status === 'In Progress' ? 'Your repair is in progress' : 'Your landlord replied about a repair',
                'text' => $text,
                'action' => 'See repair',
                'url' => route('tenant.repairs') . '#repair-' . $m->request_id,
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
    private static function rentItem(Tenancy $b, Collection $payments, Carbon $today, \Closure $peso): ?array
    {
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
                'key' => 'rent',
                'tone' => 'due',
                'icon' => 'bx-wallet',
                'title' => $late ? 'Rent was due on ' . $last->format('M j') : 'Rent is due today',
                'text' => $amount . ' for ' . $month . '. Paid already? Record it so the RSYNC team can confirm it.',
                'action' => 'Record payment',
                'url' => route('tenant.payments'),
            ];
        }

        $next = self::nextDue($b, $today);
        if ($next && $next->gt($today)) {
            $in = (int) $today->diffInDays($next);
            if ($in <= self::SOON_DAYS && ! $recordedFor($next)) {
                return [
                    'key' => 'rent',
                    'tone' => 'due',
                    'icon' => 'bx-wallet',
                    'title' => $in === 1 ? 'Rent is due tomorrow' : 'Rent is due in ' . $in . ' days',
                    'text' => $amount . ' for ' . $next->format('F') . ', due ' . $next->format('D, M j') . '. Paid already? Record it so the RSYNC team can confirm it.',
                    'action' => 'Record payment',
                    'url' => route('tenant.payments'),
                ];
            }
        }

        return null;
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
