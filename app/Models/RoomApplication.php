<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One row of `applications` = a user applying for a room.
 * Named "RoomApplication" so it isn't confused with Laravel's own Application class.
 *
 * Status: Pending (shown as "Waiting"), Verified, Rejected, Cancelled (the tenant withdrew).
 * Only Pending and Verified are "active": while active, the room's landlord sees the tenant's contact
 * details, answers and valid ID; Rejected and Cancelled are closed and hide them again.
 *
 * Viewing (seeing the room before deciding): viewing_at + viewing_status (requested, changed, confirmed)
 * + viewing_proposed_by (tenant, landlord). The other side confirms a proposed time, or proposes another one.
 */
class RoomApplication extends Model
{
    protected $table = 'applications';

    protected $primaryKey = 'application_id';

    public $timestamps = false;

    public const ACTIVE = ['Pending', 'Verified'];

    /** How long the tenant wants to stay (value => words). */
    public const STAY_LENGTHS = [
        'month' => '1 month',
        'semester' => '1 semester (about 5 months)',
        'school_year' => '1 school year (about 10 months)',
        'longer' => 'Longer than a school year',
    ];

    /** Short words for the landlord's list. */
    public const STAY_SHORT = ['month' => '1 month', 'semester' => '1 semester', 'school_year' => '1 school year', 'longer' => 'Over a year'];

    /** Best way to reach the tenant (value => words). */
    public const CONTACT_PREFS = ['call' => 'Call', 'text' => 'Text', 'email' => 'Email', 'messenger' => 'Messenger'];

    public const VIEWING_REQUESTED = 'requested';

    public const VIEWING_CHANGED = 'changed';

    public const VIEWING_CONFIRMED = 'confirmed';

    public const MAX_PEOPLE = 10;

    public const NOTE_MAX = 500;

    /** A viewing can be asked for up to this many days ahead. */
    public const VIEWING_DAYS_AHEAD = 30;

    protected $fillable = [
        'user_id',
        'room_id',
        'status',
        'applied_at',
        'move_in_date',
        'stay_length',
        'people_count',
        'contact_pref',
        'note',
        'viewing_at',
        'viewing_status',
        'viewing_proposed_by',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'room_id' => 'integer',
            'applied_at' => 'datetime',
            'move_in_date' => 'date',
            'people_count' => 'integer',
            'viewing_at' => 'datetime',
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

    /** The message thread between the tenant and the landlord (see App\Support\MessageThread). */
    public function messages(): HasMany
    {
        return $this->hasMany(ApplicationMessage::class, 'application_id', 'application_id');
    }

    /** Pending or Verified: still open. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn($query->qualifyColumn('status'), self::ACTIVE);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /** The word shown to people: Pending is "Waiting". */
    public static function statusWord(?string $status): string
    {
        return $status === 'Pending' ? 'Waiting' : (string) ($status ?: 'Waiting');
    }

    // ── Viewing ──

    public function hasViewing(): bool
    {
        return $this->viewing_at !== null && $this->viewing_status !== null;
    }

    /** A time one side proposed and the other has not answered yet. */
    public function viewingWaitsFor(string $side): bool
    {
        return $this->isActive() && $this->hasViewing()
            && $this->viewing_status !== self::VIEWING_CONFIRMED
            && $this->viewing_proposed_by !== $side
            && $this->viewing_at->isFuture();
    }

    public function viewingIsPast(): bool
    {
        return $this->hasViewing() && $this->viewing_at->isPast();
    }

    /** One side proposes a (new) time: the other side has to confirm it. */
    public function proposeViewing(CarbonInterface $at, string $by): void
    {
        $this->forceFill([
            'viewing_at' => $at,
            'viewing_status' => $this->hasViewing() ? self::VIEWING_CHANGED : self::VIEWING_REQUESTED,
            'viewing_proposed_by' => $by,
        ])->save();
    }

    public function confirmViewing(): void
    {
        $this->forceFill(['viewing_status' => self::VIEWING_CONFIRMED])->save();
    }

    /** "Sat, Nov 28 · 10:00 AM" */
    public function viewingWords(): ?string
    {
        return $this->viewing_at?->format('D, M j · g:i A');
    }

    // ── The tenant's answers in words ──

    public function stayWords(bool $short = true): ?string
    {
        return $this->stay_length ? (($short ? self::STAY_SHORT : self::STAY_LENGTHS)[$this->stay_length] ?? null) : null;
    }

    public function contactPrefWord(): ?string
    {
        return $this->contact_pref ? (self::CONTACT_PREFS[$this->contact_pref] ?? null) : null;
    }

    public function peopleWords(): ?string
    {
        return $this->people_count ? $this->people_count . ' ' . ($this->people_count === 1 ? 'person' : 'people') : null;
    }
}
