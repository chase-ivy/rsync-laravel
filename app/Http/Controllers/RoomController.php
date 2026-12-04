<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\Room;
use App\Support\RoomFilters;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Replaces rooms.php (all rooms) and room_detail.php (one room).
 */
class RoomController extends Controller
{
    /** Room cards per page on /rooms (6 rows of 4 on a laptop). */
    public const PER_PAGE = 24;

    /** GET /rooms — every listed room, with the same filters as the home page (see RoomFilters). rooms.php?name=... still works. */
    public function index(Request $request)
    {
        $browse = RoomFilters::browse($request);
        $rooms = $browse['rooms'];
        $page = min(LengthAwarePaginator::resolveCurrentPage(), max(1, (int) ceil($rooms->count() / self::PER_PAGE)));

        return view('rooms.index', $browse + [
            // The cards are paged (?page=2, filters kept); the map still shows every matching room.
            'cards' => new LengthAwarePaginator($rooms->forPage($page, self::PER_PAGE)->values(), $rooms->count(), self::PER_PAGE, $page, [
                'path' => $request->url(),
                'query' => $request->query(),
                'fragment' => 'rooms',
            ]),
            'total' => $rooms->count(),
            'mapRooms' => RoomFilters::mapPins($rooms),
        ]);
    }

    /** GET /rooms/suggest?q=lo — suggestions for the keyword box while typing (JSON). */
    public function suggest(Request $request)
    {
        $q = $request->query('q');

        return response()->json(RoomFilters::suggest(is_string($q) ? $q : ''));   // ?q[]=x must not crash
    }

    /** GET /rooms/{id} — like room_detail.php?id=... ; unknown room → back to the list. */
    public function show(string $id)
    {
        $room = ctype_digit($id) ? Room::withListingInfo()->find((int) $id) : null;

        if (! $room) {
            return redirect()->route('rooms.index');
        }

        $images = $room->images()->orderBy('image_id')->get();
        $user = request()->user();
        $landlordId = $room->owner_id ? (int) $room->owner_id : null;

        return view('rooms.show', [
            'room' => $room,
            'images' => $images,
            // The occupant count is not shown to the public any more; it only decides "Room Full".
            'full' => (int) $room->current_occupants >= max(1, (int) ($room->max_occupants ?? 1)),
            // Ratings and feedback (public to read; tenants who rented here can write).
            'roomSummary' => Review::summary(Review::ROOM, $room->room_id),
            'landlordSummary' => $landlordId ? Review::summary(Review::LANDLORD, $landlordId) : ['avg' => null, 'count' => 0],
            'reviews' => Review::with('user:user_id,name')->where('type', Review::ROOM)->where('room_id', $room->room_id)->latest('id')->limit(10)->get(),
            'landlordReviews' => $landlordId ? Review::with('user:user_id,name')->where('type', Review::LANDLORD)->where('landlord_id', $landlordId)->latest('id')->limit(5)->get() : collect(),
            'myRoomReview' => $user ? Review::where('user_id', $user->user_id)->where('target_key', Review::key(Review::ROOM, $room->room_id))->first() : null,
            'myLandlordReview' => $user && $landlordId ? Review::where('user_id', $user->user_id)->where('target_key', Review::key(Review::LANDLORD, $landlordId))->first() : null,
            'canRateRoom' => Review::canRate($user, Review::ROOM, $room),
            'canRateLandlord' => Review::canRate($user, Review::LANDLORD, $room),
            'landlordName' => $room->owner ? \App\Support\PublicNav::shortName($room->owner) : null,
        ]);
    }
}