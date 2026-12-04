<?php

namespace App\Http\Controllers;

use App\Models\ApplicationMessage;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\RoomApplication;
use App\Models\RoomImage;
use App\Models\Tenancy;
use App\Models\TenantBill;
use App\Models\User;
use App\Support\MessageThread;
use App\Support\ViewingTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Replaces tenant_dashboard.php: the tenant's pages — My room, Payment, Payment history, Maintenance request,
 * Your repairs and Applications. Each one is its own page (the left panel in tenant/layout links them), so a
 * page loads only what it shows. Only tenants get here (routes use the 'role:tenant' check).
 */
class TenantDashboardController extends Controller
{
    /** GET /tenant/dashboard — My room: the rental, updates, notifications and the next rent. */
    public function index(Request $request)
    {
        $user = $request->user();
        $bookings = $this->bookings($user);
        $maintenance = $this->repairRequests($user);
        $payments = $this->paymentList($user);
        $applications = $this->applicationList($user);
        $dueBills = $bookings->isEmpty() ? collect() : TenantBill::with('tenancy.room:room_id,room_name')
            ->whereIn('tenancy_id', $bookings->pluck('tenant_id'))
            ->where('status', 'Pending')->orderBy('due_date')->orderBy('bill_id')->limit(6)->get();

        // "Updates": the latest of each. A repair in progress comes before one that is still waiting.
        $latestRequest = $maintenance->firstWhere('status', 'In Progress') ?? $maintenance->firstWhere('status', 'Pending') ?? $maintenance->first();

        // Notices (new / changed contract), newest first. Read ones stay listed, so the tenant can look back.
        // The box shows 3 at a time with Newer / Older buttons; the 30 newest are kept on the page.
        $notifications = $user->notifications()->latest()->limit(30)->get();
        $unreadCount = $user->unreadNotifications()->count();

        return view('tenant.dashboard', array_merge($this->shared($request, $maintenance, $applications), [
            'bookings' => $bookings,
            'latestRequest' => $latestRequest,
            'lastPayment' => $payments->first(),
            'latestApp' => $applications->first(),
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'dueBills' => $dueBills,
            // Small summaries for the page: when rent is due next, and what has been paid.
            'nextDue' => $bookings->first()?->nextRentDue(now('Asia/Manila')),
            'paidTotal' => (float) $payments->where('status', 'Verified')->sum('amount'),
            'waitingTotal' => (float) $payments->where('status', 'Pending')->sum('amount'),
            // Unread messages from the landlord, per contract ("2 new" on Message landlord).
            'unreadTenancy' => MessageThread::unreadCounts($user, $bookings->pluck('tenant_id'), asLandlord: false, kind: MessageThread::TENANCY),
        ]));
    }

    /** GET /tenant/payments — Payment: record rent that has been paid. */
    public function payments(Request $request)
    {
        $bookings = $this->bookings($request->user());

        return view('tenant.payments', array_merge($this->shared($request), [
            'bookings' => $bookings,
            'nextDue' => $bookings->first()?->nextRentDue(now('Asia/Manila')),
        ]));
    }

    /** GET /tenant/payment-history — every payment the tenant recorded, newest first. */
    public function paymentHistory(Request $request)
    {
        $payments = $this->paymentList($request->user());

        return view('tenant.payment-history', array_merge($this->shared($request), [
            'payments' => $payments,
            'paidTotal' => (float) $payments->where('status', 'Verified')->sum('amount'),
            'waitingTotal' => (float) $payments->where('status', 'Pending')->sum('amount'),
        ]));
    }

    /** GET /tenant/maintenance — Maintenance request: tell the landlord what needs fixing. */
    public function maintenance(Request $request)
    {
        return view('tenant.maintenance', array_merge($this->shared($request), [
            'bookings' => $this->bookings($request->user()),
        ]));
    }

    /** GET /tenant/repairs — Your repairs: the tenant's own requests and the landlord's replies. */
    public function repairs(Request $request)
    {
        return view('tenant.repairs', array_merge($this->shared($request), [
            'maintenance' => $this->repairRequests($request->user()),
        ]));
    }

    /** GET /tenant/applications — "Your Applications": rooms the tenant applied for, newest first. */
    public function applications(Request $request)
    {
        $user = $request->user();
        $applications = $this->applicationList($user);

        // Applications that became a contract: their conversation is read-only now ("Read messages").
        $archivedApps = $applications->isEmpty() ? []
            : MessageThread::archivedApplicationIds($applications,
                Tenancy::where('user_id', $user->user_id)->get(['tenant_id', 'user_id', 'room_id', 'application_id']));
        // Closed applications keep a "Read messages" button only when there is something to read.
        $closedIds = $applications->filter(fn ($a) => ! $a->isActive() || in_array((int) $a->application_id, $archivedApps, true))->pluck('application_id');
        $withMessages = $closedIds->isEmpty() ? [] : ApplicationMessage::whereIn('application_id', $closedIds)
            ->distinct()->pluck('application_id')->map(fn ($id) => (int) $id)->all();

        return view('tenant.applications', array_merge($this->shared($request, null, $applications), [
            'applications' => $applications,
            // Unread messages from the landlord, per application ("2 new" on Message landlord).
            'unreadMessages' => MessageThread::unreadCounts($user, $applications->pluck('application_id'), asLandlord: false),
            'archivedApps' => $archivedApps,
            'withMessages' => $withMessages,
            'slots' => ViewingTime::slots(),
            'viewingReopen' => $request->session()->get('viewing_reopen'),   // a time that was refused: open its window again
        ]));
    }

    /** POST /tenant/notifications/read — "Mark all as read" in the Notifications box. */
    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('tenant.dashboard')->with('msg', 'All notifications were marked as read.');
    }

    /**
     * What every tenant page needs: the counts on the left panel, and the one-time message left by a form
     * ("err:..." = red, same as the old $_SESSION['msg']). Pass the lists a page already loaded to skip the counts.
     */
    private function shared(Request $request, ?Collection $maintenance = null, ?Collection $applications = null): array
    {
        $user = $request->user();
        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return [
            'openRequests' => $maintenance
                ? $maintenance->whereIn('status', ['Pending', 'In Progress'])->count()
                : MaintenanceRequest::where('tenant_id', $user->user_id)->whereIn('status', ['Pending', 'In Progress'])->count(),
            'pendingApps' => $applications
                ? $applications->where('status', 'Pending')->count()
                : RoomApplication::where('user_id', $user->user_id)->where('status', 'Pending')->count(),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ];
    }

    /** "Your Applied Rooms": the tenant's Active rentals, oldest start first (same query as before). */
    private function bookings(User $user): Collection
    {
        return Tenancy::with(['room' => fn ($q) => $q->withListingInfo(), 'room.owner:user_id,name'])
            ->where('user_id', $user->user_id)
            ->where('status', 'Active')
            ->orderBy('start_date')
            ->orderBy('tenant_id')
            ->get();
    }

    /** The tenant's own maintenance requests, newest first, with the room's name. */
    private function repairRequests(User $user): Collection
    {
        return MaintenanceRequest::with('room:room_id,room_name')
            ->where('tenant_id', $user->user_id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('request_id')
            ->get();
    }

    /** The tenant's own payments, newest first. */
    private function paymentList(User $user): Collection
    {
        return Payment::where('user_id', $user->user_id)
            ->orderByDesc('date')
            ->orderByDesc('payment_id')
            ->get();
    }

    /**
     * The tenant's own applications, newest first, with the room's name, price, description and cover photo
     * (oopPHP::get_tenant_applications()).
     */
    private function applicationList(User $user): Collection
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
}
