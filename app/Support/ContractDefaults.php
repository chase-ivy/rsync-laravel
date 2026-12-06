<?php

namespace App\Support;

/**
 * The "standard format" of a rental contract: the starting terms and house rules every landlord
 * gets before they write their own, the choices for "who pays for repairs", and small helpers
 * to turn a textarea (one item per line) into a list and back.
 */
class ContractDefaults
{
    /** Who pays for repairs and damages: key saved in the database => label in the dropdown. */
    public const REPAIRS = [
        'landlord' => 'Landlord pays for repairs (except damage caused by the tenant)',
        'tenant' => 'Tenant pays for repairs and damages in the room',
        'shared' => 'Shared — explained in the terms below',
    ];

    /** The sentence printed on the contract for each choice above. */
    public const REPAIRS_SENTENCES = [
        'landlord' => 'The landlord pays for repairs in the room and the building, except damage caused by the tenant or their guests, which the tenant pays for.',
        'tenant' => 'The tenant pays for repairs and for any damage in the room during the stay.',
        'shared' => 'The landlord and the tenant share the cost of repairs and damages as explained in the terms and conditions below.',
    ];

    public const DEFAULT_REPAIRS = 'landlord';

    // ── Long-term contract controls (ported from feature/lease-admin-update, Zhoul09) ──

    /** Written notice to end the contract early when the contract does not say (matches the standard terms). */
    public const NOTICE_DAYS = 30;

    /** The control fields, saved on the template and copied onto each contract. Null = not chosen. */
    public const CONTROL_KEYS = ['deposit_months', 'early_payment_days', 'grace_period_days', 'late_fee_type', 'late_fee_value', 'deposit_return_days', 'termination_notice_days'];

    /** What the form suggests before the landlord chooses (nothing is saved until they press Save). */
    public const SUGGESTED = [
        'deposit_months' => 1, 'advance_months' => 1, 'early_payment_days' => 5, 'grace_period_days' => 3,
        'late_fee_type' => 'none', 'late_fee_value' => 0, 'deposit_return_days' => 30, 'termination_notice_days' => 30,
    ];

    public const MONTH_CHOICES = [0, 1, 2, 3];

    public const EARLY_DAYS = [0, 3, 5, 7, 10, 15, 30];

    public const GRACE_DAYS = [0, 1, 2, 3, 5, 7, 10, 15];

    public const LATE_FEE_TYPES = ['none' => 'No late charge', 'fixed' => 'A fixed amount', 'percent' => 'A percent of the month\'s rent'];

    public const DEPOSIT_RETURN_DAYS = [15, 30, 45, 60];

    public const NOTICE_CHOICES = [30, 60, 90];

    // ── Detailed repair and damage terms (ported from repair-reports/contracts, 20237789) ──

    /** Section titles, in contract order. */
    public const REPAIR_TERM_TITLES = [
        'property_condition' => 'Condition at move-in',
        'landlord_responsibilities' => 'What the landlord repairs',
        'tenant_responsibilities' => 'What the tenant takes care of',
        'damage_liability' => 'Charges for damage',
        'repair_reporting' => 'Reporting a repair',
        'move_out_inspection' => 'Check at move-out',
    ];

    /** Standard wording of each section (one item per line). */
    public const REPAIR_TERMS = [
        'property_condition' => [
            'Before move-in, the landlord and the tenant check the room, fixtures and any furniture or appliances together.',
            'Existing defects (stains, cracks, leaks, things that do not work) are written down and photographed before the tenant moves in.',
            'This move-in record is part of the contract and is used again at move-out.',
        ],
        'landlord_responsibilities' => [
            'The landlord repairs the structure and the roof, walls, ceilings, doors, windows, plumbing and wiring, unless the tenant or their guests caused the damage.',
            'The landlord repairs normal wear and tear, damage from age, and defects the tenant did not cause.',
            'The landlord uses qualified people for electrical, structural and other work that needs them.',
        ],
        'tenant_responsibilities' => [
            'The tenant keeps the room reasonably clean and uses fixtures, appliances, furniture, plumbing and outlets properly.',
            'The tenant reports leaks, electrical faults, pests, breakages and anything that can get worse right away.',
            'The tenant does not do major repairs, change wiring or plumbing, or hire a repair person at the landlord\'s cost without approval, except reasonable steps in an emergency.',
        ],
        'damage_liability' => [
            'The tenant may be charged the reasonable, documented cost of repair or replacement for damage the tenant, an occupant or a guest caused by misuse, carelessness or on purpose.',
            'The tenant is not charged for normal wear and tear, defects in the move-in record, or damage they did not cause.',
            'Before charging, the landlord shows the damage, explains why the tenant is responsible, and gives photos, receipts, quotes or a list of costs.',
            'When a repair is enough, the tenant is not charged the full price of a new item.',
        ],
        'repair_reporting' => [
            'The tenant asks for repairs in the Repairs section of RSYNC with a clear description, where the problem is, and photos when possible.',
            'The landlord answers within a reasonable time and handles anything unsafe, or that can cause more damage, first.',
            'In an emergency (fire, flooding, sparks, gas), the tenant first keeps people safe and then calls the landlord or emergency services.',
            'Before chargeable non-emergency work, the landlord tells the tenant what will be done, when they need to enter, and any charge being considered.',
        ],
        'move_out_inspection' => [
            'At move-out, the landlord and the tenant check the room together and compare it with the move-in record.',
            'Any deduction for damage is listed item by item with reasonable proof of the damage and its cost.',
            'The tenant returns all keys and included items and takes their belongings by the agreed day.',
        ],
    ];

