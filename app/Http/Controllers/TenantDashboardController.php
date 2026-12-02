<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\RoomApplication;
use App\Models\RoomImage;
use App\Models\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Replaces tenant_dashboard.php. Only tenants get here (route uses the 'role:tenant' check).
 */
class TenantDashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        // "Your Applied Rooms": the tenant's Active rentals, oldest start first (same query as before).
        $bookings = Tenancy::with(['room' => fn ($q) => $q->withListingInfo(), 'room.owner:user_id,name'])
            ->where('user_id', $user->user_id)
            ->where('status', 'Active')
            ->orderBy('start_date')
            ->orderBy('tenant_id')
            ->get();

        // "Your Applications": newest first, with the room's name, price, description and cover photo
        // (oopPHP::get_tenant_applications()).
        $applications = RoomApplication::query()
            ->join('rooms', 'rooms.room_id', '=', 'applications.room_id')
            ->where('applications.user_id', $user->user_id)
            ->select('applications.*', 'rooms.room_name', 'rooms.price', 'rooms.description', 'rooms.address')
            ->addSelect(['landlord_name' => \App\Models\User::select('name')->whereColumn('users.user_id', 'rooms.owner_id')->limit(1)])   // for Message landlord
            ->addSelect(['cover_image' => RoomImage::select('filename')
                ->whereColumn('room_images.room_id', 'rooms.room_id')
                ->orderBy('sort_order')
                ->orderBy('image_id')
                ->limit(1)])
            ->orderByDesc('applications.applied_at')
            ->orderByDesc('applications.application_id')
            ->get();

        // Same one-time message as $_SESSION['msg'] ("err:..." = red).
        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        // New: the tenant's own maintenance requests and payments.
        $maintenance = MaintenanceRequest::with('room:room_id,room_name')
            ->where('tenant_id', $user->user_id)
            ->orderByDesc('submitted_at')
            ->orderByDesc('request_id')
            ->get();
        $payments = Payment::where('user_id', $user->user_id)
            ->orderByDesc('date')
            ->orderByDesc('payment_id')
            ->get();

        // Bills (rent, water, electricity, …): everything still to pay, soonest first, and the last few paid ones.
        $billWith = ['tenancy.room:room_id,room_name'];
        $openBills = Bill::forTenant($user->user_id)->with($billWith)
            ->whereIn('status', [Bill::UNPAID, Bill::REPORTED])
            ->orderBy('due_date')->orderBy('bill_id')
            ->get();
        $paidBills = Bill::forTenant($user->user_id)->with($billWith)
            ->where('status', Bill::PAID)
            ->orderByDesc('paid_at')->orderByDesc('bill_id')
            ->limit(5)
            ->get();

        // Notices (new / changed contract), newest first. Read ones stay listed, so the tenant can look back.
        // The box shows 3 at a time with Newer / Older buttons; the 30 newest are kept on the page.
        $notifications = $user->notifications()->latest()->limit(30)->get();
        $unreadCount = $user->unreadNotifications()->count();

        // Small summaries for the dashboard: when rent is due next, and what has been paid.
        $today = now('Asia/Manila');
        $nextDue = $bookings->first()?->nextRentDue($today);
        $paidTotal = (float) $payments->where('status', 'Verified')->sum('amount');
        $waitingTotal = (float) $payments->where('status', 'Pending')->sum('amount');

        // Unread messages from the landlord, per application ("2 new" on Message landlord) and per contract (My room).
        $unreadMessages = \App\Support\MessageThread::unreadCounts($user, $applications->pluck('application_id'), asLandlord: false);
        $unreadTenancy = \App\Support\MessageThread::unreadCounts($user, $bookings->pluck('tenant_id'), asLandlord: false, kind: \App\Support\MessageThread::TENANCY);
        // Applications that became a contract: their conversation is read-only now ("Read messages").
        $archivedApps = $applications->isEmpty() ? []
            : \App\Support\MessageThread::archivedApplicationIds($applications,
                Tenancy::where('user_id', $user->user_id)->get(['tenant_id', 'user_id', 'room_id', 'application_id']));
        // Closed applications keep a "Read messages" button only when there is something to read.
        $closedIds = $applications->filter(fn ($a) => ! $a->isActive() || in_array((int) $a->application_id, $archivedApps, true))->pluck('application_id');
        $withMessages = $closedIds->isEmpty() ? [] : \App\Models\ApplicationMessage::whereIn('application_id', $closedIds)
            ->distinct()->pluck('application_id')->map(fn ($id) => (int) $id)->all();

        return view('tenant.dashboard', [
            'unreadMessages' => $unreadMessages,
            'unreadTenancy' => $unreadTenancy,
            'archivedApps' => $archivedApps,
            'withMessages' => $withMessages,
            'notifications' => $notifications,
            'unreadCount' => $unreadCount,
            'nextDue' => $nextDue,
            'paidTotal' => $paidTotal,
            'waitingTotal' => $waitingTotal,
            'bookings' => $bookings,
            'applications' => $applications,
            'maintenance' => $maintenance,
            'payments' => $payments,
            'openBills' => $openBills,
            'paidBills' => $paidBills,
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
            'slots' => \App\Support\ViewingTime::slots(),
            'viewingReopen' => $request->session()->get('viewing_reopen'),   // a time that was refused: open its window again
        ]);
    }

    /** POST /tenant/notifications/read — "Mark all as read" in the Notifications box. */
    public function markNotificationsRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('tenant.dashboard')->with('msg', 'All notifications were marked as read.');
    }
}