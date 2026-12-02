<?php

namespace App\Support;

use App\Models\MaintenanceRequest;
use App\Models\User;
use App\Notifications\RepairNotice;

/**
 * Repair (maintenance) notices, the same way as ApplicationNotifier: the dashboard notice right away,
 * the email after the response; any failure is logged and never undoes or breaks the action.
 * Call it AFTER the change is saved.
 */
class RepairNotifier
{
    /** At most one "updated" email per request per this many minutes (Start work, then a reply, then Done…). */
    public const EMAIL_GAP = 30;

    /** A tenant sent a new request: tell the room's landlord. */
    public static function created(MaintenanceRequest $req, User $tenant): void
    {
        try {
            $req->loadMissing('room.owner');
            $landlord = $req->room?->owner;
            if (! $landlord) {
                return;
            }
            $notice = new RepairNotice(RepairNotice::NEW, (int) $req->request_id, (string) ($req->room->room_name ?? 'your room'), (string) $tenant->name, (string) $req->description);
        } catch (\Throwable $e) {
            report($e);

            return;
        }
        ApplicationNotifier::send($landlord, $notice);
    }

    /**
     * The landlord or the admin changed the request: tell the tenant who sent it.
     * $change: the new status ('In Progress', 'Completed') or 'reply' when only the reply changed.
     * One notice per request while it is unread (a newer change updates it and moves it to the top).
     */
    public static function updated(MaintenanceRequest $req, string $change, string $byName): void
    {
        try {
            $req->loadMissing(['room', 'tenant']);
            $to = $req->tenant;
            if (! $to) {
                return;
            }
            $id = (int) $req->request_id;
            $notice = new RepairNotice(RepairNotice::UPDATED, $id, (string) ($req->room?->room_name ?? 'your room'), $byName, (string) $req->description, $change);

            $earlier = $to->notifications()
                ->where('type', RepairNotice::class)
                ->where('data', 'like', '%"kind":"' . RepairNotice::UPDATED . '"%')
                ->latest()
                ->limit(50)
                ->get()
                ->filter(fn ($n) => (int) ($n->data['request_id'] ?? 0) === $id)
                ->values();
            $lastEmail = $earlier->map(fn ($n) => $n->data['emailed_at'] ?? null)->filter()->sort()->last();
            $email = ! $lastEmail || \Illuminate\Support\Carbon::parse($lastEmail)->lte(now()->subMinutes(self::EMAIL_GAP));
            $data = $notice->toArray($to) + ['emailed_at' => $email ? now()->toIso8601String() : $lastEmail];

            $unread = $earlier->first(fn ($n) => $n->read_at === null);
            if ($unread) {
                $unread->forceFill(['data' => $data, 'created_at' => now(), 'updated_at' => now()])->save();
            } else {
                $to->notifications()->create(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => RepairNotice::class, 'data' => $data]);
            }
        } catch (\Throwable $e) {
            report($e);

            return;
        }

        if ($email) {
            ApplicationNotifier::mailLater($to, $notice);
        }
    }
}
