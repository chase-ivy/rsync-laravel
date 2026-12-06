<?php

namespace App\Http\Controllers;

use App\Support\RoomFilters;
use App\Models\ContractTemplate;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\ApplicationNotice;
use App\Notifications\ContractNotice;
use App\Support\ApplicantView;
use App\Support\ApplicationNotifier;
use App\Support\MessageThread;
use App\Support\ViewingTime;
use App\Support\ContractNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The landlord dashboard's tenant and applicant windows (oopPHP::assign_tenant, remove_tenant,
 * get_room_tenants, get_room_applications, verify_application, reject_application).
 * Answers with the same JSON as before. Every action only works on the landlord's own rooms.
 */
class LandlordTenantController extends Controller
{
    /**
     * GET /landlord/tenants: my current tenants, grouped by room (rooms in name order, people by name).
     * Each tenant: contact, stay, rent, contract, messages (with the unread count) and the More menu.
     * Rooms nobody rents yet get one line at the end. 4 small queries: rooms, contracts, unread messages, payments.
     */
    public function page(Request $request)
    {
        $me = $request->user();
        $rooms = Room::where('owner_id', $me->user_id)
            ->orderBy('room_name')->orderBy('room_id')
            ->get(['room_id', 'room_name', 'address', 'max_occupants', 'price', 'price_type']);

        $tenancies = $rooms->isEmpty() ? collect() : Tenancy::with('checklist', 'user:user_id,name,email,profile_photo,contact_number,emergency_contact_name,emergency_contact_relationship,emergency_contact_number,social_media_url,valid_id')
            ->where('status', 'Active')
            ->whereIn('room_id', $rooms->pluck('room_id'))
            ->get()
            ->sortBy(fn ($t) => mb_strtolower((string) $t->user?->name))
            ->values();

        $unread = MessageThread::unreadCounts($me, $tenancies->pluck('tenant_id'), asLandlord: true, kind: MessageThread::TENANCY);

        // Payments the tenant recorded for THIS contract (payments.tenancy_id), never their payments to another
        // landlord (security review M6). The landlord confirms them on the Money page.
        $payments = $tenancies->isEmpty() ? collect() : \App\Models\Payment::whereIn('tenancy_id', $tenancies->pluck('tenant_id'))
            ->orderByDesc('date')->orderByDesc('payment_id')
            ->get(['payment_id', 'user_id', 'tenancy_id', 'amount', 'date', 'status'])
            ->groupBy('tenancy_id');

        $today = now('Asia/Manila')->startOfDay();
        $byRoom = $tenancies->groupBy('room_id');
        $groups = $rooms->map(fn (Room $room) => (object) [
            'room' => $room,
            'rows' => ($byRoom[$room->room_id] ?? collect())->map(function (Tenancy $t) use ($room, $unread, $payments, $today) {
                $t->setRelation('room', $room);

                return (object) [
                    't' => $t,
                    'stay' => $t->stayStatus($today),
                    'unread' => (int) ($unread[$t->tenant_id] ?? 0),
                    'nextDue' => $t->nextRentDue($today),
                    'payments' => ($payments[$t->tenant_id] ?? collect())->values(),
                ];
            })->values(),
        ]);

        $msg = $request->session()->pull('msg');   // e.g. after editing a contract
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('landlord.tenants', [
            'groups' => $groups->filter(fn ($g) => $g->rows->isNotEmpty())->values(),
            'emptyRooms' => $groups->filter(fn ($g) => $g->rows->isEmpty())->map(fn ($g) => $g->room)->values(),
            'tenantCount' => $tenancies->count(),
            'endingSoon' => $groups->sum(fn ($g) => $g->rows->filter(fn ($r) => $r->stay['state'] === 'ending')->count()),
            'notAccepted' => $tenancies->reject(fn ($t) => $t->isAccepted())->count(),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /landlord/tenants/assign */
    public function assign(Request $request): JsonResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));
        if (! $room) {
            return $this->error('Room not found');
        }

        $tenant = User::whereKey((int) $request->input('user_id'))->where('role', 'tenant')->first();
        if (! $tenant) {
            return $this->error('Tenant not found');
        }

        // Only people who applied to this room and were verified can be added to it.
        // Its id is saved on the contract: the application's messages become read-only, a new conversation starts.
        $applied = RoomApplication::where('room_id', $room->room_id)
            ->where('user_id', $tenant->user_id)
            ->where('status', 'Verified')
            ->value('application_id');
        if (! $applied) {
            return $this->error('Only people who applied to this room and were verified can be added.');
        }

        $start = (string) $request->input('start_date', '');
        $end = (string) $request->input('end_date', '');

        $owner = $request->user();

        // The transaction answers with an error, or with the new contract.
        $result = DB::transaction(function () use ($room, $tenant, $start, $end, $owner, $applied) {
            // Lock the tenant first, then the room (fix from Zhoul09's branch): two clicks adding the same person to the
            // same room at the same moment wait for each other, so the "not twice in one room" rule below holds.
            $tenant = User::whereKey($tenant->user_id)->lockForUpdate()->first() ?? $tenant;
            $room = Room::whereKey($room->room_id)->lockForUpdate()->first();   // two clicks at once can't overfill the room
            $current = $room->tenancies()->where('status', 'Active')->count();

            // Same checks and messages as before, in the same order.
            if ($current >= $room->max_occupants) {
                return $this->error("Room is full ({$current}/{$room->max_occupants} slots)");
            }
            if ($start === '' || $end === '') {
                return $this->error('Start and end date are required.');
            }
            if (! $this->isDate($start) || ! $this->isDate($end)) {
                return $this->error('Please enter valid dates.');
            }
            if ($end <= $start) {
                return $this->error('End date must be after start date.');
            }

            // Phase B (adviser 1A): a tenant may rent several rooms, but never the same room twice at once
            // (checked after the old checks, inside the lock).
            if ($tenant->tenancies()->where('status', 'Active')->where('room_id', $room->room_id)->exists()) {
                return $this->error("{$tenant->name} already rents this room.");
            }
            // The application may have been cancelled or rejected since the page was opened.
            if (! RoomApplication::whereKey($applied)->where('room_id', $room->room_id)->where('user_id', $tenant->user_id)->where('status', 'Verified')->exists()) {
                return $this->error('Only people who applied to this room and were verified can be added.');
            }

            // Legal limits (Phase A): the landlord's contract format must fit this room's rent (RA 9653 advance and
            // deposit, the late charge cap). Otherwise nobody is added and the landlord is told what to change.
            $terms = ContractTemplate::termsFor($owner);
            if ($limits = \App\Support\ContractLimits::check($terms, (float) $room->perPersonRent())) {
                return $this->error('Your contract format does not fit this room\'s rent: ' . reset($limits) . ' Change it on Contract format first.');
            }

            // The contract keeps its own copy of today's rent and the landlord's terms,
            // so changing the room price or the template later doesn't change this contract.
            // Rent: the room price for "per person" rooms; for "whole room" prices, the price split
            // by the room's capacity (see Room::perPersonRent()), so it stays the same when roommates come or go.
            $tenancy = Tenancy::create([
                'user_id' => $tenant->user_id,
                'room_id' => $room->room_id,
                'application_id' => (int) $applied,
                'start_date' => $start,
                'end_date' => $end,
                'status' => 'Active',
                'monthly_rent' => $room->perPersonRent(),
            ] + \App\Support\ContractDefaults::withDepositFromMonths(ContractTemplate::termsFor($owner), (float) $room->perPersonRent()));   // deposit in months: worked out from this rent

            $room->update(['status' => $current + 1 >= $room->max_occupants ? 'Occupied' : 'Available']);

            return $tenancy;
        });

        if ($result instanceof JsonResponse) {
            return $result;
        }

        // Tell the tenant (dashboard notice + email) after the contract is saved; a failure never undoes it.
        ContractNotifier::send($result, ContractNotice::NEW);

        return response()->json(['status' => 'success']);
    }

