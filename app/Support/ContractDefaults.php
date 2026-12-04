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

    /** Limits for the terms and house-rules boxes (checked when saving). */
    public const MAX_LINES = 30;

    public const MAX_CHARS = 5000;

    public const TERMS = [
        'This is a fixed-term residential lease for the dates shown above. A renewal is not automatic; both parties must agree to any renewal and its terms in writing before the end date.',
        'The monthly rent, rent due day, advance-payment window, grace period, and any expressly selected late charge are shown in the payment schedule. The tenant should keep receipts and use the payment record in RSYNC.',
        'Any advance rent is credited to the specific rental month or months stated in this agreement. It is not an additional security deposit.',
        'The security deposit is separate from rent. It may be applied only to lawful, documented unpaid rent or utilities and tenant-caused damage beyond ordinary wear and tear. It is not automatically forfeited and cannot be treated as final-month rent unless both parties agree in writing.',
        'After move-out, the landlord will provide an itemized accounting with available receipts or statements and return any undisputed deposit balance within the stated period. A reasonable amount may be held only for a specifically identified bill that has not yet been issued, followed by a final accounting.',
        'The tenant uses the room as a residence for the approved occupants only. Subletting, assignment, or adding occupants requires the landlord\'s prior written approval.',
        'The landlord handles ordinary building and system repairs, except where damage was caused by the tenant, occupants, or guests. The tenant reports urgent hazards promptly and does not arrange non-emergency work at the landlord\'s expense without approval.',
        'At handover, the parties should record the room condition, existing defects, keys and included items in writing, with dated photos where practical. This record helps distinguish pre-existing conditions from later damage.',
        'The tenant keeps the room reasonably clean and returns keys and included items at move-out. The tenant is not responsible for ordinary wear, aging, or deterioration from normal use.',
        'The landlord may enter only for a legitimate reason, with reasonable advance notice and at a reasonable time, except in an emergency or where the tenant has consented to a visit.',
        'The fixed-term rent does not change during the stated term unless mandatory law allows it or both parties agree in writing.',
        'A request to end the lease early must be in writing and use the notice period stated in this agreement. A request alone does not change the end date or automatically forfeit the deposit; record any agreed early end date and final accounting in writing. Mandatory legal rights and grounds remain unaffected.',
        'If rent is late, the landlord may send a written notice stating the amount due and how to contact them. The parties may document a payment plan; any further remedy must follow the contract and applicable Philippine law.',
        'Neither party may change locks, remove belongings, or interrupt essential utilities to force the other party out. Possession disputes must be handled through lawful procedures.',
        'Notices should be sent to the contact details or email addresses stated in this agreement or later updated in writing. Each party should keep a copy of important notices and payment records.',
        'The parties should raise concerns in writing and try to resolve them in good faith. Either party may seek help or a remedy through the proper lawful process.',
        'Any change to this agreement must be written and accepted by both parties. If a clause conflicts with a mandatory law, the mandatory law applies and the remaining clauses continue where possible.',
    ];

    public const HOUSE_RULES = [
        'Keep noise low during quiet hours from 10:00 PM to 6:00 AM and respect other residents.',
        'Follow the agreed visitor hours and sign-in requirements for shared spaces.',
        'Do not smoke or store hazardous or illegal substances in the room or common areas.',
        'Use cooking areas and electrical appliances safely; do not leave open flames or cooking unattended.',
        'Report leaks, electrical faults, pests, or safety concerns promptly through the maintenance request page.',
        'Keep shared kitchens, bathrooms, corridors, and laundry areas clean after use.',
        'Separate and dispose of waste according to the building and barangay collection instructions.',
        'Do not alter locks, fixtures, paint, or wiring without the landlord\'s written permission.',
    ];

    /** Initial editable terms; landlords must explicitly choose advance, deposit, timing and late-charge settings before assignment. */
    public static function terms(): array
    {
        return [
            'repairs_policy' => self::DEFAULT_REPAIRS,
            'deposit' => null,
            'deposit_months' => null,
            'advance_months' => null,
            'early_payment_days' => null,
            'grace_period_days' => null,
            'late_fee_type' => null,
            'late_fee_value' => 0,
            'deposit_return_days' => null,
            'termination_notice_days' => null,
            'utilities_note' => null,
            'terms' => self::TERMS,
            'house_rules' => self::HOUSE_RULES,
        ];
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
