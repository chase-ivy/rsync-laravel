<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin: every rating and comment (rooms, landlords, the website). The admin can remove one that breaks the
 * rules (insults, spam). Filter with ?type=room|landlord|site.
 */
class AdminFeedbackController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request)
    {
        $type = $request->query('type');
        $type = is_string($type) && in_array($type, Review::TYPES, true) ? $type : null;

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.feedback', [
            'reviews' => Review::with(['user:user_id,name,role', 'room:room_id,room_name', 'landlord:user_id,name'])
                ->when($type, fn ($q) => $q->where('type', $type))
                ->latest('id')->paginate(self::PER_PAGE)->withQueryString(),
            'type' => $type,
            'site' => Review::summary(Review::SITE),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /admin/feedback/{id}/delete */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $review = Review::find($id);
        if (! $review) {
            return redirect()->route('admin.feedback')->with('msg', 'err:That review was not found.');
        }
        $review->delete();

        return redirect()->route('admin.feedback', array_filter(['type' => $request->input('type')]))->with('msg', 'The review was removed.');
    }
}