    /** Limits for the terms and house-rules boxes (checked when saving). */
    public const MAX_LINES = 30;

    public const MAX_CHARS = 5000;

    public const TERMS = [
        'Rent is paid in advance on or before the same day of each month as the start date. Payments are recorded in RSYNC and confirmed by the landlord.',
        'The room may only be used as a residence by the tenant. The number of occupants must not go over the maximum stated above.',
        'The tenant keeps the room clean and in good condition and pays for damage caused by the tenant or their guests, except normal wear and tear.',
        'Repairs are requested through the Repairs section of RSYNC. The landlord attends to them within a reasonable time.',
        'The tenant may not sublet the room or transfer this agreement without the landlord\'s written consent.',
        'Either party who wants to end the agreement before the end date gives at least 30 days\' written notice.',
        'On leaving, the tenant returns all keys and leaves the room in the condition it was received.',
    ];

    public const HOUSE_RULES = [
        'Quiet hours are from 10:00 PM to 6:00 AM. Be considerate of other boarders.',
        'Visitors are received only in common areas and must leave by 9:00 PM unless the landlord agrees otherwise.',
        'Smoking, illegal drugs, gambling and weapons are not allowed on the premises.',
        'Cooking is allowed only in designated areas. Unplug appliances when not in use and follow fire safety rules.',
        'Save water and electricity. Report leaks and electrical problems right away.',
        'Throw away garbage properly and follow the barangay\'s waste segregation schedule.',
    ];

    /** The standard set of contract terms (no deposit, advance or utilities note). */
    public static function terms(): array
    {
        return [
            'repairs_policy' => self::DEFAULT_REPAIRS,
            'deposit' => null,
            'advance_months' => null,
            'utilities_note' => null,
            'terms' => self::TERMS,
            'house_rules' => self::HOUSE_RULES,
            // Controls: not chosen yet, except the notice period the standard terms already state.
            'deposit_months' => null,
            'early_payment_days' => null,
            'grace_period_days' => null,
            'late_fee_type' => null,
            'late_fee_value' => null,
            'deposit_return_days' => null,
            'termination_notice_days' => self::NOTICE_DAYS,
            'repair_terms' => self::REPAIR_TERMS,
        ];
    }

    /**
     * Deposit chosen in months of rent (feature/lease-admin-update): the money is worked out from this contract's
     * rent and saved on it, so later price changes never change a signed amount. No months chosen: the amount typed stays.
     */
    public static function withDepositFromMonths(array $terms, float $monthlyRent): array
    {
        if (isset($terms['deposit_months']) && $terms['deposit_months'] !== null) {
            $terms['deposit'] = $terms['deposit_months'] > 0 ? round($monthlyRent * (int) $terms['deposit_months'], 2) : null;
        }

        return $terms;
    }

    /** The repair terms to show: the saved ones, with any missing section filled from the standard wording. */
    public static function repairTerms(?array $saved): array
    {
        $out = [];
        foreach (self::REPAIR_TERMS as $key => $lines) {
            $out[$key] = isset($saved[$key]) && is_array($saved[$key]) ? array_values($saved[$key]) : $lines;
        }

        return $out;
    }

    /** "₱150 if rent is more than 3 days late" style sentence for the late charge, or null when none is set. */
    public static function lateFeeSentence(array $t): ?string
    {
        $type = $t['late_fee_type'] ?? null;
        $value = (float) ($t['late_fee_value'] ?? 0);
        $grace = $t['grace_period_days'] ?? null;
        $after = $grace === null ? 'after the due date' : ($grace === 0 ? 'the day after the due date' : 'after ' . $grace . ' ' . ($grace === 1 ? 'day' : 'days') . ' of grace');

        return match ($type) {
            'none' => 'No late charge.',
            'fixed' => '₱' . number_format($value, $value == floor($value) ? 0 : 2) . ' once, ' . $after . '.',
            'percent' => rtrim(rtrim(number_format($value, 2), '0'), '.') . '% of that month\'s rent once, ' . $after . '.',
            default => null,
        };
    }

    /** Sentence for a repairs key; unknown keys fall back to the standard one. */
    public static function repairsSentence(?string $key): string
    {
        return self::REPAIRS_SENTENCES[$key] ?? self::REPAIRS_SENTENCES[self::DEFAULT_REPAIRS];
    }

    /** Textarea → list: one item per line, each trimmed, blank lines removed. */
    public static function toLines(?string $text): array
    {
        $lines = array_map('trim', preg_split('/\r\n|\r|\n/', (string) $text));

        return array_values(array_filter($lines, fn ($line) => $line !== ''));
    }

    /** List → textarea text (one item per line). */
    public static function toText(?array $lines): string
    {
        return implode("\n", $lines ?? []);
    }
}
