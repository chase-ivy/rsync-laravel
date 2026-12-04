<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\MessageReport;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Reported messages: what someone received and reported, who sent it, who reported it and why.
 * "Dismiss" removes the report (the message stays in its conversation).
 */
class AdminMessageReportController extends Controller
{
    public const PER_PAGE = 25;

    public function index(Request $request)
    {
        $reports = MessageReport::with([
            'message:id,application_id,tenancy_id,sender_id,body,created_at',
            'message.sender:user_id,name,email,role',
            'message.application:application_id,room_id',
            'message.application.room:room_id,room_name',
            'message.tenancy:tenant_id,room_id',          // messages sent during a stay (no application)
            'message.tenancy.room:room_id,room_name',
            'reporter:user_id,name,email,role',
        ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        if ($to = Pages::outOfRange($reports)) {
            return redirect($to);
        }

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.messages', [
            'reports' => $reports,
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /admin/message-reports/{id}/dismiss */
    public function dismiss(Request $request, int $id): RedirectResponse
    {
        $report = MessageReport::with('message')->find($id);
        if (! $report) {
            return redirect(Pages::backTo('admin.messages'))->with('msg', 'err:That report was already dismissed.');
        }
        $summary = 'Dismissed a report about message #' . ($report->message_id ?? 'unknown') . '.';
        $report->delete();
        AdminAuditLog::record($request->user(), 'moderation.report_dismissed', 'message_report', $id, $summary);

        return redirect(Pages::backTo('admin.messages'))->with('msg', 'The report was dismissed. The conversation message remains.');
    }
}
