<?php

namespace App\Support;

use App\Models\RoomApplication;
use App\Models\User;
use App\Notifications\ApplicationNotice;
use App\Notifications\TenancyNotice;
use Illuminate\Notifications\Notification;

/**
 * Sends ApplicationNotice: the dashboard notice right away, the email after the response is sent
 * (so a slow mail server never makes the page wait). Each step is tried on its own; a failure is
 * written to the log and never undoes or breaks the action (same idea as ContractNotifier).
 * Call it AFTER the change is saved.
 */
class ApplicationNotifier
{
    /** To the landlord of the application's room (from the tenant). */
    public static function toLandlord(RoomApplication $app, string $kind): void
    {
        $app->loadMissing(['room.owner', 'user']);
        $landlord = $app->room?->owner;
        if (! $landlord) {
            return;
        }
        self::send($landlord, self::make($app, $kind, 'landlord', (string) ($app->user?->name ?? 'A tenant')));
    }

    /** To the tenant who applied (from the landlord). */
    public static function toTenant(RoomApplication $app, string $kind): void
    {
        $app->loadMissing(['room.owner', 'user']);
        if (! $app->user) {
            return;
        }
        self::send($app->user, self::make($app, $kind, 'tenant', (string) ($app->room?->owner?->name ?? 'The landlord')));
    }

    private static function make(RoomApplication $app, string $kind, string $for, string $from): ApplicationNotice
    {
        $viewing = in_array($kind, [ApplicationNotice::APPLIED, ApplicationNotice::VIEWING_PROPOSED, ApplicationNotice::VIEWING_CONFIRMED], true)
            ? $app->viewingWords()
            : null;
        $address = $kind === ApplicationNotice::VIEWING_CONFIRMED ? ($app->room?->address ?: null) : null;

        return new ApplicationNotice($kind, $for, (int) $app->application_id, (string) ($app->room?->room_name ?? 'the room'), $from, $viewing, $address);
    }

    /** At most one email per conversation per this many minutes (per person), however many messages arrive. */
    public const MESSAGE_EMAIL_GAP = 30;

    /**
     * A new chat message for $thread's other person. No spam:
     * - one dashboard notice per conversation while it is unread: a newer message updates it (and moves it to the top);
     * - an email at most once per MESSAGE_EMAIL_GAP minutes per conversation, after the response.
     * Neither contains the message. Any failure is logged and never stops the message from being sent.
     */
    public static function message(MessageThread $thread): void
    {
        try {
            $to = $thread->other();
            if (! $to) {
                return;
            }
            $id = $thread->threadId();
            $for = $thread->side === 'tenant' ? 'landlord' : 'tenant';
            // Application threads and contract threads have their own notice (and link), deduplicated the same way.
            [$type, $kind, $key] = $thread->isTenancy()
                ? [TenancyNotice::class, TenancyNotice::MESSAGE, 'tenancy_id']
                : [ApplicationNotice::class, ApplicationNotice::MESSAGE, 'application_id'];

            // This person's earlier "new message" notices for this conversation, newest first.
            $earlier = $to->notifications()
                ->where('type', $type)
                ->where('data', 'like', '%"kind":"' . $kind . '"%')
                ->latest()
                ->limit(50)
                ->get()
                ->filter(fn ($n) => (int) ($n->data[$key] ?? 0) === $id)
                ->values();
            $lastEmail = $earlier->map(fn ($n) => $n->data['emailed_at'] ?? null)->filter()->sort()->last();
            $email = ! $lastEmail || \Illuminate\Support\Carbon::parse($lastEmail)->lte(now()->subMinutes(self::MESSAGE_EMAIL_GAP));
            $emailedAt = $email ? now()->toIso8601String() : $lastEmail;

            $notice = $thread->isTenancy()
                ? new TenancyNotice(TenancyNotice::MESSAGE, $for, $id, $thread->roomName(), (string) $thread->me->name, extra: ['emailed_at' => $emailedAt])
                : new ApplicationNotice(ApplicationNotice::MESSAGE, $for, $id, $thread->roomName(), (string) $thread->me->name, extra: ['emailed_at' => $emailedAt]);

            $unread = $earlier->first(fn ($n) => $n->read_at === null);
            if ($unread) {
                $unread->forceFill(['data' => $notice->toArray($to), 'created_at' => now(), 'updated_at' => now()])->save();
            } else {
                $to->notifyNow($notice, ['database']);
            }
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        if ($email) {
            self::mailLater($to, $notice);
        }
    }

    public static function send(User $to, Notification $notice): void
    {
        try {
            $to->notifyNow($notice, ['database']);
        } catch (\Throwable $e) {
            report($e);
        }

        self::mailLater($to, $notice);
    }

    /** The email, after the response; a failure is only logged. */
    public static function mailLater(User $to, Notification $notice): void
    {
        try {
            defer(function () use ($to, $notice) {
                try {
                    $to->notifyNow($notice, ['mail']);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
