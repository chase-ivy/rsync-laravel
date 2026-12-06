<?php

/*
| Legal limits on contracts (App\Support\ContractLimits). Kept here, not in the code, because the Rent Control
| Act's coverage is set by NHSB resolutions that change (research.md 1.2: the 2025-2026 extension ends
| Dec 31, 2026 and the 2027 status was not verified).
|
| RA 9653 Sec. 7: for covered units (monthly rent at or below max_rent), the landlord may ask for at most
| 1 month of advance rent and 2 months of deposit. late_fee_cap_percent is RSYNC's own cap on a late charge
| (Civil Code Arts. 1229/2227: courts cut penalties that are too high); it applies to every contract.
*/
return [
    'max_rent' => (float) env('RENT_CONTROL_MAX_RENT', 10000),
    'max_deposit_months' => (int) env('RENT_CONTROL_MAX_DEPOSIT_MONTHS', 2),
    'max_advance_months' => (int) env('RENT_CONTROL_MAX_ADVANCE_MONTHS', 1),
    'late_fee_cap_percent' => (float) env('LATE_FEE_CAP_PERCENT', 10),
];
