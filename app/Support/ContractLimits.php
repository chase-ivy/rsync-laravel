<?php

namespace App\Support;

use App\Models\User;

/**
 * Legal limits on a contract's money terms (Phase A; QA D1). Numbers live in config/rent_control.php.
 *
 * - RA 9653 Sec. 7 (rent at or below max_rent a month): advance at most max_advance_months, deposit at most
 *   max_deposit_months (in months, or as a fixed amount compared with the rent).
 * - Late charge: at most late_fee_cap_percent of the month's rent, for every contract (courts cut charges that are
 *   too high, Civil Code Arts. 1229/2227).
 * Checked on the server when the landlord saves the contract format (against each of their rooms), edits one
 * contract (against its rent) and adds a tenant (the format against that room's rent). Messages are plain and say
 * what to choose instead. Returns [field => message]; empty = fine.
 */
class ContractLimits
{
    public static function maxRent(): float
    {
        return (float) config('rent_control.max_rent', 10000);
    }

    public static function lateCapPercent(): float
    {
        return (float) config('rent_control.late_fee_cap_percent', 10);
    }

    /** One contract with a known monthly rent. */
    public static function check(array $t, float $rent): array
    {
        $errors = [];
        $covered = $rent > 0 && $rent <= self::maxRent();
        $maxAdv = (int) config('rent_control.max_advance_months', 1);
        $maxDep = (int) config('rent_control.max_deposit_months', 2);
        $law = 'The law (RA 9653) allows at most ' . self::months($maxAdv) . ' of advance and ' . self::months($maxDep) . ' of deposit for rent of ' . self::peso(self::maxRent()) . ' a month or less.';

        if ($covered && isset($t['advance_months']) && (int) $t['advance_months'] > $maxAdv) {
            $errors['advance_months'] = 'Choose ' . self::months($maxAdv) . ' or less. ' . $law;
        }
        if ($covered && isset($t['deposit_months']) && $t['deposit_months'] !== null && (int) $t['deposit_months'] > $maxDep) {
            $errors['deposit_months'] = 'Choose ' . self::months($maxDep) . ' or less. ' . $law;
        }
        if ($covered && ($t['deposit_months'] ?? null) === null && isset($t['deposit']) && (float) $t['deposit'] > round($rent * $maxDep, 2)) {
            $errors['deposit'] = 'For rent of ' . self::peso($rent) . ', the deposit can be at most ' . self::peso($rent * $maxDep) . ' (' . self::months($maxDep) . '). ' . $law;
        }
        if ($e = self::lateFee($t, $rent)) {
            $errors['late_fee_value'] = $e;
        }

        return $errors;
    }

    /**
     * The landlord's contract format, which has no rent of its own: checked against every room they own (a room's
     * per-person rent, Room::perPersonRent). With no rooms yet, the month limits apply (most Baguio rooms are covered).
     */
    public static function forTemplate(array $t, User $owner): array
    {
        $rooms = $owner->ownedRooms()->get(['room_id', 'room_name', 'price', 'price_type', 'max_occupants']);
        if ($rooms->isEmpty()) {
            // No rent to compare a fixed amount with yet: only the month limits and a percent late charge.
            $errors = self::check($t, self::maxRent());
            unset($errors['deposit']);
            if (($t['late_fee_type'] ?? null) === 'fixed') {
                unset($errors['late_fee_value']);
            }

            return $errors;
        }

        $errors = [];
        // Cheapest room first: it is the one a fixed amount is most likely to break.
        foreach ($rooms->sortBy(fn ($r) => $r->perPersonRent()) as $room) {
            foreach (self::check($t, (float) $room->perPersonRent()) as $field => $msg) {
                if (! isset($errors[$field])) {
                    $errors[$field] = $field === 'deposit' || ($field === 'late_fee_value' && ($t['late_fee_type'] ?? null) === 'fixed')
                        ? $msg . ' (Your room "' . $room->room_name . '".)'
                        : $msg;
                }
            }
        }

        return $errors;
    }

    /** How many of this landlord's rooms fall under the rent-control limits (for the note on the form). */
    public static function coveredRooms(User $owner): array
    {
        $rooms = $owner->ownedRooms()->get(['room_id', 'price', 'price_type', 'max_occupants']);

        return ['covered' => $rooms->filter(fn ($r) => $r->perPersonRent() <= self::maxRent())->count(), 'all' => $rooms->count()];
    }

    private static function lateFee(array $t, float $rent): ?string
    {
        $type = $t['late_fee_type'] ?? null;
        $value = (float) ($t['late_fee_value'] ?? 0);
        $cap = self::lateCapPercent();
        if ($type === 'percent' && $value > $cap) {
            return 'Choose ' . self::pct($cap) . ' or less of the month\'s rent. A higher late charge is not allowed in RSYNC.';
        }
        if ($type === 'fixed' && $rent > 0 && $value > round($rent * $cap / 100, 2)) {
            return 'For rent of ' . self::peso($rent) . ', the late charge can be at most ' . self::peso($rent * $cap / 100) . ' (' . self::pct($cap) . ' of the rent).';
        }

        return null;
    }

    private static function months(int $n): string
    {
        return $n === 1 ? '1 month' : $n . ' months';
    }

    private static function peso(float $v): string
    {
        return '₱' . number_format($v, $v == floor($v) ? 0 : 2);
    }

    private static function pct(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2), '0'), '.') . '%';
    }
}
