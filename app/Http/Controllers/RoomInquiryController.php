<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\RoomInquiry;
use App\Notifications\InquiryNotice;
use App\Support\ApplicationNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * "Ask the landlord" on the room page. Anyone can send it, with or without an account: a visitor can look at a
 * room first and ask a question before they sign up. The landlord gets a notice and an email and reads the
 * question on the Applicants page. The landlord's own email and phone are never shown to the visitor.
 * Spam: CSRF token, 5 a minute per address (route), at most MAX_PER_DAY per address and room and MAX_PER_DAY_ALL per
 * address across all rooms (Phase A), a hidden field and a
 * "sent too fast" check catch simple robots, and the same question twice in a day is not sent again.
 * Ported from the final-updates branch (R3im0n).
 */
class RoomInquiryController extends Controller
{
    /** Questions one address (IP) may send about one room in a day. */
    public const MAX_PER_DAY = 5;

    /** Questions one address (IP) may send in a day across ALL rooms (stops one visitor emailing every landlord). */
    public const MAX_PER_DAY_ALL = 20;

    /** A person needs at least this many seconds to read the page and type a question. */
    public const MIN_SECONDS = 3;

    /** POST /rooms/{id}/inquire */
    public function store(Request $request, string $id): RedirectResponse
    {
        $room = ctype_digit($id) ? Room::with('owner:user_id,name,email,verified,account_suspended_at')->find((int) $id) : null;
        if (! $room) {
            return redirect()->route('rooms.index');
        }
        $back = fn () => redirect()->to(route('rooms.show', $room->room_id) . '#contact');
        $thanks = 'Thank you! Your message was sent to the landlord. They will answer on the email or phone number you gave.';

        // A robot filled the hidden field, or sent the form faster than a person can: pretend it worked, send nothing.
        if (filled($request->input('website')) || $this->tooFast($request->input('t'))) {
            return $back()->with('inquiry_msg', $thanks);
        }
        // A landlord who is not approved or is suspended takes no questions (Phase A, H2): the room page says so too.
        if (! $room->owner || ! $room->owner->canListRooms()) {
            return $back()->withInput($request->only('name', 'contact', 'message'))
                ->with('inquiry_errors', ['form' => 'This landlord is not taking questions right now. Please look at other rooms.']);
        }
        $ipKey = 'inquiry:' . sha1((string) $request->ip());
        $dayKey = $ipKey . ':' . $room->room_id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($ipKey . ':all', self::MAX_PER_DAY_ALL)) {
            return $back()->withInput($request->only('name', 'contact', 'message'))
                ->with('inquiry_errors', ['form' => 'You have sent many questions today. Please wait for the landlords to answer, and try again tomorrow.']);
        }
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($dayKey, self::MAX_PER_DAY)) {
            return $back()->withInput($request->only('name', 'contact', 'message'))
                ->with('inquiry_errors', ['form' => 'You have sent several questions about this room today. Please wait for the landlord to answer.']);
        }

        // Plain text only: no control characters; Windows line breaks become normal ones.
        foreach (['name', 'contact', 'message'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", $value)) ?? '')]);
            }
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'contact' => ['required', 'string', 'max:120', function (string $attribute, mixed $value, \Closure $fail) {
                $value = trim((string) $value);
                $isEmail = filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
                $isPhone = (bool) preg_match('/^\+?[0-9][0-9 ()\-]{5,18}[0-9]$/', $value);
                if (! $isEmail && ! $isPhone) {
                    $fail('Please enter an email address or a phone number the landlord can answer you on.');
                }
            }],
            'message' => ['required', 'string', 'min:' . RoomInquiry::MESSAGE_MIN, 'max:' . RoomInquiry::MESSAGE_MAX],
        ], [
            'name.required' => 'Please tell the landlord your name.',
            'name.max' => 'Your name must be 100 characters or fewer.',
            'contact.required' => 'Please enter an email address or a phone number the landlord can answer you on.',
            'contact.max' => 'Your email or phone number must be 120 characters or fewer.',
            'message.required' => 'Please write your question for the landlord.',
            'message.min' => 'Please write a little more: at least ' . RoomInquiry::MESSAGE_MIN . ' characters.',
            'message.max' => 'Please keep your message to ' . RoomInquiry::MESSAGE_MAX . ' characters or fewer.',
        ]);

        if ($validator->fails()) {
            // As a plain list: sessions are stored as JSON here, which drops an error bag object.
            return $back()
                ->withInput($request->only('name', 'contact', 'message'))
                ->with('inquiry_errors', collect($validator->errors()->messages())->map(fn ($m) => $m[0])->all());
        }

        if (! $room->owner) {
            return $back()->withInput($request->only('name', 'contact', 'message'))
                ->with('inquiry_errors', ['form' => 'This room has no landlord to answer right now. Please try another room.']);
        }

        $data = $validator->validated();
        // The same question again (double click, reload): already sent, nothing new for the landlord.
        $same = RoomInquiry::where('room_id', $room->room_id)->where('contact', $data['contact'])->where('message', $data['message'])
            ->where('created_at', '>=', now()->subDay())->exists();
        if ($same) {
            return $back()->with('inquiry_msg', $thanks);
        }
        \Illuminate\Support\Facades\RateLimiter::hit($dayKey, 86400);
        \Illuminate\Support\Facades\RateLimiter::hit($ipKey . ':all', 86400);
        RoomInquiry::create([
            'room_id' => $room->room_id,
            'user_id' => $request->user()?->user_id,
            'name' => $data['name'],
            'contact' => $data['contact'],
            'message' => $data['message'],
        ]);

        // The notice and the email; a failure is only logged and never undoes the saved question.
        ApplicationNotifier::send($room->owner, new InquiryNotice($room->room_id, (string) $room->room_name, $data['name'], $data['contact'], $data['message']));

        return $back()->with('inquiry_msg', $thanks);
    }

    /** True when the form's time stamp says it was sent less than MIN_SECONDS after the page was opened. A missing or broken stamp is not held against a person. */
    private function tooFast(mixed $stamp): bool
    {
        if (! is_string($stamp) || $stamp === '') {
            return false;
        }
        try {
            $openedAt = (int) decrypt($stamp);
        } catch (\Throwable) {
            return false;
        }

        return $openedAt > 0 && time() - $openedAt < self::MIN_SECONDS;
    }
}
