<?php

namespace App\Support;

/** Stable human-readable tenancy reference used across tenant, landlord and contract pages. */
class ContractCode
{
    public static function forTenancy(int $id): string
    {
        return 'C' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
    }
}