    /** POST /landlord/tenants/remove — the tenant "Left": end date becomes today if it was later. */
    public function remove(Request $request): JsonResponse
    {
        $tenancy = Tenancy::whereKey((int) $request->input('tenant_id'))->first();
        if (! $tenancy || ! $this->ownRoom($request, $tenancy->room_id)) {
            return $this->error('Tenant not found');
        }

        $today = now()->startOfDay();
        $tenancy->update([
            'status' => 'Left',
            'end_date' => $tenancy->end_date->lessThan($today) ? $tenancy->end_date : $today,
        ]);

        // Same rule as before: any tenant left → Occupied, nobody left → Available.
        $remaining = Tenancy::where('room_id', $tenancy->room_id)->where('status', 'Active')->count();
        Room::whereKey($tenancy->room_id)->update(['status' => $remaining > 0 ? 'Occupied' : 'Available']);
        RoomFilters::forgetListed();   // a mass update fires no model events

        return response()->json(['status' => 'removed']);
    }

    /** POST /landlord/rooms/tenants — list for the Remove Tenant window. */
    public function roomTenants(Request $request): JsonResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));
        if (! $room) {
            return response()->json([]);
        }

        return response()->json(
            Tenancy::with('user:user_id,name')
                ->where('room_id', $room->room_id)
                ->where('status', 'Active')
                ->orderBy('start_date')
                ->orderBy('tenant_id')
                ->get()
                ->map(fn (Tenancy $t) => [
                    'tenant_id' => $t->tenant_id,
                    'start_date' => $t->start_date->format('Y-m-d'),
                    'end_date' => $t->end_date->format('Y-m-d'),
                    'name' => $t->user->name,
                    'user_id' => $t->user_id,
                ])
        );
    }

    /**
     * POST /landlord/rooms/applicants — list for the Applicants window (newest first).
     * Contact details, answers and the viewing request only for Waiting / Verified applications (see ApplicantView).
     */
    public function applicants(Request $request): JsonResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));
        if (! $room) {
            return response()->json([]);
        }

        $apps = RoomApplication::with('user:user_id,name,email,profile_photo,birthday,age,contact_number,social_media_url,valid_id')
            ->where('room_id', $room->room_id)
            ->orderByDesc('applied_at')
            ->orderByDesc('application_id')
            ->get();

        // For "Assign to room" on Verified applications: is there a free slot, and who already rents a room?
        $roomFull = $room->activeTenancies()->count() >= max(1, (int) $room->max_occupants);
        $housed = Tenancy::where('status', 'Active')
            ->whereIn('user_id', $apps->pluck('user_id')->unique())
            ->pluck('room_id', 'user_id');   // user_id => room they rent now

        $unread = MessageThread::unreadCounts($request->user(), $apps->pluck('application_id'), asLandlord: true);

        return response()->json(
            $apps->map(function (RoomApplication $a) use ($room, $roomFull, $housed, $unread) {
                $reason = $this->assignReason($a, $room, $roomFull, $housed);
                $canAssign = $a->status === 'Verified' && $reason === null;
                $view = ApplicantView::make($a, $unread[$a->application_id] ?? 0);

                return $view + [
                    'room_name' => $room->room_name,
                    // Only Verified applicants can be assigned from here; reason says why not.
                    'can_assign' => $canAssign,
                    'reason' => $reason,
                    // The card as the Applicants page shows it (same template, everything escaped by Blade).
                    'card' => view('landlord.partials.applicant-card', [
                        'v' => $view, 'u' => $a->user, 'address' => $room->address, 'chatRoom' => $room->room_name, 'canAssign' => $canAssign, 'reason' => $reason, 'idPrefix' => 'dlg-app-',
                    ])->render(),
                ];
            })
        );
    }

    /**
     * GET /landlord/applicants: everyone who applied to any of my rooms, newest first, with the same
     * actions as the Applicants window of each room (Verify / Reject, viewing, then Assign to room).
     */
    public function applicantsPage(Request $request)
    {
        $apps = RoomApplication::with(['user:user_id,name,email,profile_photo,birthday,age,contact_number,social_media_url,valid_id', 'room:room_id,room_name,max_occupants,owner_id,address'])
            ->whereHas('room', fn ($q) => $q->where('owner_id', $request->user()->user_id))
            ->orderByDesc('applied_at')
            ->orderByDesc('application_id')
            ->get();

        // Same "can I assign?" rule as the window: a free slot in the room, and the person has no room yet.
        $active = Tenancy::where('status', 'Active')
            ->whereIn('room_id', $apps->pluck('room_id')->unique())
            ->selectRaw('room_id, count(*) as n')
            ->groupBy('room_id')
            ->pluck('n', 'room_id');
        $housed = Tenancy::where('status', 'Active')
            ->whereIn('user_id', $apps->pluck('user_id')->unique())
            ->pluck('room_id', 'user_id');

        $unread = MessageThread::unreadCounts($request->user(), $apps->pluck('application_id'), asLandlord: true);

        $rows = $apps->map(function (RoomApplication $a) use ($active, $housed, $unread) {
            $roomFull = (int) ($active[$a->room_id] ?? 0) >= max(1, (int) $a->room->max_occupants);
            $reason = $this->assignReason($a, $a->room, $roomFull, $housed);

            return (object) ['app' => $a, 'view' => ApplicantView::make($a, $unread[$a->application_id] ?? 0), 'can_assign' => $a->status === 'Verified' && $reason === null, 'reason' => $reason];
        });

        return view('landlord.applicants', [
            'rows' => $rows,
            'unreadTotal' => array_sum($unread),
            'waiting' => $apps->where('status', 'Pending')->count(),
            'slots' => ViewingTime::slots(),
            // Questions from visitors, with or without an account (the "Ask the landlord" form on a room page).
            'inquiries' => \App\Models\RoomInquiry::with('room:room_id,room_name')
                ->whereHas('room', fn ($q) => $q->where('owner_id', $request->user()->user_id))
                ->latest('id')->limit(20)->get(),
        ]);
    }

    /** POST /landlord/applications/viewing/confirm — confirm the time the tenant asked for. */
    public function confirmViewing(Request $request): JsonResponse
    {
        $app = $this->ownApplication($request);
        if (! $app) {
            return $this->error('Application not found');
        }
        if (! $app->isActive()) {
            return $this->error('This application is closed, so there is no viewing to confirm.');
        }
        if (! $app->hasViewing()) {
            return $this->error('There is no viewing time to confirm yet.');
        }
        if ($app->viewing_status === RoomApplication::VIEWING_CONFIRMED) {
            return $this->error('This viewing time is already confirmed.');
        }
        if ($app->viewing_proposed_by === 'landlord') {
            return $this->error('You suggested this time. The tenant needs to confirm it.');
        }
        if ($app->viewing_at->isPast()) {
            return $this->error('That time has already passed. Please pick another time.');
        }

        $app->confirmViewing();
        ApplicationNotifier::toTenant($app, ApplicationNotice::VIEWING_CONFIRMED);

        return response()->json(['status' => 'success']);
    }

    /** POST /landlord/applications/viewing/propose — pick another time (or suggest one when none was asked). */
    public function proposeViewing(Request $request): JsonResponse
    {
        $app = $this->ownApplication($request);
        if (! $app) {
            return $this->error('Application not found');
        }
        if (! $app->isActive()) {
            return $this->error('This application is closed, so you can\'t set a viewing time.');
        }

        [$at, $message] = ViewingTime::parse($request->input('viewing_date'), $request->input('viewing_time'), required: true);
        if (! $at) {
            return $this->error($message);
        }
        if ($app->hasViewing() && $app->viewing_at->equalTo($at) && $app->viewing_proposed_by === 'landlord') {
            return $this->error('You already suggested this time.');
        }

        $app->proposeViewing($at, 'landlord');
        ApplicationNotifier::toTenant($app, ApplicationNotice::VIEWING_PROPOSED);

        return response()->json(['status' => 'success']);
    }

    /** POST /landlord/applications/verify */
    public function verify(Request $request): JsonResponse
    {
        return $this->decide($request, 'Verified');
    }

    /** POST /landlord/applications/reject */
    public function reject(Request $request): JsonResponse
    {
        return $this->decide($request, 'Rejected');
    }

    // ---------------------------------------------------------------- helpers

    private function decide(Request $request, string $status): JsonResponse
    {
        $room = $this->ownRoom($request, $request->input('room_id'));
        if (! $room) {
            return $this->error('Unauthorized');
        }

        // Security fix: the application must really be for this room (the old code didn't check).
        $app = RoomApplication::whereKey((int) $request->input('application_id'))
            ->where('room_id', $room->room_id)
            ->first();
        if (! $app) {
            return $this->error('Application not found');
        }
        if ($app->status === 'Cancelled') {
            return $this->error('The tenant cancelled this application.');
        }
        if ($app->status === $status) {
            return response()->json(['status' => 'success']);   // pressed twice: nothing new to tell anyone
        }

        $app->forceFill(['status' => $status])->save();
        $app->setRelation('room', $room);
        ApplicationNotifier::toTenant($app, $status === 'Verified' ? ApplicationNotice::VERIFIED : ApplicationNotice::REJECTED);

        return response()->json(['status' => 'success']);
    }

    /** The application in application_id, if it is for one of my rooms. */
    private function ownApplication(Request $request): ?RoomApplication
    {
        $id = $request->input('application_id');
        if (! is_scalar($id) || ! ctype_digit((string) $id)) {   // e.g. application_id[]=1 is refused, not a crash
            return null;
        }

        return RoomApplication::whereKey((int) $id)
            ->whereHas('room', fn ($q) => $q->where('owner_id', $request->user()->user_id))
            ->first();
    }

    /** Why a Verified applicant can't be given this room (null = they can). Pending / Rejected: null. */
    private function assignReason(RoomApplication $a, Room $room, bool $roomFull, \Illuminate\Support\Collection $housed): ?string
    {
        if ($a->status !== 'Verified') {
            return null;
        }
        if ($housed->has($a->user_id)) {
            return (int) $housed[$a->user_id] === (int) $room->room_id ? 'Already lives here' : 'Already has a room';
        }

        return $roomFull ? 'Room is full' : null;
    }

    private function ownRoom(Request $request, mixed $roomId): ?Room
    {
        if (! is_scalar($roomId) || ! ctype_digit((string) $roomId)) {
            return null;
        }

        return Room::whereKey((int) $roomId)->where('owner_id', $request->user()->user_id)->first();
    }

    private function isDate(string $value): bool
    {
        $d = \DateTime::createFromFormat('!Y-m-d', $value);

        return $d && $d->format('Y-m-d') === $value;
    }

    private function error(string $message): JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => $message]);
    }
}
