<?php

namespace App\Support;

use App\Models\Bill;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\TerminationNotice;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ending a contract before its end date. Merges the repair-reports/contracts branch (mutual confirmation, 20237789)
 * with the notice period of feature/lease-admin-update (Zhoul09):
 *
 * 1. The tenant or the landlord asks (request): the last day they want and why.
 * 2. The other side confirms → the contract ends on that last day (end date moved there right away).
 *    Without a confirmation it ends by itself on autoEndDate(): the asked day, but never sooner than the contract's
 *    written notice period (termination_notice_days, else 30 days) after the request.
 * 3. The person who asked can withdraw while the other side has not confirmed.
 * Ending (end): status Left, end date set, room Available/Occupied again, unpaid rent bills after the last day
 * removed, the chat turns read-only (MessageThread: only Active contracts can write), a notice to both.
 * The daily job (BillReminders::run, also /cron/bills and the first visit of the day) calls endDue().
 * Every date is a Philippine date.
 */
class Terminations
{
    public const REASON_MIN = 10;

    public const REASON_MAX = 1000;

    /**
     * Why a LANDLORD may end a contract early (Phase A; RA 9653 Sec. 9 lists the grounds for ejecting a tenant).
     * "tenant_agrees" never ends by itself: only the tenant's confirmation ends it. "owner_needs" needs 3 months'
     * written notice. A tenant needs no ground: they can always leave with the contract's notice.
     */
    public const GROUNDS = [
        'tenant_agrees' => 'The tenant agrees to end it early',
        'unpaid_rent' => 'Rent is unpaid for 3 months',
        'sublease' => 'The tenant subleased the room without my written consent',
        'owner_needs' => 'I or my family need the room back (3 months\' written notice)',
        'unsafe' => 'The building is condemned or unsafe and must be repaired',
        'end_of_contract' => 'The contract term is ending',
    ];

    /** Days of notice for "owner_needs" (3 months). */
    public const OWNER_NEEDS_DAYS = 90;

    /** "tenant", "landlord" or null: which side of this contract the person is. */
    public static function partyOf(Tenancy $t, ?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        if ($user->role === 'tenant' && (int) $t->user_id === (int) $user->user_id) {
            return 'tenant';
        }
        $t->loadMissing('room:room_id,owner_id,room_name');
        if ($user->isOwner() && $t->room && (int) $t->room->owner_id === (int) $user->user_id) {
            return 'landlord';
        }

        return null;
    }

    public static function today(): Carbon
    {
        return Carbon::parse(now('Asia/Manila')->toDateString());
    }

    /** The written notice this contract asks for, in days. */
    public static function noticeDays(Tenancy $t): int
    {
        return (int) ($t->termination_notice_days ?: ContractDefaults::NOTICE_DAYS);
    }

    public static function isPending(Tenancy $t): bool
    {
        return $t->status === 'Active' && $t->termination_requested_at !== null;
    }

    /** Both sides agreed (the request and the other side's confirmation). */
    public static function isAgreed(Tenancy $t): bool
    {
        return $t->tenant_termination_confirmed_at !== null && $t->landlord_termination_confirmed_at !== null;
    }

    /** The day an unconfirmed request ends the contract: the asked day, at the earliest the notice period after the request. */
    public static function autoEndDate(Tenancy $t): ?Carbon
    {
        if (! $t->termination_requested_at || ! $t->termination_end_date) {
            return null;
        }
        // A landlord's request that rests on the tenant agreeing never ends the contract by itself.
        if ($t->termination_requested_by === 'landlord' && $t->termination_ground === 'tenant_agrees') {
            return null;
        }
        $notice = self::noticeDays($t);
        if ($t->termination_requested_by === 'landlord' && $t->termination_ground === 'owner_needs') {
            $notice = max($notice, self::OWNER_NEEDS_DAYS);
        }
        $earliest = Carbon::parse($t->termination_requested_at->copy()->setTimezone('Asia/Manila')->toDateString())->addDays($notice);
        $asked = Carbon::parse($t->termination_end_date->toDateString());

        return $asked->gt($earliest) ? $asked : $earliest;
    }

    /** The day it will end: the asked day once both agreed, else autoEndDate() (never after the contract's own end). */
    public static function endDate(Tenancy $t): ?Carbon
    {
        $day = self::isAgreed($t) ? ($t->termination_end_date ? Carbon::parse($t->termination_end_date->toDateString()) : null) : self::autoEndDate($t);
        if ($day && $t->end_date && $day->gt($t->end_date)) {
            return Carbon::parse($t->end_date->toDateString());
        }

        return $day;
    }

