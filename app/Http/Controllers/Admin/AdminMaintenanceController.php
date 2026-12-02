<?php

namespace App\Http\Controllers\Admin;

use App\Support\Pages;
use App\Http\Controllers\Controller;
use App\Models\MaintenanceRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Replaces the demo maintainance.php: every maintenance request (all rooms),
 * buttons to move it along, and the Maintenance Status Report.
 */
class AdminMaintenanceController extends Controller
{
    /** Requests per page (both tables show the same page). */
    public const PER_PAGE = 25;

    public function index(Request $request)
    {
        // The report totals for ALL requests, counted by the database in one query.
        $counts = MaintenanceRequest::toBase()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
        $total = (int) $counts->sum();

        $requests = MaintenanceRequest::with(['tenant:user_id,name', 'room:room_id,room_name', 'images'])
            ->orderByRaw("CASE status WHEN 'Pending' THEN 1 WHEN 'In Progress' THEN 2 ELSE 3 END")
            ->orderByDesc('submitted_at')
            ->orderByDesc('request_id')
            ->paginate(self::PER_PAGE, total: $total)
            ->withQueryString();

        if ($to = Pages::outOfRange($requests)) {
            return redirect($to);
        }

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.maintenance', [
            'requests' => $requests,
            'total' => $total,
            'completed' => (int) ($counts['Completed'] ?? 0),
            'inProgress' => (int) ($counts['In Progress'] ?? 0),
            'pending' => (int) ($counts['Pending'] ?? 0),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /admin/maintenance/status — Pending → In Progress → Completed. */
    public function updateStatus(Request $request): RedirectResponse
    {
        if (! in_array($request->input('status'), ['In Progress', 'Completed'], true)) {
            return $this->back('err:Unknown status.');
        }

        $req = MaintenanceRequest::find((int) $request->input('request_id'));
        if (! $req) {
            return $this->back('err:Request not found.');
        }
        if ($req->status === 'Completed') {
            return $this->back('err:' . self::code($req->request_id) . ' is already completed.');
        }

        $new = $request->input('status');
        $was = $req->status;
        $req->update([
            'status' => $new,
            'resolved_at' => $new === 'Completed' ? now() : null,
        ]);
        if ($was !== $new) {
            \App\Support\RepairNotifier::updated($req, $new, 'The RSYNC admin');   // never throws
        }

        return $this->back(self::code($req->request_id) . " marked {$new}.");
    }

    /** Request number shown on the page, e.g. 3 → "MR-003" (like the old demo). */
    public static function code(int $id): string
    {
        return 'MR-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
    }

    private function back(string $msg): RedirectResponse
    {
        return redirect()->to(Pages::backTo('admin.maintenance'))->with('msg', $msg);
    }
}