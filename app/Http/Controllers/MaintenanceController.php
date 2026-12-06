<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequest;
use App\Support\RepairNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Replaces maintenance.php: the landlord's Repairs page. The top bar has a Repairs drop-down with three lists,
 * New / In progress / Done (the database keeps Pending / In Progress / Completed); the page shows the chosen one.
 * Shows only requests for the logged-in landlord's own rooms. The landlord moves a request along
 * (Start work, Mark as done) and writes a short reply the tenant sees; the tenant gets a notice.
 */
class MaintenanceController extends Controller
{
    /** Status order of the old database column (Pending, In Progress, Completed). */
    private const STATUS_ORDER = "CASE status WHEN 'Pending' THEN 1 WHEN 'In Progress' THEN 2 WHEN 'Completed' THEN 3 ELSE 4 END";

    /** The database statuses, in board order. */
    public const FILTERS = ['Pending', 'In Progress', 'Completed'];

    /** The words on the screen. */
    public const WORDS = ['Pending' => 'New', 'In Progress' => 'In progress', 'Completed' => 'Done'];

    /** Done requests shown before "Show older". */
    public const DONE_SHOWN = 6;

    public function index(Request $request)
    {
        $ownRequests = fn () => MaintenanceRequest::whereHas(
            'room', fn ($q) => $q->where('owner_id', $request->user()->user_id)
        );
        $columns = ['request_id', 'tenant_id', 'room_id', 'description', 'status', 'submitted_at', 'resolved_at', 'landlord_note'];
        $with = ['room:room_id,room_name', 'tenant:user_id,name,contact_number'];

        // The Repairs drop-down in the top bar (New / In progress / Done) opens this page with ?status=...
        // The page lists one status at a time; no or an unknown status means New (Pending).
        $filter = in_array($request->query('status'), self::FILTERS, true) ? $request->query('status') : null;
        $shown = $filter ?? 'Pending';
        $allDone = $request->query('done') === 'all';

        $items = $ownRequests()->with($with)
            ->where('status', $shown)
            ->when(
                $shown === 'Completed',
                // Done: the newest first, a few at a time with "Show older".
                fn ($q) => $q->orderByDesc('resolved_at')->orderByDesc('submitted_at')->orderByDesc('request_id')
                    ->when(! $allDone, fn ($q) => $q->limit(self::DONE_SHOWN)),
                // New and In progress: oldest first (the longest wait on top).
                fn ($q) => $q->orderBy('submitted_at')->orderBy('request_id')
            )
            ->get($columns);

        // How many per status (shown in the page heading).
        $counts = $ownRequests()
            ->selectRaw('status, COUNT(*) AS count')
            ->groupBy('status')
            ->orderByRaw(self::STATUS_ORDER)
            ->pluck('count', 'status')
            ->map(fn ($n) => (int) $n);

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('landlord.maintenance', [
            'shown' => $shown,
            'items' => $items,
            'counts' => $counts,
            'filter' => $filter,
            'allDone' => $allDone,
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /**
     * POST /landlord/maintenance/status: same rules as the admin's button
     * (Pending → In Progress → Completed, a completed request stays completed), plus an optional reply.
     * reply_only=1 saves the reply and keeps the status (also for a New request).
     * Without a landlord_note field the saved reply stays as it is (the Start work / Mark as done buttons).
     * Only for requests in the landlord's own rooms. The tenant gets a notice when something changed.
     */
    public function updateStatus(Request $request): RedirectResponse
    {
        $replyOnly = $request->boolean('reply_only');
        $v = Validator::make($request->all(), [
            'request_id' => ['required', 'integer'],
            'status' => $replyOnly ? ['nullable'] : ['required', 'in:In Progress,Completed'],
            'landlord_note' => ['nullable', 'string', 'max:500'],
        ], [
            'request_id.required' => 'Request not found.',
            'request_id.integer' => 'Request not found.',
            'status.required' => 'Please choose a status.',
            'status.in' => 'Unknown status.',
            'landlord_note.max' => 'The reply must be 500 characters or fewer.',
        ]);
        // The page's filter travels with the form, so we can go back to the same list.
        $filter = in_array($request->input('filter'), self::FILTERS, true) ? $request->input('filter') : null;
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first(), $filter);
        }

        $req = MaintenanceRequest::with('room:room_id,owner_id,room_name')->find((int) $request->input('request_id'));
        if (! $req) {
            return $this->back('err:Request not found.', $filter);
        }
        // Another landlord's request: not allowed.
        abort_unless($req->room && (int) $req->room->owner_id === (int) $request->user()->user_id, 403);

        if ($req->status === 'Cancelled') {
            return $this->back('err:The tenant cancelled this request.', $filter);
        }

        $old = $req->status;
        $new = $replyOnly ? $old : $request->input('status');
        $what = '"' . Str::limit((string) $req->description, 40) . '"';
        if ($old === 'Completed' && $new !== 'Completed') {
            return $this->back("err:{$what} is already done.", $filter);
        }

        $oldNote = $req->landlord_note;
        $note = $request->has('landlord_note') ? trim((string) $request->input('landlord_note', '')) : (string) $oldNote;
        $wasCompleted = $old === 'Completed';
        $req->forceFill([
            'status' => $new,
            // Keep the first completion time if only the reply changes.
            'resolved_at' => $new === 'Completed' ? ($wasCompleted && $req->resolved_at ? $req->resolved_at : now()) : null,
            'landlord_note' => $note === '' ? null : $note,
        ])->save();

        $noteChanged = (string) $oldNote !== (string) $req->landlord_note;
        if ($old !== $new || $noteChanged) {
            RepairNotifier::updated($req, $old !== $new ? $new : 'reply', (string) $request->user()->name);   // never throws
        }

        $message = match (true) {
            $old !== $new && $new === 'Completed' => "{$what} is marked as done.",
            $old !== $new => "{$what} moved to In progress.",
            $noteChanged => "Your reply on {$what} was saved.",
            default => "Nothing changed on {$what}.",
        };

        return $this->back($message, $filter);
    }

    private function back(string $msg, ?string $filter = null): RedirectResponse
    {
        return redirect()->route('landlord.maintenance', $filter ? ['status' => $filter] : [])->with('msg', $msg);
    }
}