    /**
     * Ask to end the contract. Returns null when done, otherwise the reason it was refused.
     */
    public static function request(Tenancy $t, User $by, string $lastDay, string $reason, ?string $ground = null): ?string
    {
        $party = self::partyOf($t, $by);
        if (! $party) {
            return 'Only the tenant and the landlord of this contract can ask to end it.';
        }
        // A landlord must give the tenant's agreement or a ground the law allows (RA 9653 Sec. 9).
        if ($party === 'landlord' && ! isset(self::GROUNDS[(string) $ground])) {
            return 'Please choose why you want to end the contract.';
        }
        $ground = $party === 'landlord' ? $ground : null;
        $error = DB::transaction(function () use ($t, $party, $lastDay, $reason, $ground) {
            $c = Tenancy::whereKey($t->tenant_id)->lockForUpdate()->first();
            if (! $c || $c->status !== 'Active') {
                return 'This contract has already ended.';
            }
            if ($c->termination_requested_at) {
                return 'There is already a request to end this contract. See it below.';
            }
            $day = Carbon::parse($lastDay);
            if ($day->lt(self::today())) {
                return 'The last day cannot be in the past.';
            }
            if ($c->end_date && $day->gte($c->end_date)) {
                return 'The contract already ends on ' . $c->end_date->format('M j, Y') . '. Pick an earlier last day.';
            }
            if ($c->start_date && $day->lt($c->start_date)) {
                return 'The last day cannot be before the contract starts (' . $c->start_date->format('M j, Y') . ').';
            }
            if ($ground === 'owner_needs' && $day->lt(self::today()->addDays(self::OWNER_NEEDS_DAYS))) {
                return 'When you need the room back, the tenant gets 3 months\' written notice. Pick a last day on or after '
                    . self::today()->addDays(self::OWNER_NEEDS_DAYS)->format('M j, Y') . '.';
            }
            $c->forceFill([
                'termination_requested_by' => $party,
                'termination_requested_at' => now(),
                'termination_end_date' => $day->toDateString(),
                'termination_reason' => $reason,
                'termination_ground' => $ground,
                'tenant_termination_confirmed_at' => $party === 'tenant' ? now() : null,
                'landlord_termination_confirmed_at' => $party === 'landlord' ? now() : null,
            ])->save();

            return null;
        });
        if ($error) {
            return $error;
        }
        $t->refresh();
        self::notify($t, $party === 'tenant' ? 'landlord' : 'tenant', TerminationNotice::REQUESTED, (string) $by->name);

        return null;
    }

    /** The other side agrees. The contract ends on the asked day (today or earlier: right away). */
    public static function confirm(Tenancy $t, User $by): ?string
    {
        $party = self::partyOf($t, $by);
        if (! $party) {
            return 'Only the tenant and the landlord of this contract can confirm.';
        }
        $error = DB::transaction(function () use ($t, $party) {
            $c = Tenancy::whereKey($t->tenant_id)->lockForUpdate()->first();
            if (! $c || $c->status !== 'Active' || ! $c->termination_requested_at) {
                return 'There is no request to end this contract.';
            }
            if ($c->termination_requested_by === $party) {
                return 'You asked for this. The other side needs to confirm.';
            }
            if (self::isAgreed($c)) {
                return 'Both sides already agreed.';
            }
            $c->forceFill([
                $party === 'tenant' ? 'tenant_termination_confirmed_at' : 'landlord_termination_confirmed_at' => now(),
                // The contract now runs until the agreed last day (rent bills stop there).
                'end_date' => $c->termination_end_date,
            ])->save();

            return null;
        });
        if ($error) {
            return $error;
        }
        $t->refresh();
        if (self::endDate($t)?->lte(self::today())) {
            self::end($t, 'both');
        } else {
            self::notify($t, $party === 'tenant' ? 'landlord' : 'tenant', TerminationNotice::CONFIRMED, (string) $by->name);
        }

        return null;
    }

