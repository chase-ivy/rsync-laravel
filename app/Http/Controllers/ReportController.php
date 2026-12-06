<?php

namespace App\Http\Controllers;

use App\Models\Report;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * "Report this listing" and "Report the landlord" on the room page. Tenants only, with a verified email.
 * A listing can be reported by any tenant; a landlord only by a tenant who dealt with that room (applied or rented).
 * One open report per person and target. Admins read them on /admin/reports; the landlord is not told who reported.
 */
class ReportController extends Controller
{
    /** POST /reports — type = listing | landlord, room_id, reason (key), message. */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $type = $request->input('type');
        $type = in_array($type, [Report::LISTING, Report::LANDLORD], true) ? $type : null;
        $roomId = $request->input('room_id');
        $room = is_scalar($roomId) && ctype_digit((string) $roomId) ? Room::find((int) $roomId) : null;
        if (! $type || ! $room) {
            return redirect()->route('rooms.index');
        }
        $back = fn (?string $msg, ?string $err) => redirect()->to(route('rooms.show', $room->room_id) . '#report')
            ->with($err ? 'report_err' : 'report_msg', $err ?? $msg)
            ->withInput($request->only('type', 'reason', 'message'));

        if ($user->role !== 'tenant') {
            return $back(null, 'Only tenants can send reports.');
        }
        if ($type === Report::LANDLORD && ! $room->owner_id) {
            return $back(null, 'This room has no landlord to report.');
        }
        if ($type === Report::LANDLORD && ! $this->dealtWith($user->user_id, $room->room_id)) {
            return $back(null, 'You can report a landlord after you applied for or rented one of their rooms.');
        }

        $message = $request->input('message');
        if (is_string($message)) {
            $request->merge(['message' => trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", $message)) ?? '')]);
        }
        $reasons = Report::reasons($type);
        $v = Validator::make($request->all(), [
            'reason' => ['required', 'in:' . implode(',', array_keys($reasons))],
            'message' => ['required', 'string', 'min:10', 'max:1000'],
        ], [
            'reason.required' => 'Please choose a reason.',
            'reason.in' => 'Please choose a reason from the list.',
            'message.required' => 'Please describe what happened.',
            'message.min' => 'Please write a little more: at least 10 characters.',
            'message.max' => 'Please keep the report to 1000 characters or fewer.',
        ]);
        if ($v->fails()) {
            return $back(null, $v->errors()->first());
        }

        $already = Report::where('user_id', $user->user_id)->where('room_id', $room->room_id)->where('type', $type)
            ->whereIn('status', Report::OPEN)->exists();
        if ($already) {
            return $back(null, 'You already sent a report about this. The admin is still looking at it.');
        }

        Report::create([
            'user_id' => $user->user_id,
            'room_id' => $room->room_id,
            'type' => $type,
            'subject' => $reasons[$v->validated()['reason']],
            'message' => $v->validated()['message'],
            'status' => 'Pending',
        ]);

        return redirect()->to(route('rooms.show', $room->room_id) . '#report')
            ->with('report_msg', 'Thank you. Your report was sent to the RSYNC admin.');
    }

    private function dealtWith(int $userId, int $roomId): bool
    {
        return RoomApplication::where('user_id', $userId)->where('room_id', $roomId)->exists()
            || Tenancy::where('user_id', $userId)->where('room_id', $roomId)->exists();
    }
}
