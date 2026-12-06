<?php

namespace App\Models;

use App\Support\ContractDefaults;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of `tenants` = one rental contract (a user staying in a room for a period).
 * Named "Tenancy" so it isn't confused with users whose role is "tenant".
 */
class Tenancy extends Model
{
    protected $table = 'tenants';

    protected $primaryKey = 'tenant_id';

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'room_id',
        'application_id',   // the application this contract was made from (null for older contracts)
        'start_date',
        'end_date',
        'status',
        'payment_status',
        // Copy of the contract terms ("snapshot"), saved when the tenant is assigned.
        'monthly_rent',
        'repairs_policy',
        'deposit',
        'advance_months',
        'utilities_note',
        'terms',
        'house_rules',
        'terms_updated_at',
        // Ported controls (feature/lease-admin-update) and repair terms (repair-reports/contracts).
        'deposit_months',
        'early_payment_days',
        'grace_period_days',
        'late_fee_type',
        'late_fee_value',
        'deposit_return_days',
        'termination_notice_days',
        'repair_terms',
        // The tenant's "I agree" (empty = not accepted yet, or changed by the landlord since).
        'accepted_at',
        'accepted_ip',
        // Phase B: the separate ticks of the acceptance, the browser, and a code of the exact text accepted.
        'accepted_rules_at',
        'consent_data_at',
        'consent_announcements_at',
        'accepted_user_agent',
        'accepted_hash',
    ];

    /** Acceptance columns cleared when the landlord changes the agreement (the tenant has to accept again). */
    public const ACCEPTANCE_COLUMNS = ['accepted_at', 'accepted_ip', 'accepted_rules_at', 'consent_data_at', 'consent_announcements_at', 'accepted_user_agent', 'accepted_hash'];

    /** Choices for "Update Tenant Status" (admin Tenants page, from tenants.php). */
    public const PAYMENT_STATUSES = ['Registered', 'Paid', 'On-Time', 'Delayed'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'room_id' => 'integer',
            'application_id' => 'integer',
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'monthly_rent' => 'float',
            'deposit' => 'float',
            'advance_months' => 'integer',
            'terms' => 'array',
            'house_rules' => 'array',
            'terms_updated_at' => 'datetime',
            'accepted_at' => 'datetime',
            'accepted_rules_at' => 'datetime',
            'consent_data_at' => 'datetime',
            'consent_announcements_at' => 'datetime',
            'records_anonymised_at' => 'datetime',
            'deposit_months' => 'integer',
            'early_payment_days' => 'integer',
            'grace_period_days' => 'integer',
            'late_fee_value' => 'float',
            'deposit_return_days' => 'integer',
            'termination_notice_days' => 'integer',
            'repair_terms' => 'array',
            // Ending early (App\Support\Terminations). Saved with forceFill only.
            'termination_requested_at' => 'datetime',
            'termination_end_date' => 'date:Y-m-d',
            'tenant_termination_confirmed_at' => 'datetime',
            'landlord_termination_confirmed_at' => 'datetime',
            'terminated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id', 'room_id');
    }

    /** Rent and utility bills of this contract (App\Models\Bill). */
    public function bills(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Bill::class, 'tenancy_id', 'tenant_id');
    }

    /** Messages between the tenant and the room's landlord during this stay (App\Support\MessageThread). */
    public function messages(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ApplicationMessage::class, 'tenancy_id', 'tenant_id');
    }

    /**
     * Where the stay is now, compared with $today (Philippine date):
     * ['state' => 'upcoming'|'active'|'ending'|'ended', 'days' => int, 'words' => 'Starts tomorrow'|...].
     * "ending" = 30 days or fewer left.
     */
    public function stayStatus(?\Carbon\CarbonInterface $today = null): array
    {
        $today = \Carbon\Carbon::parse(($today ?? now('Asia/Manila'))->toDateString());
        $plural = fn (int $n) => $n === 1 ? 'day' : 'days';
        if ($this->start_date && $this->start_date->copy()->startOfDay()->gt($today)) {
            $n = (int) $today->diffInDays($this->start_date->copy()->startOfDay());

            return ['state' => 'upcoming', 'days' => $n, 'words' => $n === 1 ? 'Starts tomorrow' : "Starts in {$n} {$plural($n)}"];
        }
        if (! $this->end_date) {
            return ['state' => 'active', 'days' => 0, 'words' => 'Active'];
        }
        $left = (int) $today->diffInDays($this->end_date->copy()->startOfDay(), false);
        if ($left < 0) {
            $n = -$left;

            return ['state' => 'ended', 'days' => $n, 'words' => "Contract ended {$n} {$plural($n)} ago"];
        }
        if ($left <= 30) {
            return ['state' => 'ending', 'days' => $left, 'words' => match ($left) {
                0 => 'Ends today',
                1 => 'Ends tomorrow',
                default => "Ends in {$left} days",
            }];
        }

        return ['state' => 'active', 'days' => $left, 'words' => 'Active'];
    }

    /** The move-in checklist of this contract (one, made when someone first opens it). */
    public function checklist(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MoveInChecklist::class, 'tenancy_id', 'tenant_id');
    }

    /**
     * A SHA-256 code of the agreement as the tenant reads it: the saved terms, rent, dates, room and both parties.
     * Saved when the tenant accepts, and printed on the contract, so either side can show which version was accepted.
     */
    public function agreementHash(): string
    {
        $terms = $this->contractTerms();
        ksort($terms);

        return hash('sha256', json_encode([
            'contract' => (int) $this->tenant_id,
            'tenant' => (int) $this->user_id,
            'room' => (int) $this->room_id,
            'start' => $this->start_date?->format('Y-m-d'),
            'end' => $this->end_date?->format('Y-m-d'),
            'terms' => $terms,
        ], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /** The day of the month rent is due (the start date's day), or null without a start date. */
    public function dueDay(): ?int
    {
        return $this->start_date ? (int) $this->start_date->format('j') : null;
    }

    /** True when the tenant has accepted the current version of this contract. */
    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    /**
     * Next day rent is due: the start date, or the next monthly anniversary of it on/after $today.
     * Null when that day falls after the end of the contract (nothing more to pay).
     */
    public function nextRentDue(?\Carbon\CarbonInterface $today = null): ?\Carbon\Carbon
    {
        if (! $this->start_date || ! $this->end_date) {
            return null;
        }
        $today = \Carbon\Carbon::parse(($today ?? now('Asia/Manila'))->toDateString());
        $due = $this->start_date->copy()->startOfDay();
        for ($n = 1; $due->lt($today); $n++) {
            $due = $this->start_date->copy()->startOfDay()->addMonthsNoOverflow($n);
        }

        return $due->lte($this->end_date) ? $due : null;
    }

    /**
     * The months of the stay, for the month strip on the tenant dashboard:
     * [['label' => 'Aug', 'year' => 2026, 'state' => 'past'|'now'|'next'], ...]
     */
    public function stayMonths(?\Carbon\CarbonInterface $today = null): array
    {
        if (! $this->start_date || ! $this->end_date || $this->end_date->lt($this->start_date)) {
            return [];
        }
        $now = ($today ?? now('Asia/Manila'))->format('Y-m');
        $m = $this->start_date->copy()->startOfMonth();
        $months = [];
        while ($m->lte($this->end_date) && count($months) < 36) {
            $key = $m->format('Y-m');
            $months[] = [
                'label' => $m->format('M'),
                'year' => (int) $m->format('Y'),
                'state' => $key < $now ? 'past' : ($key === $now ? 'now' : 'next'),
            ];
            $m->addMonthNoOverflow();
        }

        return $months;
    }

    /** When it was accepted, in Philippine time, e.g. "November 15, 2026 at 6:30 PM". */
    public function acceptedAtText(): ?string
    {
        return $this->accepted_at?->copy()->setTimezone('Asia/Manila')->format('F j, Y \a\t g:i A');
    }

    /** True when this contract has its own saved copy of the terms (contracts made before that feature don't). */
    public function hasSnapshot(): bool
    {
        return $this->terms !== null || $this->house_rules !== null || $this->repairs_policy !== null || $this->repair_terms !== null;
    }

    /** The contract's short code on pages and printouts: tenant_id 7 => "C007". */
    public static function code(int $id): string
    {
        return 'C' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
    }

    /**
     * The terms shown on the contract page:
     * 1. the copy saved on this contract, if there is one;
     * 2. otherwise (older contracts) the landlord's current template, or the standard format;
     * the rent comes from the copy, or else from the room's current price.
     */
    public function contractTerms(): array
    {
        if ($this->hasSnapshot()) {
            $terms = [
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
                'late_fee_value' => $this->late_fee_value,
                'deposit_return_days' => $this->deposit_return_days,
                'termination_notice_days' => $this->termination_notice_days,
                // Contracts saved before repair terms existed show the standard wording.
                'repair_terms' => ContractDefaults::repairTerms($this->repair_terms),
            ];
        } else {
            $terms = ContractTemplate::termsFor($this->room?->owner);
        }

        $terms['monthly_rent'] = $this->monthly_rent ?? (float) ($this->room?->price ?? 0);

        return $terms;
    }
}
