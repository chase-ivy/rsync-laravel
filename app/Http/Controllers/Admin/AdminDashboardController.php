<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\MessageReport;
use App\Models\Report;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use App\Support\AdminQueues;
use App\Support\RoomFilters;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The admin's to-do home (adviser option 3A): "what needs me today?". Four count tiles, the oldest few items of each
 * queue with one button, and platform counts. Counts only: no peso amounts, no tenant's rent, payments or contracts
 * (Phase A: the admin is a platform operator; money is between the landlord and the tenant).
 */
class AdminDashboardController extends Controller
{
    /** Items shown per queue on the home page ("See all" opens the full list). */
    public const QUEUE_SIZE = 3;

    public function index(Request $request): View
    {
        $counts = AdminQueues::counts();

        $verifications = AdminQueues::pendingOwners()->limit(self::QUEUE_SIZE)->get();
        $reports = Report::with(['room:room_id,room_name,owner_id', 'room.owner:user_id,name'])
            ->whereIn('status', Report::OPEN)->orderBy('created_at')->orderBy('report_id')->limit(self::QUEUE_SIZE)->get();
        $messageReports = MessageReport::with(['message:id,sender_id,body,created_at', 'message.sender:user_id,name,role', 'reporter:user_id,name'])
            ->orderBy('created_at')->orderBy('id')->limit(self::QUEUE_SIZE)->get();
        $deletions = AccountDeletionRequest::with('user:user_id,name,email,role')
            ->where('status', AccountDeletionRequest::PENDING)->orderBy('requested_at')->orderBy('id')->limit(self::QUEUE_SIZE)->get();
        $suspended = User::whereNotNull('account_suspended_at')->whereNull('anonymised_at')->where('role', '!=', 'admin')
            ->orderByDesc('account_suspended_at')->limit(self::QUEUE_SIZE)
            ->get(['user_id', 'name', 'email', 'role', 'account_suspended_at', 'account_suspension_reason']);

        // Platform at a glance: counts only.
        $roles = User::where('role', '!=', 'admin')->whereNull('anonymised_at')
            ->selectRaw('role, COUNT(*) AS n')->groupBy('role')->pluck('n', 'role');
        $platform = [
            'tenants' => (int) ($roles['tenant'] ?? 0),
            'landlords' => (int) ($roles['landlord'] ?? 0) + (int) ($roles['sublessor'] ?? 0),
            'rooms_public' => RoomFilters::listed()->count(),
            'rooms_all' => Room::count(),
            'active_contracts' => Tenancy::where('status', 'Active')->count(),
        ];

        $hour = (int) now('Asia/Manila')->format('G');

        return view('admin.dashboard', [
            'greeting' => $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening'),
            'firstName' => explode(' ', trim((string) $request->user()->name))[0] ?: 'Admin',
            'counts' => $counts,
            'verifications' => $verifications,
            'reports' => $reports,
            'messageReports' => $messageReports,
            'deletions' => $deletions,
            'suspended' => $suspended,
            'platform' => $platform,
            'approvedWithoutDocs' => User::whereNotNull('approved_without_documents_at')->where('verified', true)->count(),
            ...AdminQueues::flash($request),
        ]);
    }
}
