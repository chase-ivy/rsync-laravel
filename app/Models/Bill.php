<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One row of `bills`: something a tenant has to pay by a due date (rent, water, electricity, …).
 * due_date is written as plain "Y-m-d" text, like the other date columns in this app.
 */
class Bill extends Model
{
    protected $table = 'bills';

    protected $primaryKey = 'bill_id';

    protected $fillable = [
        'tenancy_id',
        'type',
        'label',
        'amount',
        'due_date',
        'status',
        'reported_at',
        'paid_at',
        'reminders_sent',
    ];

    public const UNPAID = 'unpaid';

    public const REPORTED = 'reported';

    public const PAID = 'paid';

    /** All kinds of bill, with the words shown on screen. */
    public const TYPES = ['rent' => 'Rent', 'water' => 'Water', 'electricity' => 'Electricity', 'internet' => 'Internet', 'other' => 'Other'];

    /** What a landlord can add by hand (rent comes from the contract). */
    public const UTILITY_TYPES = ['water', 'electricity', 'internet', 'other'];

    protected function casts(): array
    {
        return [
            'tenancy_id' => 'integer',
            'amount' => 'decimal:2',
            'due_date' => 'date:Y-m-d',
            'reported_at' => 'datetime',
            'paid_at' => 'datetime',
            'reminders_sent' => 'array',
        ];
    }

    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class, 'tenancy_id', 'tenant_id');
    }

    /** Bills of contracts in rooms this landlord owns. */
    public function scopeOwnedBy(Builder $query, int $landlordId): Builder
    {
        return $query->whereHas('tenancy.room', fn ($q) => $q->where('owner_id', $landlordId));
    }

    /** Bills of this tenant's running contracts. */
    public function scopeForTenant(Builder $query, int $userId): Builder
    {
        return $query->whereHas('tenancy', fn ($q) => $q->where('user_id', $userId)->where('status', 'Active'));
    }

    /** "Rent", "Water", or the landlord's own words ("November water"). */
    public function title(): string
    {
        return $this->label ?: (self::TYPES[$this->type] ?? ucfirst((string) $this->type));
    }

    /** Whole days from $today to the due date: 7 = a week left, 0 = due today, -2 = two days late. */
    public function daysLeft(Carbon $today): int
    {
        return (int) round($today->diffInDays($this->due_date->copy()->startOfDay(), false));
    }

    /**
     * Which reminder is the current one for a bill with $daysLeft days to go (null = too early for any).
     * 'lead_N' = the closest "N days before" step already reached, 'due' = due today, 'overdue' = late.
     * Using the closest step means a bill added 3 days before the due date gets ONE "lead_7" reminder,
     * not a pile of missed ones, and a missed cron day never loses a reminder.
     *
     * @param  list<int>  $remindDays
     */
    public static function stageFor(int $daysLeft, array $remindDays): ?string
    {
        if ($daysLeft < 0) {
            return 'overdue';
        }
        if ($daysLeft === 0) {
            return 'due';
        }
        $reached = array_filter($remindDays, fn (int $d) => $daysLeft <= $d);

        return $reached ? 'lead_' . min($reached) : null;
    }

    public function hasReminded(string $stage): bool
    {
        return in_array($stage, $this->reminders_sent ?? [], true);
    }

    public function markReminded(string $stage): void
    {
        $this->reminders_sent = array_values(array_unique([...($this->reminders_sent ?? []), $stage]));
        $this->save();
    }
}
