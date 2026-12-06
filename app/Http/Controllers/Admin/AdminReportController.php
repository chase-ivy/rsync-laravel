<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Report;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin: reports about listings and landlords. Filter ?type=listing|landlord and ?status=open|Resolved.
 * Several open reports about the same room mean it should be looked at (flagged in the list).
 */
class AdminReportController extends Controller
{
    public const PER_PAGE = 20;

    /** Open reports on one room (and kind) from this many people get a "look at this" flag. */
    public const FLAG_AT = 3;

    public function index(Request $request)
    {
        $type = in_array($request->query('type'), [Report::LISTING, Report::LANDLORD], true) ? $request->query('type') : null;
        $status = in_array($request->query('status'), ['open', 'Resolved'], true) ? $request->query('status') : null;

        $reports = Report::with(['user:user_id,name,email', 'room:room_id,room_name,owner_id', 'room.owner:user_id,name,email'])
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($status === 'open', fn ($q) => $q->whereIn('status', Report::OPEN))
            ->when($status === 'Resolved', fn ($q) => $q->where('status', 'Resolved'))
            ->orderByRaw("CASE status WHEN 'Pending' THEN 0 WHEN 'Reviewed' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')->orderByDesc('report_id')
            ->paginate(self::PER_PAGE)->withQueryString();
        if ($to = Pages::outOfRange($reports)) {
            return redirect($to);
        }

        // How many open reports each (room, kind) has, for the flag.
        $roomIds = $reports->pluck('room_id')->unique();
        $openCounts = Report::whereIn('room_id', $roomIds)->whereIn('status', Report::OPEN)
            ->selectRaw('room_id, type, COUNT(*) AS n')->groupBy('room_id', 'type')->get()
            ->mapWithKeys(fn ($r) => [$r->room_id . ':' . $r->type => (int) $r->n]);

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.reports', [
            'reports' => $reports, 'type' => $type, 'status' => $status, 'openCounts' => $openCounts,
            'flagAt' => self::FLAG_AT, 'msg' => $isErr ? substr($msg, 4) : $msg, 'isErr' => $isErr,
        ]);
    }

    /** POST /admin/reports/{id}/status — status = Reviewed | Resolved */
    public function status(Request $request, int $id): RedirectResponse
    {
        $report = Report::find($id);
        $to = Pages::backToAny(['admin.reports', 'admin.dashboard']);
        if (! $report) {
            return redirect($to)->with('msg', 'err:That report was not found.');
        }
        $status = $request->input('status');
        if (! in_array($status, ['Reviewed', 'Resolved'], true)) {
            return redirect($to)->with('msg', 'err:Please choose Reviewed or Resolved.');
        }
        $report->update(['status' => $status]);
        \App\Models\AdminAuditLog::record($request->user(), 'report.' . strtolower($status), 'report', $report->report_id, "Marked {$report->type} report {$report->report_id} {$status}.");

        return redirect($to)->with('msg', 'The report is marked ' . strtolower($status) . '.');
    }
}
