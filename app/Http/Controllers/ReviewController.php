<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Ratings and feedback: stars and an optional comment about a room, its landlord, or the website itself.
 * Everyone can read them (room page, /feedback); writing needs a logged-in, email-verified account:
 * rooms and landlords can only be rated by tenants who rented there, the website by any user except admins.
 * One review per person and target: sending again edits it. The landlord reads theirs on /landlord/reviews.
 */
class ReviewController extends Controller
{
    /** Reviews per page on /feedback and /landlord/reviews. */
    public const PER_PAGE = 10;

    /** GET /feedback — what people say about RSYNC, and the form to add yours. */
    public function site(Request $request)
    {
        $user = $request->user();

        return view('feedback', [
            'summary' => Review::summary(Review::SITE),
            'reviews' => Review::with('user:user_id,name')->visible()->about(Review::SITE)
                ->latest('id')->paginate(self::PER_PAGE)->withQueryString(),
            'mine' => Review::mine($user, Review::SITE),
            'canRate' => Review::canRate($user, Review::SITE),
            'msg' => $request->session()->pull('review_msg'),
            'err' => $request->session()->pull('review_err'),
        ]);
    }

    /** POST /reviews — type = room | landlord | site, room_id (not for site), rating 1-5, comment (optional). */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $type = $request->input('type');
        $type = is_string($type) && in_array($type, Review::TYPES, true) ? $type : null;
        $roomId = $request->input('room_id');
        $room = $type && $type !== Review::SITE && is_scalar($roomId) && ctype_digit((string) $roomId) ? Room::find((int) $roomId) : null;

        // Where to go back to: the room page (its Ratings part) or the feedback page.
        $to = fn (?string $msg, ?string $err) => redirect()
            ->to($type === Review::SITE || ! $room ? route('feedback') . '#rate' : route('rooms.show', $room->room_id) . '#reviews')
            ->with($err ? 'review_err' : 'review_msg', $err ?? $msg);

        if (! $type || ($type !== Review::SITE && ! $room)) {
            return $to(null, 'Please choose what you are rating.')->withInput($request->only('rating', 'comment'));
        }

        $comment = $request->input('comment');
        if (is_string($comment)) {
            $comment = trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", $comment)) ?? '');
            $request->merge(['comment' => $comment === '' ? null : $comment]);
        }
        $v = Validator::make($request->all(), [
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:' . Review::COMMENT_MAX],
        ], [
            'rating.required' => 'Please choose 1 to 5 stars.',
            'rating.integer' => 'Please choose 1 to 5 stars.',
            'rating.between' => 'Please choose 1 to 5 stars.',
            'comment.max' => 'Please keep your comment to ' . Review::COMMENT_MAX . ' characters or fewer.',
        ]);
        if ($v->fails()) {
            return $to(null, $v->errors()->first())->withInput($request->only('rating', 'comment'));
        }

        // Rooms and landlords: a stay of this tenant that has started (one review per stay). The website: not admins.
        $stay = $type === Review::SITE ? null : Review::stayFor($user, $type, $room);
        if ($type === Review::SITE ? ! Review::canRate($user, Review::SITE) : ! $stay) {
            $why = match ($type) {
                Review::ROOM => 'Only tenants who rented this room can rate it.',
                Review::LANDLORD => 'Only tenants who rented a room from this landlord can rate them.',
                default => 'Admins do not rate the website.',
            };

            return $to(null, $why);
        }

        $key = $type === Review::SITE ? Review::key(Review::SITE)
            : Review::key($type, $type === Review::LANDLORD ? (int) $room->owner_id : (int) $room->room_id, $stay->tenant_id);
        $existing = Review::where('user_id', $user->user_id)->where('target_key', $key)->first();
        if ($existing?->hidden_at) {
            return $to(null, 'An admin hid your earlier review because it broke the rules, so it cannot be changed.');
        }
        Review::updateOrCreate(
            ['user_id' => $user->user_id, 'target_key' => $key],
            [
                'type' => $type,
                'room_id' => $type === Review::ROOM ? $room->room_id : null,
                'landlord_id' => $type === Review::LANDLORD ? $room->owner_id : null,
                'tenancy_id' => $stay?->tenant_id,
                'rating' => (int) $v->validated()['rating'],
                'comment' => $v->validated()['comment'] ?? null,
            ],
        );

        return $to($existing ? 'Your rating was updated. Thank you!' : 'Thank you! Your rating was saved.', null);
    }

    /** GET /landlord/reviews — what tenants say about my rooms and about me. */
    public function landlord(Request $request)
    {
        $me = $request->user();
        $roomIds = Room::where('owner_id', $me->user_id)->pluck('room_id');

        $reviews = Review::with(['user:user_id,name', 'room:room_id,room_name'])->visible()
            ->where(function ($q) use ($me, $roomIds) {
                $q->where(fn ($w) => $w->where('type', Review::LANDLORD)->where('landlord_id', $me->user_id))
                    ->orWhere(fn ($w) => $w->where('type', Review::ROOM)->whereIn('room_id', $roomIds));
            })
            ->latest('id')->paginate(self::PER_PAGE)->withQueryString();

        // One grouped query for every room's average (not one per room: slow on a remote database).
        $stats = Review::query()->visible()->where('type', Review::ROOM)->whereIn('room_id', $roomIds)
            ->groupBy('room_id')->selectRaw('room_id, COUNT(*) AS n, AVG(rating) AS average')->get()->keyBy('room_id');
        $rooms = Room::where('owner_id', $me->user_id)->orderBy('room_name')->get(['room_id', 'room_name'])
            ->map(function (Room $r) use ($stats) {
                $s = $stats->get($r->room_id);
                $n = (int) ($s?->n ?? 0);

                return ['room' => $r, 'avg' => $n > 0 ? round((float) $s->average, 1) : null, 'count' => $n];
            });

        return view('landlord.reviews', [
            'landlordSummary' => Review::summary(Review::LANDLORD, $me->user_id),
            'rooms' => $rooms,
            'reviews' => $reviews,
        ]);
    }
}
