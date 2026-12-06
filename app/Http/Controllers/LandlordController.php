<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\Room;
use App\Models\Subscription;
use App\Models\RoomApplication;
use App\Models\RoomImage;
use App\Models\Tenancy;
use App\Models\User;
use App\Support\RoomPhotos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Replaces landlord_dashboard.php: the room table, Add / Edit / Delete room and room photos
 * (oopPHP::add_room, update_room, delete_room, get_room_images, delete_image).
 *
 * Every action only works on rooms the logged-in landlord owns.
 */
class LandlordController extends Controller
{
    /** Most photos one room can have (same as before). */
    public const MAX_IMAGES = 8;

    /** GET /landlord/dashboard */
    public function index(Request $request)
    {
        $landlord = $request->user();

        $rooms = Room::withListingInfo()
            ->where('owner_id', $landlord->user_id)
            ->with(['images' => fn ($q) => $q->orderBy('image_id')])
            ->withCount(['applications as waiting_count' => fn ($q) => $q->where('status', 'Pending')])   // "2 waiting" on each card
            ->orderByDesc('created_at')
            ->orderByDesc('room_id')
            ->get();

        // Active tenants per room, for "Living here" on each card.
        $tenantMap = Tenancy::with('user:user_id,name')
            ->whereIn('room_id', $rooms->pluck('room_id'))
            ->where('status', 'Active')
            ->orderBy('tenant_id')
            ->get()
            ->groupBy('room_id');

        // "Add tenant" only offers people who applied to that room and were verified,
        // so a landlord never sees the names of every tenant account on the site.
        $tenantUsers = RoomApplication::with('user:user_id,name')
            ->whereIn('room_id', $rooms->pluck('room_id'))
            ->where('status', 'Verified')
            ->orderBy('application_id')
            ->get()
            ->filter(fn (RoomApplication $a) => $a->user !== null)
            ->map(fn (RoomApplication $a) => ['room' => $a->room_id, 'id' => $a->user_id, 'name' => $a->user->name])
            ->values();

        // Rent payment summary: payments of the people who rent my rooms. Admin confirms them; the landlord sees the result.
        $tenantIds = Tenancy::whereIn('room_id', Room::where('owner_id', $landlord->user_id)->select('room_id'))->select('user_id');
        $monthStart = now('Asia/Manila')->startOfMonth()->toDateString();
        $paySum = \App\Models\Payment::toBase()->whereIn('user_id', $tenantIds)
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'Verified' THEN amount ELSE 0 END), 0) AS confirmed, "
                . "COALESCE(SUM(CASE WHEN status = 'Verified' AND \"date\" >= ? THEN amount ELSE 0 END), 0) AS month, "
                . "COALESCE(SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END), 0) AS waiting", [$monthStart])
            ->first();

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('landlord.dashboard', [
            'paySum' => $paySum,
            'rooms' => $rooms,
            'tenantMap' => $tenantMap,
            'tenantUsers' => $tenantUsers,
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
            'uploadStatus' => $request->session()->pull('upload_status'),
            'slots' => \App\Support\ViewingTime::slots(),   // "Pick another time" for a viewing
            'ratings' => Review::summary(Review::LANDLORD, $landlord->user_id),   // "4.5 landlord rating" in the header
            'unreadByRoom' => \App\Support\MessageThread::unreadByRoom($landlord),   // new messages from applicants, per room
        ]);
    }

    /** POST /landlord/notifications/read — "Mark all as read" (older form; the bell uses POST /notices/read). */
    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('landlord.dashboard')->with('msg', 'All notices were marked as read.');
    }

    /** POST /landlord/rooms — "Save Room" in the Add Room window. */
    public function store(Request $request): RedirectResponse
    {
        // The plan decides whether another room can be added (cancelled, or the plan's room limit reached).
        [$mayAdd, $why] = Subscription::canAddRoom($request->user());
        if (! $mayAdd) {
            return $this->formBack($request, 'add', ['room_name', $why]);
        }
        // A new room always needs a written address and a real description (at least Room::DESCRIPTION_MIN characters).
        if ($error = $this->validateRoom($request, true, true)) {
            return $this->formBack($request, 'add', $error);
        }
        // New rule: a room needs at least one photo (the cover).
        if (count(array_filter((array) $request->file('images', []))) === 0) {
            return $this->formBack($request, 'add', ['images', 'Please add at least one photo of the room.']);
        }

        $room = Room::create([
            'owner_id' => $request->user()->user_id,
            'room_name' => $request->input('room_name'),
            'price' => (int) $request->input('price'),
            'description' => $this->description($request),
            'status' => 'Available',
            'max_occupants' => max(1, (int) $request->input('max_occupants')),
            'latitude' => $this->coordinate($request, 'latitude'),
            'longitude' => $this->coordinate($request, 'longitude'),
            'address' => $this->address($request),
            'amenities' => $this->amenities($request),
            'utilities' => $this->utilities($request),
            'price_type' => $request->input('price_type') ?: Room::DEFAULT_PRICE_TYPE,
        ]);
        $saved = $this->saveImages($room, $request->file('images', []), self::MAX_IMAGES);
        if ($saved === 0) {
            // Every upload failed: don't keep a room without photos.
            $room->delete();
            return $this->back("err:We couldn't upload the photos, so the room was not added. Please try again.");
        }
        $request->session()->put('upload_status', "{$saved} image(s) stored successfully.");

        return $this->back('Room added successfully.');

       
    }

    /** POST /landlord/rooms/update — "Update Room" in the Edit Room window. New photos are added to the old ones. */
    public function update(Request $request): RedirectResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));
        if (! $room) {
            return $this->back('err:Failed to update. You can only change your own rooms.');
        }
        // Rooms added before addresses existed may be saved without one (the window asks for it);
        // a room that already has an address can't have it removed.
        if ($error = $this->validateRoom($request, filled($room->address), false)) {
            return $this->formBack($request, 'edit', $error);
        }

        $room->update([
            'room_name' => $request->input('room_name'),
            'price' => (int) $request->input('price'),
            'description' => $this->description($request),
            'max_occupants' => max(1, (int) $request->input('max_occupants')),
            'address' => $this->address($request),
            'amenities' => $this->amenities($request),   // unticked boxes are not sent, so a missing list means "none"
            'utilities' => $this->utilities($request),   // same: nothing ticked = the tenants pay every utility
            // Old forms without the choice keep the room's current price type.
            'price_type' => $request->input('price_type') ?: ($room->price_type ?: Room::DEFAULT_PRICE_TYPE),
        ] + ($request->has('latitude') || $request->has('longitude') ? [   // the form always sends the pin; an empty one removes it
            'latitude' => $this->coordinate($request, 'latitude'),
            'longitude' => $this->coordinate($request, 'longitude'),
        ] : []));

        $slots = max(0, self::MAX_IMAGES - $room->images()->count());
        $saved = $this->saveImages($room, $request->file('images', []), $slots);
        if ($saved > 0) {
            $request->session()->put('upload_status', "{$saved} new image(s) added.");
        }

        return $this->back('Room updated.');
    }

    /** POST /landlord/rooms/delete — answers {"status":"deleted"} like before. */
    public function destroy(Request $request): JsonResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));
        if (! $room) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized']);
        }

        // Deleting would also erase the tenants' contracts, so a room with people living in it cannot be deleted.
        if ($room->activeTenancies()->exists()) {
            return response()->json(['status' => 'error', 'message' => 'This room still has tenants. Move them out first, then delete the room.'], 422);
        }

        $files = $room->images()->pluck('filename');
        $room->delete();   // its photo rows, tenants and applications are removed by the database (ON DELETE CASCADE)

        // Remove the photo files too, so they can no longer be opened by their web address.
        foreach ($files as $file) {
            RoomPhotos::delete($file);   // fine if the file is already gone
        }

        return response()->json(['status' => 'deleted']);
    }

    /** POST /landlord/rooms/status — put an empty room Under Maintenance, or make it available again. */
    public function setStatus(Request $request): RedirectResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));
        if (! $room) {
            return $this->back('err:You can only change your own rooms.');
        }

        if ($request->input('status') === Room::STATUS_MAINTENANCE) {
            if ($room->activeTenancies()->exists()) {
                return $this->back('err:This room has tenants. Move them out before putting it under maintenance.');
            }
            $room->update(['status' => Room::STATUS_MAINTENANCE]);
            \App\Support\RoomFilters::forgetListed();

            return $this->back("{$room->room_name} is now under maintenance and hidden from the room list.");
        }

        $room->update(['status' => Room::STATUS_AVAILABLE]);
        $room->syncStatus();
        \App\Support\RoomFilters::forgetListed();

        return $this->back("{$room->room_name} is available again.");
    }

    /** POST /landlord/rooms/images — the photos shown in the Edit Room window. */
    public function images(Request $request): JsonResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));

        return response()->json($room
            ? $room->images()->orderBy('image_id')->get(['image_id', 'room_id', 'filename', 'sort_order'])
            : []);
    }

    /** POST /landlord/rooms/images/delete — the ✕ on a photo. */
    public function destroyImage(Request $request): JsonResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));
        if (! $room) {
            return response()->json(['status' => 'error', 'message' => 'Unauthorized']);
        }

        $image = $room->images()->whereKey((int) $request->input('image_id'))->first();
       
        if (! $image) {
            return response()->json(['status' => 'error', 'message' => 'Image not found']);
        }
        // A room must keep at least one photo.
        if ($room->images()->count() <= 1) {
            return response()->json(['status' => 'error', 'message' => 'A room needs at least one photo. Add a new photo first, then remove this one.']);
        }
        $image->delete();
        RoomPhotos::delete($image->filename);   // fine if the file is already gone

        // Renumber so the first remaining photo is the cover (sort_order 0).
        $remaining = $room->images()->orderBy('image_id')->get();   // images() is already sorted by sort_order
        foreach ($remaining as $order => $img) {
            $img->update(['sort_order' => $order]);
        }

        return response()->json(['status' => 'deleted', 'remaining' => $remaining->count()]);
    }

    // ---------------------------------------------------------------- helpers

    /** The room, if it exists and belongs to the logged-in landlord. */
    private function ownRoom(Request $request, mixed $roomId): ?Room
    {
        if (! ctype_digit((string) $roomId)) {
            return null;
        }

        return Room::whereKey((int) $roomId)->where('owner_id', $request->user()->user_id)->first();
    }

    /** Server-side checks for the Add / Edit form. Returns the first problem as [field, message], or null. */
    private function validateRoom(Request $request, bool $addressRequired, bool $descriptionRequired = false): ?array
    {
        $v = Validator::make($request->all(), [
            'room_name' => ['required', 'string', 'max:100'],
            'address' => [$addressRequired ? 'required' : 'nullable', 'string', 'min:5', 'max:255'],
            'amenities' => ['nullable', 'array'],
            'amenities.*' => ['string', 'in:' . implode(',', array_keys(Room::AMENITIES))],
            'utilities' => ['nullable', 'array'],
            'utilities.*' => ['string', 'in:' . implode(',', array_keys(Room::UTILITIES))],
            'price' => ['required', 'integer', 'min:0'],
            // The window always sends it (required radio); a request without it keeps the default / current type.
            'price_type' => ['nullable', 'string', 'in:' . implode(',', array_keys(Room::PRICE_TYPES))],
            'max_occupants' => ['required', 'integer', 'min:1', 'max:100'],
            // New listings: a real description. Editing an older room may still leave it empty.
            'description' => $descriptionRequired
                ? ['required', 'string', 'min:' . Room::DESCRIPTION_MIN, 'max:5000']
                : ['nullable', 'string', 'max:5000'],
            // Map pin: optional, but latitude and longitude come together.
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'images' => ['array', 'max:' . self::MAX_IMAGES],
            // Security fix: the old page saved any file type; now only real pictures up to 5 MB.
            'images.*' => ['image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ], [
            'address.required' => 'Please enter the address of the room (street and barangay), e.g. 12 Lower Magsaysay Ave, Brgy. Lourdes.',
            'address.min' => 'Please enter the full address of the room (street and barangay).',
            'address.max' => 'The address must be 255 characters or fewer.',
            'price_type.in' => 'Please choose whether the price is per person or for the whole room.',
            'description.required' => 'Please describe the room so tenants know what to expect: the room, the house rules and what is nearby.',
            'description.min' => 'Please write a little more about the room: at least ' . Room::DESCRIPTION_MIN . ' characters about the room, the house rules and what is nearby.',
            'utilities.array' => 'Please choose utilities from the list.',
            'utilities.*.in' => 'Please choose utilities from the list.',
            'amenities.array' => 'Please choose amenities from the list.',
            'amenities.*.in' => 'Please choose amenities from the list.',
            'images.*.image' => 'Only picture files can be uploaded.',
            'images.*.mimes' => 'Pictures must be JPG, PNG, GIF or WEBP.',
            'images.*.max' => 'Each picture must be 5 MB or smaller.',
        ]);

        if (! $v->fails()) {
            return null;
        }
        $field = array_key_first($v->errors()->messages());

        return [$field, $v->errors()->first($field)];
    }

    /**
     * Saves up to $limit uploaded photos to public/images and adds them after the room's existing photos.
     * File names follow the old pattern: uniqid() + "_" + cleaned original name.
     */
        private function saveImages(Room $room, array $files, int $limit): int
    {
        $files = array_slice(array_values(array_filter($files, fn ($f) => $f instanceof UploadedFile && $f->isValid())), 0, $limit);
        if (! $files) {
            return 0;
        }

        // New photos go after the existing ones (the first photo of a room is the cover, sort_order 0).
        $max = DB::table('room_images')->where('room_id', $room->room_id)->max('sort_order');
        $next = $max === null ? 0 : (int) $max + 1;

        $saved = 0;
        foreach ($files as $file) {
            $name = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($file->getClientOriginalName()));
            try {
                RoomPhotos::store($file, $name);
            } catch (\Throwable $e) {
                report($e);   // written to the log; the room itself is still saved
                continue;
            }
            RoomImage::create(['room_id' => $room->room_id, 'filename' => $name, 'sort_order' => $next + $saved]);
            $saved++;
        }

        return $saved;
    }
    /** The address with extra spaces removed, or null when empty. */
    private function address(Request $request): ?string
    {
        $text = preg_replace('/\s+/', ' ', trim((string) $request->input('address', '')));

        return $text === '' ? null : $text;
    }

    /** Ticked amenities in the fixed order of Room::AMENITIES (no duplicates). */
    private function amenities(Request $request): array
    {
        $chosen = array_map('strval', (array) $request->input('amenities', []));

        return array_values(array_filter(array_keys(Room::AMENITIES), fn ($key) => in_array($key, $chosen, true)));
    }

    /** Ticked utilities (water, electricity) in the fixed order of Room::UTILITIES (no duplicates). Nothing ticked = []. */
    private function utilities(Request $request): array
    {
        $chosen = array_map('strval', (array) $request->input('utilities', []));

        return array_values(array_filter(array_keys(Room::UTILITIES), fn ($key) => in_array($key, $chosen, true)));
    }

    /** The description with line breaks kept and the ends trimmed, or null when empty. */
    private function description(Request $request): ?string
    {
        $text = trim(str_replace("\r\n", "\n", (string) $request->input('description', '')));

        return $text === '' ? null : $text;
    }

    /** A map coordinate from the form, rounded to 7 decimals (about 1 cm), or null when empty. */
    private function coordinate(Request $request, string $key): ?float
    {
        return $request->filled($key) ? round((float) $request->input($key), 7) : null;
    }

    /**
     * The Add / Edit window was sent back: the message as before, plus the typed values (old input, photos can't be
     * kept by browsers) and the field with the problem, so the page reopens the window on the right step.
     * $form = 'add' or 'edit'; $error = [field, message].
     */
    private function formBack(Request $request, string $form, array $error): RedirectResponse
    {
        [$field, $message] = $error;

        return $this->back('err:' . $message)
            ->withInput($request->except('images', '_token'))
            ->withErrors([$field => $message])
            // Also as a plain list: sessions are stored as JSON here (config/session.php), which drops the error bag object.
            ->with('room_form', $form)
            ->with('room_error', ['field' => $field, 'message' => $message]);
    }

    private function back(string $msg): RedirectResponse
    {
        return redirect()->route('landlord.dashboard')->with('msg', $msg);
    }
}