    /** The person who asked takes it back (only before the other side confirmed). */
    public static function withdraw(Tenancy $t, User $by): ?string
    {
        $party = self::partyOf($t, $by);
        $error = DB::transaction(function () use ($t, $party) {
            $c = Tenancy::whereKey($t->tenant_id)->lockForUpdate()->first();
            if (! $c || $c->status !== 'Active' || ! $c->termination_requested_at) {
                return 'There is no request to withdraw.';
            }
            if ($c->termination_requested_by !== $party) {
                return 'Only the person who asked can withdraw the request.';
            }
            if (self::isAgreed($c)) {
                return 'The other side already confirmed, so the end date is agreed.';
            }
            $c->forceFill([
                'termination_requested_by' => null, 'termination_requested_at' => null, 'termination_end_date' => null,
                'termination_reason' => null, 'termination_ground' => null, 'tenant_termination_confirmed_at' => null, 'landlord_termination_confirmed_at' => null,
            ])->save();

            return null;
        });
        if ($error) {
            return $error;
        }
        $t->refresh();
        self::notify($t, $party === 'tenant' ? 'landlord' : 'tenant', TerminationNotice::WITHDRAWN, (string) $by->name);

        return null;
    }

    /** Ends every contract whose (agreed or notice) last day has come. Returns how many ended. Never throws. */
    public static function endDue(?Carbon $today = null): int
    {
        $today ??= self::today();
        $n = 0;
        try {
            Tenancy::where('status', 'Active')->whereNotNull('termination_requested_at')->get()
                ->each(function (Tenancy $t) use ($today, &$n) {
                    $day = self::endDate($t);
                    if ($day && $day->lte($today)) {
                        self::end($t, self::isAgreed($t) ? 'both' : 'notice');
                        $n++;
                    }
                });
        } catch (\Throwable $e) {
            report($e);
        }

        return $n;
    }

    /** One contract: ends it now if its day has come (used when its page opens, so it is never shown out of date). */
    public static function settle(Tenancy $t): void
    {
        if (self::isPending($t) && self::endDate($t)?->lte(self::today())) {
            self::end($t, self::isAgreed($t) ? 'both' : 'notice');
            $t->refresh();
        }
    }

    /** Ends the contract on its termination day: status, end date, room, bills, notices. */
    public static function end(Tenancy $t, string $how): void
    {
        $ended = DB::transaction(function () use ($t, $how) {
            $c = Tenancy::whereKey($t->tenant_id)->lockForUpdate()->first();
            if (! $c || $c->status !== 'Active') {
                return null;
            }
            $last = self::endDate($c) ?? self::today();
            $c->forceFill([
                'status' => 'Left',
                'end_date' => $last->toDateString(),
                'terminated_by' => $how,
                'terminated_at' => now(),
            ])->save();

            // Rent bills for after the last day are not owed: remove the unpaid ones (paid ones stay as records).
            Bill::where('tenancy_id', $c->tenant_id)->where('type', 'rent')->where('status', Bill::UNPAID)
                ->where('due_date', '>', $last->toDateString())->delete();

            // Same rule as Move out: anyone left → Occupied, nobody left → Available.
            $remaining = Tenancy::where('room_id', $c->room_id)->where('status', 'Active')->count();
            Room::whereKey($c->room_id)->update(['status' => $remaining > 0 ? 'Occupied' : 'Available']);

            return $c;
        });
        if (! $ended) {
            return;
        }
        RoomFilters::forgetListed();   // a mass update fires no model events
        $t->refresh();
        self::notify($t, 'tenant', TerminationNotice::ENDED, '');
        self::notify($t, 'landlord', TerminationNotice::ENDED, '');
    }

    /** Sends one notice (bell + email) to one side. A failure is logged and never undoes the change. */
    private static function notify(Tenancy $t, string $to, string $kind, string $fromName): void
    {
        $t->loadMissing(['user', 'room.owner']);
        $person = $to === 'tenant' ? $t->user : $t->room?->owner;
        if (! $person) {
            return;
        }
        $last = $kind === TerminationNotice::ENDED && $t->end_date
            ? Carbon::parse($t->end_date->toDateString())
            : (self::endDate($t) ?? self::today());
        $notice = new TerminationNotice(
            $kind, (int) $t->tenant_id, (string) ($t->room?->room_name ?? 'the room'), $fromName,
            $last->format('M j, Y'), self::autoEndDate($t)?->format('M j, Y'),
        );
        foreach (['database', 'mail'] as $channel) {
            try {
                $person->notifyNow($notice, [$channel]);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }
}
