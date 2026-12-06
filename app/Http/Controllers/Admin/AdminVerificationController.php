<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Support\AdminQueues;
use App\Support\AdminSearch;
use App\Support\Pages;
use App\Support\RoomFilters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Verifications: the documents landlords and sublessors send (business permit, fire safety certificate, sanitary
 * permit, barangay clearance), approve or reject. Only owners are reviewed; tenants never are (Phase A, H1).
 * Approval is what makes a landlord's rooms public (Room::scopeFromApprovedOwner); rejecting hides them again.
 * Second list: landlords approved without documents because they listed rooms before document checks started
 * (migration 2026_12_06_100100). The admin can take that approval back.
 */
class AdminVerificationController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request): View|RedirectResponse
    {
        $q = AdminSearch::text($request->query('q'));
        $pending = AdminQueues::pendingOwners()
            ->when($q !== '', fn ($w) => AdminSearch::whereAnyContains($w, ['name', 'email'], $q))
            ->paginate(self::PER_PAGE, pageName: 'page')->withQueryString();
        if ($to = Pages::outOfRange($pending)) {
            return redirect($to);
        }

        $grandfathered = User::whereIn('role', ['landlord', 'sublessor'])
            ->whereNotNull('approved_without_documents_at')->where('verified', true)
            ->orderBy('name')->orderBy('user_id')->limit(50)->get();

        return view('admin.verifications', [
            'pending' => $pending,
            'grandfathered' => $grandfathered,
            'q' => $q,
            ...AdminQueues::flash($request),
        ]);
    }

    /** POST /admin/users/{id}/approve: the landlord's documents are fine; their rooms become public. */
    public function approve(Request $request, int $id): RedirectResponse
    {
        $user = User::reviewable()->find($id);
        if (! $user) {
            return $this->back('err:That account is not waiting for a check.');
        }
        // Approved on documents now: no longer "approved before document checks" (QA final: the old stamp kept them on
        // that list, and rolling back migration 2026_12_06_100100 would have taken this real approval away).
        $user->forceFill(['verified' => true, 'verification_rejected_at' => null, 'approved_without_documents_at' => null])->save();
        RoomFilters::forgetListed();
        AdminAuditLog::record($request->user(), 'user.approved', 'user', $user->user_id, "Approved the documents of {$user->email}. Their rooms are public.");

        return $this->back("{$user->name} is approved. Their rooms are now public.");
    }

    /** POST /admin/users/{id}/reject: not approved (or approval taken back); their rooms are hidden. Nothing is deleted. */
    public function reject(Request $request, int $id): RedirectResponse
    {
        $user = User::reviewable()->find($id);
        if (! $user) {
            return $this->back('err:That account is not waiting for a check.');
        }
        $user->forceFill(['verified' => false, 'verification_rejected_at' => now(), 'approved_without_documents_at' => null])->save();
        RoomFilters::forgetListed();
        AdminAuditLog::record($request->user(), 'user.rejected', 'user', $user->user_id, "Did not approve the documents of {$user->email}. Their rooms are hidden.");

        return $this->back("{$user->name} was not approved. Their rooms are hidden until they send documents again.");
    }

    private function back(string $msg): RedirectResponse
    {
        return redirect()->to(Pages::backToAny(['admin.verifications', 'admin.dashboard']))->with('msg', $msg);
    }
}
