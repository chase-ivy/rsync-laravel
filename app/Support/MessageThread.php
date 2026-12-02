<?php

namespace App\Support;

use App\Models\ApplicationMessage;
use App\Models\MessageReport;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\ApplicationNotice;
use App\Notifications\TenancyNotice;
use Illuminate\Support\Collection;

/**
 * One conversation between a tenant and a room's landlord, seen by one of its two people:
 * - "tenant": the person who applied / rents the room;
 * - "landlord": the owner of the room (landlord or sublessor).
 * Nobody else gets a thread (find() / forTenancy() answer null, the controller answers 404).
 *
 * Two kinds, one table (application_messages):
 * - "application": about one application (application_id).
 *   Writing: only while the application is open (Waiting / Verified) and no contract was made from it yet.
 *   Reading: the tenant always sees their own history. The landlord sees it while the application is open;
 *   after Rejected / Cancelled it is hidden from the landlord. Once a contract was made from the application
 *   the thread is "archived": read-only for both, and the landlord can still read it (the person is their tenant).
 * - "tenancy": about one contract (tenancy_id). Both write while the contract is Active; after Move out
 *   (status Left) it is read-only for both. Only the contract's tenant and the room's current owner.
 */
class MessageThread
{
    /** Most messages sent in one answer (the newest ones). */
    public const PAGE = 200;

    public const APPLICATION = 'application';

    public const TENANCY = 'tenancy';

    /**
     * @param  ?int  $archivedBy  application threads: the contract made from this application (null = none yet)
     */
    private function __construct(
        public readonly string $kind,
        public readonly ?RoomApplication $app,
        public readonly ?Tenancy $tenancy,
        public readonly User $me,
        public readonly string $side,
        public readonly ?int $archivedBy = null,
    ) {
    }

    // ── Finding a thread ──

    /** The thread of application $id for $me, or null when $me is not one of its two people. */
    public static function find(User $me, mixed $id): ?self
    {
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            return null;
        }
        // One query (polling runs this every 10 s against a remote database): the application, its room,
        // both people's name and email, and the contract made from it (if any), joined.
        $row = RoomApplication::query()
            ->join('rooms', 'rooms.room_id', '=', 'applications.room_id')
            ->leftJoin('users as mt_owner', 'mt_owner.user_id', '=', 'rooms.owner_id')
            ->leftJoin('users as mt_tenant', 'mt_tenant.user_id', '=', 'applications.user_id')
            ->where('applications.application_id', (int) $id)
            ->select('applications.*')
            ->addSelect([
                'rooms.room_name as mt_room_name', 'rooms.owner_id as mt_owner_id',
                'mt_owner.user_id as mt_owner_uid', 'mt_owner.name as mt_owner_name', 'mt_owner.email as mt_owner_email',
                'mt_tenant.user_id as mt_tenant_uid', 'mt_tenant.name as mt_tenant_name', 'mt_tenant.email as mt_tenant_email',
                'mt_tenancy_id' => self::contractFromApplication(),
            ])
            ->first();
        if (! $row) {
            return null;
        }
        $extra = array_filter($row->getAttributes(), fn ($k) => str_starts_with($k, 'mt_'), ARRAY_FILTER_USE_KEY);
        $app = (new RoomApplication())->newFromBuilder(array_diff_key($row->getAttributes(), $extra));
        $app->setRelation('room', self::roomWithOwner($app->room_id, $extra));
        $app->setRelation('user', self::person($extra, 'mt_tenant'));
        $archivedBy = $extra['mt_tenancy_id'] !== null ? (int) $extra['mt_tenancy_id'] : null;

        $side = self::sideOf($me, (int) $app->user_id, (int) $app->room->owner_id);

