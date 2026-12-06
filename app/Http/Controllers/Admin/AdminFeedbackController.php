<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin: every rating and comment (rooms, landlords, the website). The admin can hide one that breaks the rules
 * (insults, spam, private details): it is kept but no longer shown or counted, and can be shown again.
 * Filter with ?type=room|landlord|site and ?show=hidden. Ported from the final-updates branch (R3im0n); hide instead of delete.
 */
class AdminFeedbackController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request)
    {
        $type = $request->query('type');
        $type = is_string($type) && in_array($type, Review::TYPES, true) ? $type : null;
        $hiddenOnly = $request->query('show') === 'hidden';

        $reviews = Review::with(['user:user_id,name,role', 'room:room_id,room_name', 'landlord:user_id,name'])
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($hiddenOnly, fn ($q) => $q->whereNotNull('hidden_at'))
            ->latest('id')->paginate(self::PER_PAGE)->withQueryString();
        if ($to = Pages::outOfRange($reviews)) {
            return redirect($to);
        }

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.feedback', [
            'reviews' => $reviews,
            'type' => $type,
            'hiddenOnly' => $hiddenOnly,
            'hiddenCount' => Review::whereNotNull('hidden_at')->count(),
            'site' => Review::summary(Review::SITE),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /admin/feedback/{id}/hide — hidden = 1 hides it, 0 shows it again. */
    public function hide(Request $request, int $id): RedirectResponse
    {
        $to = Pages::backTo('admin.feedback');
        $review = Review::find($id);
        if (! $review) {
            return redirect($to)->with('msg', 'err:That review was not found.');
        }
        $hide = $request->boolean('hidden');
        $review->forceFill(['hidden_at' => $hide ? now() : null, 'hidden_by' => $hide ? $request->user()->user_id : null])->save();
        \App\Models\AdminAuditLog::record($request->user(), $hide ? 'review.hidden' : 'review.shown', 'review', $review->id, ($hide ? 'Hid' : 'Showed again') . " a {$review->type} review ({$review->rating} of 5).");

        return redirect($to)->with('msg', $hide ? 'The review is hidden. It is kept, but nobody sees it or counts it.' : 'The review is shown again.');
    }
}
