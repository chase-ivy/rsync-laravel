<?php

namespace App\Http\Controllers;

use App\Models\ApplicationMessage;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\RoomApplication;
use App\Models\RoomImage;
use App\Models\Tenancy;
use App\Models\User;
use App\Support\MessageThread;
use App\Support\TenantAttention;
use App\Support\ViewingTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Replaces tenant_dashboard.php. Only tenants get here (route uses the 'role:tenant' check).
 * Four pages under the shared top bar: My room (index), Payments, Repairs and Applications.
 * The forms post to TenantRequestController / TenantApplicationController and come back to their page.
 */
class TenantDashboardController extends Controller
{
    /** GET /tenant/dashboard — My room: the room card and "Needs your attention". */
    public function index(Request $request): View
    {
        $user = $request->user();
        $bookings = $this->loadBookings($user);
        $applications = $this->loadApplications($user);
        $archivedApps = $this->archivedApps($user, $applications);
        $maintenance = $this->loadMaintenance($user);
        $payments = $this->loadPayments($user);
        $today = now('Asia/Manila');

        return view('tenant.dashboard', $this->flash($request) + [
            'bookings' => $bookings,
            'applications' => $applications,
            'archivedApps' => $archivedApps,
            'payments' => $payments,
            'nextDue' => ($first = $bookings->first()) ? TenantAttention::nextDue($first, $today) : null,
            'attention' => TenantAttention::items($bookings, $payments, $maintenance, $applications, $archivedApps, $today),
            // Unread messages from the landlord per contract ("1 new" on Message landlord).
            'unreadTenancy' => MessageThread::unreadCounts($user, $bookings->pluck('tenant_id'), asLandlord: false, kind: MessageThread::TENANCY),
        ]);
    }

    /** GET /tenant/payments — record a payment, and the list of payments. */
    public function payments(Request $request): View
    {
        $user = $request->user();
        $bookings = $this->loadBookings($user);
        $payments = $this->loadPayments($user);
        $first = $bookings->first();

        return view('tenant.payments', $this->flash($request) + [
            'bookings' => $bookings,
            'payments' => $payments,
            'nextDue' => $first ? TenantAttention::nextDue($first, now('Asia/Manila')) : null,
            'paidTotal' => (float) $payments->where('status', 'Verified')->sum('amount'),
            'waitingTotal' => (float) $payments->where('status', 'Pending')->sum('amount'),
        ]);
    }

    /** GET /tenant/repairs — ask for a repair, and the requests with the landlord's replies. */
    public function repairs(Request $request): View
    {
        $user = $request->user();

        return view('tenant.repairs', $this->flash($request) + [
            'bookings' => $this->loadBookings($user),
            'maintenance' => $this->loadMaintenance($user),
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
        return Tenancy::with(['room' => fn ($q) => $q->withListingInfo(), 'room.owner:user_id,name'])
            ->where('user_id', $user->user_id)
            ->where('status', 'Active')
            ->orderBy('start_date')
            ->orderBy('tenant_id')
            ->get();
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

    private function loadMaintenance(User $user): Collection
    {
        return MaintenanceRequest::with(['room:room_id,room_name,owner_id', 'room.owner:user_id,name'])
            ->where('tenant_id', $user->user_id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('request_id')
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
