<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of `reviews`: a 1-5 star rating with an optional comment about a room, a landlord or the website.
 * A person has one review per target (sending again edits it). Who may rate what: see canRate().
 */
class Review extends Model
{
    protected $table = 'reviews';

    protected $fillable = ['user_id', 'type', 'room_id', 'landlord_id', 'target_key', 'rating', 'comment'];

    public const ROOM = 'room';

    public const LANDLORD = 'landlord';

    public const SITE = 'site';

    public const TYPES = [self::ROOM, self::LANDLORD, self::SITE];

    public const COMMENT_MAX = 1000;

    protected function casts(): array
    {
        return ['user_id' => 'integer', 'room_id' => 'integer', 'landlord_id' => 'integer', 'rating' => 'integer'];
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

    /** "room:12", "landlord:3" or "site": one review per person and target. */
    public static function key(string $type, ?int $id = null): string
    {
        return $type === self::SITE ? 'site' : $type . ':' . (int) $id;
    }

    /**
     * Average and number of reviews of one target.
     *
     * @return array{avg: ?float, count: int}  avg is rounded to one decimal, null when nobody rated yet
     */
    public static function summary(string $type, ?int $id = null): array
    {
        $row = self::query()->where('target_key', self::key($type, $id))
            ->selectRaw('COUNT(*) AS n, AVG(rating) AS average')->first();
        $n = (int) ($row?->n ?? 0);

        return ['avg' => $n > 0 ? round((float) $row->average, 1) : null, 'count' => $n];
    }

    /**
     * Who may rate what. The website: anyone logged in except admins (they moderate). A room: a tenant who rented
     * that room (a stay that is running or finished). A landlord: a tenant who rented one of that landlord's rooms.
     */
    public static function canRate(?User $user, string $type, ?Room $room = null): bool
    {
        if (! $user) {
            return false;
        }
        if ($type === self::SITE) {
            return $user->role !== 'admin';
        }
        if ($user->role !== 'tenant' || ! $room) {
            return false;
        }
        if ($type === self::ROOM) {
            return Tenancy::where('user_id', $user->user_id)->where('room_id', $room->room_id)->exists();
        }

        return $type === self::LANDLORD && $room->owner_id !== null
            && Tenancy::where('user_id', $user->user_id)
                ->whereIn('room_id', Room::where('owner_id', $room->owner_id)->select('room_id'))
                ->exists();
    }

    /** "Kobe B." style name for a public list (never the email). */
    public function reviewerName(): string
    {
        return $this->user ? \App\Support\PublicNav::shortName($this->user) : 'A former user';
    }
}
