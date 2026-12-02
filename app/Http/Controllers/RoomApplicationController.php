<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\User;
use App\Notifications\ApplicationNotice;
use App\Support\ApplicationNotifier;
use App\Support\ViewingTime;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The "Apply" window on the room lists, map pop-ups and the room page (oopPHP::apply_for_room()).
 * Answers with the same JSON as before: {"status": "success"|"error", "message": "..."};
 * a problem with one of the answers also gives "errors": {field: message} so the window can show it at the field.
 *
 * The answers (move-in date, how long, best way to reach you, note, a day and time to see the room)
 * are all optional for the server, so older pages and scripts that only send room_id keep working.
 */
class RoomApplicationController extends Controller
{
    /** POST /rooms/apply  (room_id in the form data) */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return $this->error('You must be logged in');
        }
        if ($user->role !== 'tenant') {
            return $this->error('Only tenants can apply');
        }
        // New rule (email verification): look around freely, but verify before applying.
        if (! $user->hasVerifiedEmail()) {
            return $this->error('Please verify your email first. Check your inbox for the link.');
        }

        // The landlord needs to know who is applying.
        if (! $user->hasCompleteProfile()) {
            return $this->error('Please complete your details (name, birthday and contact number) on your Account page before applying.');
        }

        // One account represents one resident. Old clients that still send a group size cannot
        // submit multiple residents under a single account.
        $legacyPeopleCount = $request->input('people_count');
        if ($legacyPeopleCount !== null && (! is_scalar($legacyPeopleCount) || (int) $legacyPeopleCount !== 1)) {
            return $this->error('Each person who will live in the room must apply using their own RSYNC account.');
        }

        $roomId = $request->input('room_id');
        if (! is_scalar($roomId) || ! ctype_digit((string) $roomId)) {
            return $this->error('Room not found');
        }

        try {
            $app = DB::transaction(function () use ($request, $user, $roomId) {
                // All application and assignment flows lock in user-then-room order. This keeps one
                // resident from being assigned to two different rooms concurrently.
                $lockedUser = User::whereKey($user->user_id)->lockForUpdate()->first();
                if (! $lockedUser || $lockedUser->role !== 'tenant') {
                    return $this->error('Only tenants can apply');
                }
                if ($current = $lockedUser->activeTenancy()) {
                    $name = $current->room?->room_name ?? 'a room';
                    return $this->error("You already have a room ({$name}). You can apply for another room after your current stay ends.");
                }

                // Serialize with assignment and capacity edits so an application cannot be accepted
                // against a room that was already full when this request reached the server.
                $room = Room::whereKey((int) $roomId)->lockForUpdate()->first();
                if (! $room) {
                    return $this->error('Room not found');
                }
                $capacity = max(1, (int) ($room->max_occupants ?? 1));
                $currentOccupants = $room->activeTenancies()->count();
                if ($currentOccupants >= $capacity) {
                    return $this->error('This room has just been filled. Please choose another room.');
                }

                // One application per resident and room (the table allows one row). A cancelled one can be sent again.
                $existing = RoomApplication::where('user_id', $lockedUser->user_id)
                    ->where('room_id', $room->room_id)
                    ->first();
                if ($existing && $existing->status !== 'Cancelled') {
                    return $this->error('You already applied for this room');
                }

                [$answers, $errors] = $this->answers($request, $room);
                if ($errors) {
                    return response()->json(['status' => 'error', 'message' => reset($errors), 'errors' => $errors]);
                }

                $values = $answers + ['status' => 'Pending', 'applied_at' => now()];
                if ($existing) {
                    $existing->forceFill($values)->save();
                    return $existing;
                }

                return RoomApplication::create($values + ['user_id' => $lockedUser->user_id, 'room_id' => $room->room_id]);
            });
        } catch (UniqueConstraintViolationException) {
            // Two clicks at once: the other request already saved it.
            return $this->error('You already applied for this room');
        }

        if ($app instanceof JsonResponse) {
            return $app;
        }

        ApplicationNotifier::toLandlord($app, ApplicationNotice::APPLIED);

        return response()->json(['status' => 'success', 'message' => 'Application submitted successfully']);
    }

    /**
     * Checks the tenant's answers. Every field may be left out.
     *
     * @return array{0: array, 1: array<string, string>} [values to save, field => message]
     */
    private function answers(Request $request, Room $room): array
    {
        $note = $request->input('note');
        if (is_string($note)) {
            // Plain text only: no control characters; Windows line breaks become normal ones.
            $note = trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", $note)) ?? '');
            $request->merge(['note' => $note === '' ? null : $note]);
        }


        $validator = Validator::make($request->all(), [
            'move_in_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:' . now()->addYear()->toDateString()],
            'stay_length' => ['nullable', 'string', 'in:' . implode(',', array_keys(RoomApplication::STAY_LENGTHS))],
            'contact_pref' => ['nullable', 'string', 'in:' . implode(',', array_keys(RoomApplication::CONTACT_PREFS))],
            'note' => ['nullable', 'string', 'max:' . RoomApplication::NOTE_MAX],
        ], [
            'move_in_date.date_format' => 'Please choose a real move-in date.',
            'move_in_date.after_or_equal' => 'The move-in date can\'t be in the past.',
            'move_in_date.before_or_equal' => 'Please choose a move-in date within the next year.',
            'stay_length.in' => 'Please choose how long you will stay.',
            'contact_pref.in' => 'Please choose the best way to reach you.',
            'note.string' => 'Please write your note as plain text.',
            'note.max' => 'Please keep your note to ' . RoomApplication::NOTE_MAX . ' characters or fewer.',
        ]);

        $errors = [];
        foreach ($validator->errors()->messages() as $field => $messages) {
            $errors[$field] = $messages[0];
        }

        [$viewingAt, $viewingError] = ViewingTime::parse($request->input('viewing_date'), $request->input('viewing_time'));
        if ($viewingError) {
            $errors['viewing'] = $viewingError;
        }

        if ($errors) {
            return [[], $errors];
        }

        $data = $validator->validated();

        return [[
            'move_in_date' => $data['move_in_date'] ?? null,
            'stay_length' => $data['stay_length'] ?? null,
            'contact_pref' => $data['contact_pref'] ?? null,
            'note' => $data['note'] ?? null,
            'viewing_at' => $viewingAt,
            'viewing_status' => $viewingAt ? RoomApplication::VIEWING_REQUESTED : null,
            'viewing_proposed_by' => $viewingAt ? 'tenant' : null,
        ], []];
    }

    private function error(string $message): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message]);
    }
}
