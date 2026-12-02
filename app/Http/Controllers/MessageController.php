<?php

namespace App\Http\Controllers;

use App\Models\ApplicationMessage;
use App\Models\MessageReport;
use App\Support\ApplicationNotifier;
use App\Support\MessageThread;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Messages between a tenant and a room's landlord (JSON): about one application (/messages/{application})
 * or about one running contract (/messages/tenancy/{tenancy}).
 * Every request finds the thread through MessageThread::find() / forTenancy(), which only answer for those
 * two people; anyone else gets 404, the same as a thread that does not exist.
 */
class MessageController extends Controller
{
    /**
     * GET /messages/{application}?after=ID — the messages (all, or only those newer than ID, for polling).
     * Opening the thread marks the other person's messages as seen.
     */
    public function index(Request $request, string $application): JsonResponse
    {
        return $this->show($request, $this->thread($request, $application));
    }

    /** GET /messages/tenancy/{tenancy}?after=ID — the same, for the conversation about a contract. */
    public function tenancyIndex(Request $request, string $tenancy): JsonResponse
    {
        return $this->show($request, MessageThread::forTenancy($request->user(), $tenancy) ?? abort(404));
    }

    /** POST /messages/tenancy/{tenancy} — send a message about a contract. */
    public function tenancyStore(Request $request, string $tenancy): JsonResponse
    {
        return $this->write($request, MessageThread::forTenancy($request->user(), $tenancy) ?? abort(404));
    }

    private function show(Request $request, MessageThread $thread): JsonResponse
    {
        $after = $request->query('after');
        $after = is_scalar($after) && ctype_digit((string) $after) ? (int) $after : 0;

        $thread->markRead();
        $messages = $thread->messages($after);
        // Only the other person's messages can be reported; a quiet poll (nothing new) needs no query here.
        $reported = $thread->reportedIds($messages->where('sender_id', '!=', $request->user()->user_id)->pluck('id')->map(fn ($id) => (int) $id)->values()->all());

        return response()->json([
            'status' => 'success',
            'thread' => $thread->summary(first: $after === 0),
            'messages' => $messages->map(fn ($m) => $thread->present($m, $reported))->values(),
            'seen_id' => $thread->seenId(),
        ]);
    }

    /** POST /messages/{application} — send a message (plain text, 1 to 1000 characters). */
    public function store(Request $request, string $application): JsonResponse
    {
        return $this->write($request, $this->thread($request, $application));
    }

    private function write(Request $request, MessageThread $thread): JsonResponse
    {
        if (! $thread->canWrite()) {
            return $this->error($thread->closedReason() ?? 'This conversation is closed.', 409);
        }

        $body = ApplicationMessage::clean($request->input('body'));
        if ($body === null || $body === '') {
            return $this->error('Please write a message first.');
        }
        if (mb_strlen($body) > ApplicationMessage::MAX) {
            return $this->error('Please keep your message to ' . ApplicationMessage::MAX . ' characters or fewer.');
        }

        $message = ApplicationMessage::create($thread->newMessage($body));

        ApplicationNotifier::message($thread);   // never throws

        return response()->json(['status' => 'success', 'message' => $thread->present($message)]);
    }

    /** POST /messages/report/{message} — report a message I received to the admin (once, optional reason). */
    public function report(Request $request, string $message): JsonResponse
    {
        $msg = ctype_digit($message) ? ApplicationMessage::find((int) $message) : null;
        $thread = $msg ? MessageThread::forMessage($request->user(), $msg) : null;
        if (! $msg || ! $thread || ! $thread->canRead()) {
            abort(404);
        }
        if ((int) $msg->sender_id === (int) $request->user()->user_id) {
            return $this->error('You can only report messages you received.', 403);
        }

        $reason = ApplicationMessage::clean($request->input('reason'));
        if ($request->filled('reason') && $reason === null) {
            return $this->error('Please write the reason as plain text.');
        }
        if ($reason !== null && mb_strlen($reason) > MessageReport::REASON_MAX) {
            return $this->error('Please keep the reason to ' . MessageReport::REASON_MAX . ' characters or fewer.');
        }

        // The unique key (message, reporter) keeps it to one report per person, even with two clicks at once.
        $done = false;
        if (! MessageReport::where('message_id', $msg->id)->where('reporter_id', $request->user()->user_id)->exists()) {
            try {
                MessageReport::create(['message_id' => $msg->id, 'reporter_id' => $request->user()->user_id, 'reason' => $reason === '' ? null : $reason]);
                $done = true;
            } catch (UniqueConstraintViolationException) {
                $done = false;
            }
        }

        return $done
            ? response()->json(['status' => 'success', 'message' => 'Thank you. The admin will look at this message.'])
            : $this->error('You already reported this message.', 409);
    }

    private function thread(Request $request, string $application): MessageThread
    {
        return MessageThread::find($request->user(), $application) ?? abort(404);
    }

    private function error(string $message, int $code = 422): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message], $code);
    }
}
