<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of `reviews`: a 1-5 star rating with an optional comment about a room, a landlord or the website.
 * Ported from the final-updates branch (R3im0n). Rules:
 * - A room or a landlord can only be rated by the tenant of a stay there that has started (running or finished):
 *   one review per stay and target (sending again edits it). See stayFor().
 * - Nobody rates their own room or themselves. Admins do not rate (they moderate).
 * - The website: any logged-in person except admins, one review each.
 * - An admin can hide an abusive review (hidden_at): it is kept but not shown or counted.
 */
class Review extends Model
{
    protected $table = 'reviews';

    protected $fillable = ['user_id', 'type', 'room_id', 'landlord_id', 'tenancy_id', 'target_key', 'rating', 'comment'];

    public const ROOM = 'room';

    public const LANDLORD = 'landlord';

    public const SITE = 'site';

    public const TYPES = [self::ROOM, self::LANDLORD, self::SITE];

    public const COMMENT_MAX = 1000;

    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'room_id' => 'integer', 'landlord_id' => 'integer', 'tenancy_id' => 'integer',
            'rating' => 'integer', 'hidden_at' => 'datetime', 'hidden_by' => 'integer',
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

    public function landlord(): BelongsTo
    {
        return $this->belongsTo(User::class, 'landlord_id', 'user_id');
    }

    /** Reviews that are shown (not hidden by an admin). */
    public function scopeVisible(Builder $q): Builder
    {
        return $q->whereNull('hidden_at');
    }

    /** The reviews of one target that the public sees: a room, a landlord, or the website. */
    public function scopeAbout(Builder $q, string $type, ?int $id = null): Builder
    {
        return match ($type) {
            self::ROOM => $q->where('type', self::ROOM)->where('room_id', $id),
            self::LANDLORD => $q->where('type', self::LANDLORD)->where('landlord_id', $id),
            default => $q->where('type', self::SITE),
        };
    }

    /** "room:12:stay:45", "landlord:3:stay:45" or "site": one review per person, stay and target. */
    public static function key(string $type, ?int $id = null, ?int $tenancyId = null): string
    {
        return $type === self::SITE ? 'site' : $type . ':' . (int) $id . ':stay:' . (int) $tenancyId;
    }

    /**
     * Average and number of visible reviews of one target.
     *
     * @return array{avg: ?float, count: int}  avg is rounded to one decimal, null when nobody rated yet
     */
    public static function summary(string $type, ?int $id = null): array
    {
        $row = self::query()->visible()->about($type, $id)
            ->selectRaw('COUNT(*) AS n, AVG(rating) AS average')->first();
        $n = (int) ($row?->n ?? 0);

        return ['avg' => $n > 0 ? round((float) $row->average, 1) : null, 'count' => $n];
    }

    /**
     * The stay that lets this person rate the room (type room) or its landlord (type landlord), or null.
     * A stay counts once it has started: Active with a start date today or earlier, or Left (finished).
     * The newest such stay is used, so a tenant who comes back can rate the new stay too.
     */
    public static function stayFor(?User $user, string $type, ?Room $room): ?Tenancy
    {
        if (! $user || $user->role !== 'tenant' || ! $room || ! in_array($type, [self::ROOM, self::LANDLORD], true)) {
            return null;
        }
        if ($room->owner_id === null || (int) $room->owner_id === (int) $user->user_id) {
            return null;   // nobody rates their own room or themselves
        }
        $today = now('Asia/Manila')->toDateString();

        return Tenancy::where('user_id', $user->user_id)
            ->when(
                $type === self::ROOM,
                fn ($q) => $q->where('room_id', $room->room_id),
                fn ($q) => $q->whereIn('room_id', Room::where('owner_id', $room->owner_id)->select('room_id')),
            )
            ->where(fn ($q) => $q->where('status', 'Left')
                ->orWhere(fn ($w) => $w->where('status', 'Active')->whereDate('start_date', '<=', $today)))
            ->orderByDesc('start_date')->orderByDesc('tenant_id')
            ->first();
    }

    /** May this person rate this target now? */
    public static function canRate(?User $user, string $type, ?Room $room = null): bool
    {
        if ($type === self::SITE) {
            return $user !== null && $user->role !== 'admin';
        }

        return self::stayFor($user, $type, $room) !== null;
    }

    /** The person's own review of this target for their current stay (or the website), or null. */
    public static function mine(?User $user, string $type, ?Room $room = null): ?self
    {
        if (! $user) {
            return null;
        }
        if ($type === self::SITE) {
            return self::where('user_id', $user->user_id)->where('target_key', self::key(self::SITE))->first();
        }
        $stay = self::stayFor($user, $type, $room);
        if (! $stay) {
            return null;
        }
        $id = $type === self::LANDLORD ? (int) $room->owner_id : (int) $room->room_id;

        return self::where('user_id', $user->user_id)->where('target_key', self::key($type, $id, $stay->tenant_id))->first();
    }

    /** "Kobe B." style name for a public list (never the email). */
    public function reviewerName(): string
    {
        return $this->user ? \App\Support\PublicNav::shortName($this->user) : 'A former user';
    }
}
