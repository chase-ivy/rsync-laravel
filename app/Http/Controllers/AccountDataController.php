<?php

namespace App\Http\Controllers;

use App\Models\AccountDeletionRequest;
use App\Support\AccountData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Account > Your data (Data Privacy Act): download my data as JSON, and ask for the account to be deleted.
 * A deletion request goes to the admin's to-do list (Admin > Deletion requests); the person can take it back
 * while it waits. What is removed and what is kept is explained on /privacy.
 */
class AccountDataController extends Controller
{
    /** GET /account/my-data.json */
    public function download(Request $request): JsonResponse
    {
        $user = $request->user();
        $name = 'rsync-my-data-' . now('Asia/Manila')->format('Y-m-d') . '.json';

        return response()->json(AccountData::for($user), 200, [
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'Cache-Control' => 'private, no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** POST /account/deletion — confirm (tick) required, reason optional. */
    public function requestDeletion(Request $request): RedirectResponse
    {
        $user = $request->user();
        $back = fn (string $msg) => redirect()->to(route('account', ['tab' => 'data']))->with('msg', $msg)->with('account_tab', 'data');

        if ($user->role === 'admin') {
            return $back('err:Admin accounts are closed by another admin, not here.');
        }
        if (! $request->boolean('confirm')) {
            return $back('err:Please tick the box to confirm you want your account deleted.');
        }
        if (AccountDeletionRequest::pendingFor($user)) {
            return $back('err:You already asked. An admin will handle it soon.');
        }
        $reason = trim(mb_substr(preg_replace('/[^\P{C}\n]/u', '', (string) $request->input('reason', '')) ?? '', 0, 500));
        AccountDeletionRequest::create([
            'user_id' => $user->user_id,
            'reason' => $reason !== '' ? $reason : null,
            'status' => AccountDeletionRequest::PENDING,
            'requested_at' => now(),
        ]);

        return $back('We got your request. An admin will act on it within 15 days. You can cancel it here until then.');
    }

    /** POST /account/deletion/cancel — the person changed their mind before an admin acted. */
    public function cancelDeletion(Request $request): RedirectResponse
    {
        $pending = AccountDeletionRequest::pendingFor($request->user());
        if ($pending) {
            $pending->forceFill(['status' => AccountDeletionRequest::CANCELLED, 'decided_at' => now()])->save();
        }

        return redirect()->to(route('account', ['tab' => 'data']))->with('account_tab', 'data')
            ->with('msg', $pending ? 'Your request was cancelled. Your account stays.' : 'err:There is no request to cancel.');
    }
}
