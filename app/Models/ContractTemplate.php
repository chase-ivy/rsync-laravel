<?php

namespace App\Models;

use App\Support\ContractDefaults;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A landlord's own contract format (one row per landlord / sublessor).
 * New contracts copy these values when a tenant is assigned (see Tenancy::contractTerms()).
 */
class ContractTemplate extends Model
{
    protected $table = 'contract_templates';

    protected $fillable = [
        'user_id',
        'repairs_policy',
        'deposit',
        'advance_months',
        'utilities_note',
        'terms',
        'house_rules',
        // Ported controls (feature/lease-admin-update) and repair terms (repair-reports/contracts).
        'deposit_months',
        'early_payment_days',
        'grace_period_days',
        'late_fee_type',
        'late_fee_value',
        'deposit_return_days',
        'termination_notice_days',
        'repair_terms',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'deposit' => 'float',
            'advance_months' => 'integer',
            'terms' => 'array',
            'house_rules' => 'array',
            'deposit_months' => 'integer',
            'early_payment_days' => 'integer',
            'grace_period_days' => 'integer',
            'late_fee_value' => 'float',
            'deposit_return_days' => 'integer',
            'termination_notice_days' => 'integer',
            'repair_terms' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    /**
     * The terms a landlord uses right now: their saved template, or the standard format
     * when they haven't saved one yet.
     */
    public static function termsFor(?User $owner): array
    {
        $template = $owner ? self::where('user_id', $owner->user_id)->first() : null;

        return $template ? $template->toTerms() : ContractDefaults::terms();
    }

    /** This template as a plain list of contract terms. */
    public function toTerms(): array
    {
        return [
            'repairs_policy' => $this->repairs_policy ?: ContractDefaults::DEFAULT_REPAIRS,
            'deposit' => $this->deposit,
            'advance_months' => $this->advance_months,
            'utilities_note' => $this->utilities_note,
            'terms' => $this->terms ?? [],
            'house_rules' => $this->house_rules ?? [],
            'deposit_months' => $this->deposit_months,
            'early_payment_days' => $this->early_payment_days,
            'grace_period_days' => $this->grace_period_days,
            'late_fee_type' => $this->late_fee_type,
            'late_fee_value' => $this->late_fee_value === null ? null : (float) $this->late_fee_value,
            'deposit_return_days' => $this->deposit_return_days,
            'termination_notice_days' => $this->termination_notice_days,
            'repair_terms' => ContractDefaults::repairTerms($this->repair_terms),
        ];
    }
}
