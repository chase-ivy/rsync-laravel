<?php

namespace App\Http\Controllers;

use App\Models\ApplicationMessage;
use App\Models\Bill;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\RoomApplication;
use App\Models\RoomImage;
use App\Models\Tenancy;
use App\Models\User;
use App\Support\BillReminders;
use App\Support\MessageThread;
use App\Support\TenantAttention;
use App\Support\TenantRooms;
use App\Support\ViewingTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Replaces tenant_dashboard.php. Only tenants get here (route uses the 'role:tenant' check).
 * Four pages under the shared top bar: My room (index), Payments (with the landlord's bills), Repairs and Applications.
 * The forms post to TenantRequestController / TenantApplicationController and come back to their page.
 */
class TenantDashboardController extends Controller
{
    /**
     * GET /tenant/dashboard — My room: the room card and "Needs your attention".
     * Phase B: with 2 or more running contracts a row of room buttons picks one (?room=<contract>; the first one when
     * nothing is picked); each button shows that room's to-do count. One room looks exactly as before.
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $bookings = $this->loadBookings($user);
        $applications = $this->loadApplications($user);
        $archivedApps = $this->archivedApps($user, $applications);
        $maintenance = $this->loadMaintenance($user);
        $payments = $this->loadPayments($user);
        $today = now('Asia/Manila');
        BillReminders::runOncePerDay();   // after the page is sent; see docs/BILLS.md

        $attention = TenantAttention::items($bookings, $payments, $maintenance, $applications, $archivedApps, $today, $this->openBills($user));
        // A notice link ?chat=t12 opens that contract's room, so its Message button is on the page.
        $chat = $request->query('chat');
        if (! TenantRooms::requested($request) && is_string($chat) && preg_match('/^t(\d+)$/', $chat, $m)) {
            $request->query->set('room', $m[1]);
        }
        $picked = TenantRooms::picked($request, $bookings) ?? $bookings->first();
        $shown = $bookings->count() > 1 && $picked ? $bookings->filter(fn ($b) => $b->is($picked))->values() : $bookings;

        return view('tenant.dashboard', $this->flash($request) + [
            'bookings' => $shown,
            'allBookings' => $bookings,
            'picked' => $picked,
            'roomCounts' => TenantAttention::countsByRoom($attention),
            'applications' => $applications,
            'archivedApps' => $archivedApps,
            'attention' => $bookings->count() > 1 ? TenantAttention::forRoom($attention, $picked?->tenant_id) : $attention,
            // Unread messages from the landlord per contract ("1 new" on Message landlord).
            'unreadTenancy' => MessageThread::unreadCounts($user, $bookings->pluck('tenant_id'), asLandlord: false, kind: MessageThread::TENANCY),
        ]);
    }

    /** Paid bills shown under "Paid bills" on the Payments page. */
    public const PAID_BILLS_SHOWN = 5;

    /**
     * GET /tenant/payments — the bills from the landlord, record a payment, and the list of payments.
     * With 2 or more rooms: nothing picked = every room (each line says its room, the form asks "Which room is this
     * for?"); ?room= = only that contract's bills and payments.
     */
    public function payments(Request $request): View
    {
        $user = $request->user();
        $bookings = $this->loadBookings($user);
        $picked = TenantRooms::picked($request, $bookings);
        $payments = $this->loadPayments($user);
        $attention = TenantAttention::items($bookings, $payments, collect(), collect(), [], now('Asia/Manila'), $this->openBills($user));
        if ($bookings->count() > 1 && $picked) {
            $payments = $payments->where('tenancy_id', $picked->tenant_id)->values();
        }
        $onlyPicked = fn ($q) => $bookings->count() > 1 && $picked ? $q->where('tenancy_id', $picked->tenant_id) : $q;
        BillReminders::runOncePerDay();   // after the page is sent; see docs/BILLS.md

        return view('tenant.payments', $this->flash($request) + [
            'bookings' => $bookings,
            'picked' => $picked,
            'roomCounts' => $this->moneyCounts($attention),
            'payments' => $payments,
            // Bills (rent, water, electricity, …): everything still to pay, soonest first, and the last few paid ones.
            'openBills' => $onlyPicked(Bill::forTenant($user->user_id)->with('tenancy.room:room_id,room_name'))
                ->whereIn('status', [Bill::UNPAID, Bill::REPORTED])
                ->orderBy('due_date')->orderBy('bill_id')
                ->get(),
            'paidBills' => $onlyPicked(Bill::forTenant($user->user_id)->with('tenancy.room:room_id,room_name'))
                ->where('status', Bill::PAID)
                ->orderByDesc('paid_at')->orderByDesc('bill_id')
                ->limit(self::PAID_BILLS_SHOWN)
                ->get(),
            'billToday' => \Illuminate\Support\Carbon::parse(now('Asia/Manila')->toDateString()),
            'nextDue' => $picked ? TenantAttention::nextDue($picked, now('Asia/Manila')) : null,
            'paidTotal' => (float) $payments->where('status', 'Verified')->sum('amount'),
            'waitingTotal' => (float) $payments->where('status', 'Pending')->sum('amount'),
        ]);
    }

    /** GET /tenant/repairs — ask for a repair, and the requests with the landlord's replies (per room with ?room=). */
    public function repairs(Request $request): View
    {
        $user = $request->user();
        $bookings = $this->loadBookings($user);
        $picked = TenantRooms::picked($request, $bookings);
        $maintenance = $this->loadMaintenance($user, withPhotos: true);
        $attention = TenantAttention::items($bookings, collect(), $maintenance, collect(), [], now('Asia/Manila'));
        if ($bookings->count() > 1 && $picked) {
            $maintenance = $maintenance->where('room_id', $picked->room_id)->values();
        }

        return view('tenant.repairs', $this->flash($request) + [
            'bookings' => $bookings,
            'picked' => $picked,
            'roomCounts' => TenantAttention::countsByRoom($attention),
            'maintenance' => $maintenance,
        ]);
    }

    /** GET /tenant/applications — every application, the viewing time, cancel, and messages. */
    public function applications(Request $request): View
    {
        $user = $request->user();
        $applications = $this->loadApplications($user);
        $archivedApps = $this->archivedApps($user, $applications);

        // Closed applications keep a "Read messages" button only when there is something to read.
        $closedIds = $applications->filter(fn ($a) => ! $a->isActive() || in_array((int) $a->application_id, $archivedApps, true))->pluck('application_id');
        $withMessages = $closedIds->isEmpty() ? [] : ApplicationMessage::whereIn('application_id', $closedIds)
            ->distinct()->pluck('application_id')->map(fn ($id) => (int) $id)->all();

        return view('tenant.applications', $this->flash($request) + [
            'applications' => $applications,
            'archivedApps' => $archivedApps,
            'withMessages' => $withMessages,
            // Unread messages from the landlord, per application ("2 new" on Message landlord).
            'unreadMessages' => MessageThread::unreadCounts($user, $applications->pluck('application_id'), asLandlord: false),
            'slots' => ViewingTime::slots(),
            'viewingReopen' => $request->session()->get('viewing_reopen'),   // a time that was refused: open its window again
        ]);
    }

    /** POST /tenant/notifications/read — mark every notice as read (kept for old pages; the bell uses /notices/read). */
    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('tenant.dashboard')->with('msg', 'All notifications were marked as read.');
    }

    /** The tenant's Active rentals, oldest start first (same query as before). */
    private function loadBookings(User $user): Collection
    {
        return TenantRooms::active($user);
    }

    /** Money to-dos per room for the Payments page buttons (rent and bills only). */
    private function moneyCounts(array $attention): array
    {
        return TenantAttention::countsByRoom(array_filter($attention, fn ($i) => str_starts_with($i['key'], 'rent-') || str_starts_with($i['key'], 'bill-')));
    }

    /**
     * The tenant's applications, newest first, with the room's name, price, description and cover photo
     * (oopPHP::get_tenant_applications()).
     */
    private function loadApplications(User $user): Collection
    {
        return RoomApplication::query()
            ->join('rooms', 'rooms.room_id', '=', 'applications.room_id')
            ->where('applications.user_id', $user->user_id)
            ->select('applications.*', 'rooms.room_name', 'rooms.price', 'rooms.description', 'rooms.address')
            ->addSelect(['landlord_name' => User::select('name')->whereColumn('users.user_id', 'rooms.owner_id')->limit(1)])   // for Message landlord
            ->addSelect(['cover_image' => RoomImage::select('filename')
                ->whereColumn('room_images.room_id', 'rooms.room_id')
                ->orderBy('sort_order')
                ->orderBy('image_id')
                ->limit(1)])
            ->orderByDesc('applications.applied_at')
            ->orderByDesc('applications.application_id')
            ->get();
    }

    /** Applications that became a contract: no viewing or cancelling any more, their messages are only to read. */
    private function archivedApps(User $user, Collection $applications): array
    {
        return $applications->isEmpty() ? []
            : MessageThread::archivedApplicationIds($applications,
                Tenancy::where('user_id', $user->user_id)->get(['tenant_id', 'user_id', 'room_id', 'application_id']));
    }

    private function loadMaintenance(User $user, bool $withPhotos = false): Collection
    {
        return MaintenanceRequest::with(['room:room_id,room_name,owner_id', 'room.owner:user_id,name'])
            ->when($withPhotos, fn ($q) => $q->with('images:image_id,request_id'))
            ->where('tenant_id', $user->user_id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('request_id')
            ->get();
    }

    /** The tenant's bills still to pay (or waiting for the landlord to confirm), soonest first. */
    private function openBills(User $user): Collection
    {
        return Bill::forTenant($user->user_id)->with('tenancy.room:room_id,room_name')
            ->whereIn('status', [Bill::UNPAID, Bill::REPORTED])
            ->orderBy('due_date')->orderBy('bill_id')
            ->get();
    }

    private function loadPayments(User $user): Collection
    {
        return Payment::where('user_id', $user->user_id)
            ->orderByDesc('date')
            ->orderByDesc('payment_id')
            ->get();
    }

    /** The one-time message, like $_SESSION['msg'] ("err:..." = red). */
    private function flash(Request $request): array
    {
        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return ['msg' => $isErr ? substr($msg, 4) : $msg, 'isErr' => (bool) $isErr];
    }
}
