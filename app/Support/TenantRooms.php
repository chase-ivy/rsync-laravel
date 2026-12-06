<?php

namespace App\Support;

use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Phase B (adviser option 1A): one tenant account can rent several rooms at once (a running contract per room).
 * The tenant pages show a row of room buttons when there are 2 or more, and ?room=<tenancy id> picks one.
 *
 * Only the tenant's own Active contracts can be picked: any other number (someone else's contract, an ended one,
 * text) is ignored, so nothing of another contract is ever shown.
 */
class TenantRooms
{
    /** The tenant's Active contracts (room, cover photo and landlord loaded), oldest start first. */
    public static function active(User $user): Collection
    {
        return Tenancy::with(['room' => fn ($q) => $q->withListingInfo(), 'room.owner:user_id,name', 'checklist'])
            ->where('user_id', $user->user_id)
            ->where('status', 'Active')
            ->orderBy('start_date')
            ->orderBy('tenant_id')
            ->get();
    }

    /**
     * The contract picked with ?room= (one of $bookings), or null when none or an unknown one was asked for.
     * With exactly one running contract that one is always picked: one room changes nothing.
     */
    public static function picked(Request $request, Collection $bookings): ?Tenancy
    {
        if ($bookings->count() === 1) {
            return $bookings->first();
        }
        $id = self::requested($request);

        return $id === null ? null : $bookings->first(fn ($b) => (int) $b->tenant_id === $id);
    }

    /** The ?room= number, if it is a plain positive number. */
    public static function requested(Request $request): ?int
    {
        $raw = $request->query('room');

        return is_string($raw) && ctype_digit($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    /**
     * One of the tenant's own Active contracts by id (for forms that post a tenancy_id), or null.
     * The server never trusts the number alone: it must be this tenant's, and running.
     */
    public static function own(User $user, mixed $tenancyId): ?Tenancy
    {
        if (! is_scalar($tenancyId) || ! ctype_digit((string) $tenancyId)) {
            return null;
        }

        return Tenancy::with('room:room_id,room_name,owner_id', 'room.owner:user_id,name')
            ->whereKey((int) $tenancyId)
            ->where('user_id', $user->user_id)
            ->where('status', 'Active')
            ->first();
    }

    /** The landlord's first name for buttons and short sentences ("Message Nora", "Nora confirms it"). */
    public static function landlordFirst(?Tenancy $t, string $fallback = 'your landlord'): string
    {
        $name = trim((string) $t?->room?->owner?->name);

        return $name === '' ? $fallback : (explode(' ', $name)[0] ?: $name);
    }

    /** How many Active contracts the tenant has (the top bar says "My rooms" from 2). */
    public static function count(User $user): int
    {
        return Tenancy::where('user_id', $user->user_id)->where('status', 'Active')->count();
    }
}
