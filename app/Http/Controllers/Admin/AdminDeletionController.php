<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\AdminAuditLog;
use App\Support\AccountEraser;
use App\Support\AdminQueues;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Deletion requests (Data Privacy Act, right to erasure). Approve = AccountEraser (anonymise, delete private files,
 * keep the records a landlord needs with the name replaced). Refuse = a short reason the person can read on their
 * Account page. Both are written to the activity log.
 */
class AdminDeletionController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request): View|RedirectResponse
    {
        $show = $request->query('show') === 'done' ? 'done' : 'pending';
        $requests = AccountDeletionRequest::with(['user:user_id,name,email,role,anonymised_at', 'decider:user_id,name'])
            ->when($show === 'pending', fn ($q) => $q->where('status', AccountDeletionRequest::PENDING)->orderBy('requested_at')->orderBy('id'))
            ->when($show === 'done', fn ($q) => $q->where('status', '!=', AccountDeletionRequest::PENDING)->orderByDesc('decided_at')->orderByDesc('id'))
            ->paginate(self::PER_PAGE)->withQueryString();
        if ($to = Pages::outOfRange($requests)) {
            return redirect($to);
        }

        return view('admin.deletions', ['requests' => $requests, 'show' => $show, ...AdminQueues::flash($request)]);
    }

    /** POST /admin/deletion-requests/{id}/approve */
    public function approve(Request $request, int $id): RedirectResponse
    {
        $req = AccountDeletionRequest::with('user')->find($id);
        if (! $req || $req->status !== AccountDeletionRequest::PENDING || ! $req->user) {
            return $this->back('err:That request is not waiting any more.');
        }
        $email = $req->user->email;
        if ($error = AccountEraser::erase($req->user)) {
            AdminAuditLog::record($request->user(), 'deletion.blocked', 'user', $req->user_id, "Could not delete {$email}: {$error}");

            return $this->back('err:' . $error);
        }
        $req->forceFill(['status' => AccountDeletionRequest::DONE, 'decided_at' => now(), 'decided_by' => $request->user()->user_id])->save();

        // The activity log must not keep the deleted person's email: replace it in every earlier line.
        $label = "deleted user #{$req->user_id}";
        AdminAuditLog::where('summary', 'like', '%' . $email . '%')->get(['id', 'summary'])
            ->each(fn (AdminAuditLog $log) => $log->forceFill(['summary' => str_ireplace($email, $label, $log->summary)])->save());
        AdminAuditLog::record($request->user(), 'deletion.done', 'user', $req->user_id, "Deleted the account of {$label} on their request (personal data removed, records kept).");

        return $this->back('The account was deleted. Personal details and private files are gone; contracts and payments stay with the name replaced.');
    }

    /** POST /admin/deletion-requests/{id}/refuse — note = the reason the person sees. */
    public function refuse(Request $request, int $id): RedirectResponse
    {
        $req = AccountDeletionRequest::with('user:user_id,email')->find($id);
        if (! $req || $req->status !== AccountDeletionRequest::PENDING) {
            return $this->back('err:That request is not waiting any more.');
        }
        $note = trim(mb_substr(preg_replace('/[^\P{C}]/u', '', (string) $request->input('note', '')) ?? '', 0, 500));
        if (mb_strlen($note) < 10) {
            return $this->back('err:Please write the reason the person will read (at least 10 characters).');
        }
        $req->forceFill(['status' => AccountDeletionRequest::REFUSED, 'decided_at' => now(), 'decided_by' => $request->user()->user_id, 'decision_note' => $note])->save();
        AdminAuditLog::record($request->user(), 'deletion.refused', 'user', $req->user_id, 'Did not delete ' . ($req->user?->email ?? 'an account') . ". Reason: {$note}");

        return $this->back('The request was refused. The person sees your reason on their Account page.');
    }

    private function back(string $msg): RedirectResponse
    {
        return redirect()->to(Pages::backToAny(['admin.deletions', 'admin.dashboard']))->with('msg', $msg);
    }
}