        return $side ? new self(self::APPLICATION, $app, null, $me, $side, $archivedBy) : null;
    }

    /** The thread of contract (tenants row) $id for $me, or null when $me is not its tenant or the room's owner. */
    public static function forTenancy(User $me, mixed $id): ?self
    {
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {
            return null;
        }
        $row = Tenancy::query()
            ->join('rooms', 'rooms.room_id', '=', 'tenants.room_id')
            ->leftJoin('users as mt_owner', 'mt_owner.user_id', '=', 'rooms.owner_id')
            ->leftJoin('users as mt_tenant', 'mt_tenant.user_id', '=', 'tenants.user_id')
            ->where('tenants.tenant_id', (int) $id)
            ->select('tenants.tenant_id', 'tenants.user_id', 'tenants.room_id', 'tenants.application_id', 'tenants.start_date', 'tenants.end_date', 'tenants.status')
            ->addSelect([
                'rooms.room_name as mt_room_name', 'rooms.owner_id as mt_owner_id',
                'mt_owner.user_id as mt_owner_uid', 'mt_owner.name as mt_owner_name', 'mt_owner.email as mt_owner_email',
                'mt_tenant.user_id as mt_tenant_uid', 'mt_tenant.name as mt_tenant_name', 'mt_tenant.email as mt_tenant_email',
            ])
            ->first();
        if (! $row) {
            return null;
        }
        $extra = array_filter($row->getAttributes(), fn ($k) => str_starts_with($k, 'mt_'), ARRAY_FILTER_USE_KEY);
        $tenancy = (new Tenancy())->newFromBuilder(array_diff_key($row->getAttributes(), $extra));
        $tenancy->setRelation('room', self::roomWithOwner($tenancy->room_id, $extra));
        $tenancy->setRelation('user', self::person($extra, 'mt_tenant'));

        $side = self::sideOf($me, (int) $tenancy->user_id, (int) $tenancy->room->owner_id);
        if (! $side) {
            return null;
        }

        // Older contracts were made before the link existed: find the Verified application once and remember it.
        if ($tenancy->application_id === null) {
            $appId = RoomApplication::where('user_id', $tenancy->user_id)->where('room_id', $tenancy->room_id)
                ->where('status', 'Verified')->value('application_id');
            if ($appId) {
                Tenancy::whereKey($tenancy->tenant_id)->whereNull('application_id')->update(['application_id' => (int) $appId]);
                $tenancy->setAttribute('application_id', (int) $appId);
                $tenancy->syncOriginalAttribute('application_id');
            }
        }

        return new self(self::TENANCY, null, $tenancy, $me, $side);
    }

    /** The thread a message is in, for $me (null when $me is not one of its two people). */
    public static function forMessage(User $me, ApplicationMessage $m): ?self
    {
        return $m->tenancy_id !== null ? self::forTenancy($me, $m->tenancy_id) : self::find($me, $m->application_id);
    }

    /**
     * Subquery: the newest contract made from this application — linked by application_id, or for older
     * contracts (no link) the same tenant and room while the application is Verified.
     */
    private static function contractFromApplication(): \Illuminate\Database\Eloquent\Builder
    {
        return Tenancy::query()->from('tenants as mt_t')
            ->select('mt_t.tenant_id')
            ->where(fn ($q) => $q->whereColumn('mt_t.application_id', 'applications.application_id')
                ->orWhere(fn ($q) => $q->whereNull('mt_t.application_id')
                    ->whereColumn('mt_t.user_id', 'applications.user_id')
                    ->whereColumn('mt_t.room_id', 'applications.room_id')
                    ->where('applications.status', 'Verified')))
            ->orderByDesc('mt_t.tenant_id')
            ->limit(1);
    }

    private static function roomWithOwner(int $roomId, array $extra): Room
    {
        $room = (new Room())->newFromBuilder(['room_id' => $roomId, 'room_name' => $extra['mt_room_name'], 'owner_id' => $extra['mt_owner_id']]);
        $room->setRelation('owner', self::person($extra, 'mt_owner'));

        return $room;
    }

    private static function person(array $extra, string $prefix): ?User
    {
        return $extra[$prefix . '_uid'] === null ? null
            : (new User())->newFromBuilder(['user_id' => $extra[$prefix . '_uid'], 'name' => $extra[$prefix . '_name'], 'email' => $extra[$prefix . '_email']]);
    }

    private static function sideOf(User $me, int $tenantId, int $ownerId): ?string
    {
        if ($tenantId === (int) $me->user_id && $me->role === 'tenant') {
            return 'tenant';
        }
        if ($ownerId === (int) $me->user_id && $me->isOwner()) {
            return 'landlord';
        }

        return null;
    }

    // ── Rules ──

    public function isTenancy(): bool
    {
        return $this->kind === self::TENANCY;
    }

    /** The column of application_messages this thread is kept in. */
    public function column(): string
    {
        return $this->isTenancy() ? 'tenancy_id' : 'application_id';
    }

    public function threadId(): int
    {
        return (int) ($this->isTenancy() ? $this->tenancy->tenant_id : $this->app->application_id);
    }

    /** An application thread after a contract was made from it. */
    public function isArchived(): bool
    {
        return ! $this->isTenancy() && $this->archivedBy !== null;
    }

    public function isOpen(): bool
    {
        if ($this->isTenancy()) {
            return $this->tenancy->status === 'Active';
        }

        return $this->app->isActive() && ! $this->isArchived();
    }

    public function canRead(): bool
    {
        return $this->side === 'tenant' || $this->isTenancy() || $this->isOpen() || $this->isArchived();
    }

    public function canWrite(): bool
    {
        return $this->isOpen();
    }

    /** The other person (null if their account is gone). */
    public function other(): ?User
    {
        $room = $this->isTenancy() ? $this->tenancy->room : $this->app->room;

        return $this->side === 'tenant' ? $room?->owner : ($this->isTenancy() ? $this->tenancy->user : $this->app->user);
    }

    public function otherName(): string
    {
        return (string) ($this->other()?->name ?? ($this->side === 'tenant' ? 'The landlord' : 'Former user'));
    }

    private function otherFirst(): string
    {
        return strtok($this->otherName(), ' ') ?: $this->otherName();
    }

    public function roomName(): string
    {
        $room = $this->isTenancy() ? $this->tenancy->room : $this->app->room;

        return (string) ($room?->room_name ?? 'the room');
    }

    /** One plain sentence when the thread is closed, null while it is open. */
    public function closedReason(): ?string
    {
        if ($this->isOpen()) {
            return null;
        }
        $first = $this->otherFirst();

        if ($this->isTenancy()) {
            $when = $this->tenancy->end_date?->format('M j, Y');
            $moved = $this->side === 'tenant' ? 'you moved out' : "{$first} moved out";

            return $when
                ? "This conversation closed when {$moved} on {$when}. You can still read it."
                : "This conversation closed when {$moved}. You can still read it.";
        }
        if ($this->isArchived()) {
            return $this->side === 'tenant'
                ? "Messages from your application for {$this->roomName()}. You can read them, but not reply here."
                : "Messages from {$first}'s application. You can read them, but not reply here.";
        }

        return match ([$this->side, $this->app->status]) {
            ['tenant', 'Rejected'] => 'This conversation is closed because the landlord rejected your application. You can still read it.',
            ['tenant', 'Cancelled'] => 'This conversation is closed because you cancelled your application. You can still read it.',
            ['landlord', 'Rejected'] => 'This conversation is closed because you rejected this application. The messages are hidden, like the contact details.',
            ['landlord', 'Cancelled'] => "This conversation is closed because {$first} cancelled the application. The messages are hidden, like the contact details.",
            default => 'This conversation is closed.',
        };
    }

    // ── Messages ──

    private function query(): \Illuminate\Database\Eloquent\Builder
    {
        return ApplicationMessage::where($this->column(), $this->threadId());
    }

    /** Messages newer than $afterId (all when 0), oldest first; none when this person may not read them. */
    public function messages(int $afterId = 0): Collection
    {
        if (! $this->canRead()) {
            return collect();
        }

        return $this->query()
            ->when($afterId > 0, fn ($q) => $q->where('id', '>', $afterId))
            ->orderByDesc('id')
            ->limit(self::PAGE)
            ->get()
            ->reverse()
            ->values();
    }

    /** The values a new message in this thread is saved with. */
    public function newMessage(string $body): array
    {
        return [$this->column() => $this->threadId(), 'sender_id' => $this->me->user_id, 'body' => $body];
    }

    /**
     * The other person's messages count as seen now. The "new message" notices for this thread are read too.
     * Only for someone who may read the thread.
     */
    public function markRead(): void
    {
        if (! $this->canRead()) {
            return;
        }
        $marked = $this->query()
            ->where('sender_id', '!=', $this->me->user_id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        // A "new message" notice only exists while one of its messages is unread, so when nothing was
        // marked now there is no notice to mark either (saves a query on every quiet poll).
        if ($marked === 0) {
            return;
        }

        [$type, $kind, $key] = $this->isTenancy()
            ? [TenancyNotice::class, TenancyNotice::MESSAGE, 'tenancy_id']
            : [ApplicationNotice::class, ApplicationNotice::MESSAGE, 'application_id'];
        $this->me->unreadNotifications()
            ->where('type', $type)
            ->where('data', 'like', '%"kind":"' . $kind . '"%')
            ->get()
            ->filter(fn ($n) => (int) ($n->data[$key] ?? 0) === $this->threadId())
            ->each(fn ($n) => $n->markAsRead());
    }

    /** Id of my newest message the other person has seen ("Seen" under it), or null. */
    public function seenId(): ?int
    {
        if (! $this->canRead()) {
            return null;
        }
        $id = $this->query()
            ->where('sender_id', $this->me->user_id)
            ->whereNotNull('read_at')
            ->max('id');

        return $id ? (int) $id : null;
    }

    /** Ids of messages in this thread I already reported (only among $messageIds when given; none asked = no query). */
    public function reportedIds(?array $messageIds = null): array
    {
        if (! $this->canRead() || $messageIds === []) {
            return [];
        }

        return MessageReport::where('reporter_id', $this->me->user_id)
            ->when($messageIds !== null,
                fn ($q) => $q->whereIn('message_id', $messageIds),
                fn ($q) => $q->whereHas('message', fn ($m) => $m->where($this->column(), $this->threadId())))
            ->pluck('message_id')->map(fn ($id) => (int) $id)->all();
    }

    /** One message for the browser. The body stays plain text: the page puts it in with textContent. */
    public function present(ApplicationMessage $m, array $reported = []): array
    {
        $at = $m->created_at;

        return [
            'id' => (int) $m->id,
            'mine' => (int) $m->sender_id === (int) $this->me->user_id,
            'body' => $m->body,
            'at' => $at?->toIso8601String(),
            'time' => $at ? $at->format($at->year === now()->year ? 'M j, g:i A' : 'M j, Y, g:i A') : '',
            'reported' => in_array((int) $m->id, $reported, true),
        ];
    }

    /**
     * What the thread looks like now (for the panel header, the closed line and the form).
     * $first: the first load of the window, which also says whether there is an earlier application thread
     * to link to (one more small query; the 10-second polls skip it).
     */
    public function summary(bool $first = false): array
    {
        $summary = [
            'kind' => $this->kind,
            'id' => ($this->isTenancy() ? 't' : '') . $this->threadId(),
            'application_id' => $this->isTenancy() ? null : (int) $this->app->application_id,
            'side' => $this->side,
            'open' => $this->isOpen(),
            'can_read' => $this->canRead(),
            'can_write' => $this->canWrite(),
            'archived' => $this->isArchived(),
            'closed_reason' => $this->closedReason(),
            'other_name' => $this->otherName(),
            'room_name' => $this->roomName(),
            'title' => $this->isArchived() ? 'Earlier messages' : $this->otherName(),
            'subtitle' => $this->subtitle(),
            'max' => ApplicationMessage::MAX,
        ];

        if ($this->isArchived()) {
            $summary['current_id'] = 't' . $this->archivedBy;   // "Current messages" opens the contract thread
        }
        if ($this->isTenancy()) {
            $summary['intro'] = $this->intro();
            if ($first) {
                $appId = $this->tenancy->application_id;
                $summary['archive_id'] = $appId && ApplicationMessage::where('application_id', $appId)->exists() ? (string) $appId : null;
            }
        }

        return $summary;
    }

    private function subtitle(): string
    {
        $room = $this->roomName();
        if ($this->isTenancy()) {
            $t = $this->tenancy;
            $dates = $t->start_date && $t->end_date
                ? ' · ' . ($t->start_date->year === $t->end_date->year ? $t->start_date->format('M j') : $t->start_date->format('M j, Y')) . ' – ' . $t->end_date->format('M j, Y')
                : '';

            return ($this->side === 'landlord' ? "Tenant of {$room}" : "Landlord of {$room}") . $dates;
        }
        if ($this->isArchived()) {
            return ($this->side === 'landlord' ? $this->otherName() . ' · ' : '') . "Application for {$room}";
        }

        return $this->side === 'landlord' ? "Applicant for {$room}" : "Landlord of {$room}";
    }

    /** The first line of a contract thread. */
    private function intro(): string
    {
        $t = $this->tenancy;
        $start = $t->start_date?->format('M j, Y');
        $room = $this->roomName();

        return $this->side === 'landlord'
            ? $this->otherFirst() . " is your tenant of {$room}" . ($start ? " from {$start}." : '.')
            : "You rent {$room}" . ($start ? " from {$start}" : '') . '. Messages here go to ' . $this->otherName() . '.';
    }

    // ── For the pages (page load only) ──

    /**
     * Unread messages per thread for $me, as [id => n] (only those above 0).
     * kind application: a landlord's closed applications never count (they can't read them).
     * kind tenancy: ids are tenants.tenant_id.
     */
    public static function unreadCounts(User $me, iterable $ids, bool $asLandlord, string $kind = self::APPLICATION): array
    {
        $ids = collect($ids)->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        if ($kind === self::TENANCY) {
            return ApplicationMessage::query()
                ->whereIn('tenancy_id', $ids)
                ->where('sender_id', '!=', $me->user_id)
                ->whereNull('read_at')
                ->groupBy('tenancy_id')
                ->selectRaw('tenancy_id as tid, count(*) as n')
                ->pluck('n', 'tid')
                ->mapWithKeys(fn ($n, $id) => [(int) $id => (int) $n])
                ->filter()
                ->all();
        }

        return ApplicationMessage::query()
            ->join('applications', 'applications.application_id', '=', 'application_messages.application_id')
            ->whereIn('application_messages.application_id', $ids)
            ->where('application_messages.sender_id', '!=', $me->user_id)
            ->whereNull('application_messages.read_at')
            ->when($asLandlord, fn ($q) => $q->whereIn('applications.status', RoomApplication::ACTIVE))
            ->groupBy('application_messages.application_id')
            ->selectRaw('application_messages.application_id as app_id, count(*) as n')
            ->pluck('n', 'app_id')
            ->map(fn ($n) => (int) $n)
            ->filter()
            ->mapWithKeys(fn ($n, $id) => [(int) $id => $n])
            ->all();
    }

    /** A landlord's unread messages per room, as [room_id => n] (open applications only). */
    public static function unreadByRoom(User $landlord): array
    {
        return ApplicationMessage::query()
            ->join('applications', 'applications.application_id', '=', 'application_messages.application_id')
            ->join('rooms', 'rooms.room_id', '=', 'applications.room_id')
            ->where('rooms.owner_id', $landlord->user_id)
            ->whereIn('applications.status', RoomApplication::ACTIVE)
            ->where('application_messages.sender_id', '!=', $landlord->user_id)
            ->whereNull('application_messages.read_at')
            ->groupBy('applications.room_id')
            ->selectRaw('applications.room_id as rid, count(*) as n')
            ->pluck('n', 'rid')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (int) $n])
            ->all();
    }

    /**
     * Which of these applications already became a contract (same rule as find()): their threads are
     * archived. $tenancies: the person's contracts (tenant_id, user_id, room_id, application_id).
     */
    public static function archivedApplicationIds(Collection $applications, Collection $tenancies): array
    {
        return $applications->filter(fn ($a) => $tenancies->contains(fn ($t) => (int) $t->application_id === (int) $a->application_id
            || ($t->application_id === null && (int) $t->user_id === (int) $a->user_id && (int) $t->room_id === (int) $a->room_id && $a->status === 'Verified')))
            ->pluck('application_id')->map(fn ($id) => (int) $id)->values()->all();
    }
}
