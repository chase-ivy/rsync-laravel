<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Support\AdminSearch;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Admin: Accounts. Find any non-admin account and suspend it (logged out at once, cannot log in) or restore it.
 * Suspending a landlord also hides their rooms (Room::scopeFromApprovedOwner). Every action is in the activity log.
 * Ported from feature/lease-admin-update (Zhoul09).
 */
class AdminAccountController extends Controller
{
    public const PER_PAGE = 20;

    public function index(Request $request)
    {
        // Case-insensitive on Postgres too, wildcards searched as plain text (AdminSearch).
        $q = AdminSearch::text($request->query('q'));
        $show = in_array($request->query('show'), ['suspended'], true) ? 'suspended' : null;
        $role = in_array($request->query('role'), ['tenant', 'landlord', 'sublessor'], true) ? $request->query('role') : null;

        $accounts = User::query()->where('role', '!=', 'admin')->whereNull('anonymised_at')
            ->when($q !== '', fn ($w) => AdminSearch::whereAnyContains($w, ['name', 'email'], $q))
            ->when($role, fn ($w) => $w->where('role', $role))
            ->when($show, fn ($w) => $w->whereNotNull('account_suspended_at'))
            ->orderByRaw('CASE WHEN account_suspended_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('name')->orderBy('user_id')
            ->paginate(self::PER_PAGE, ['user_id', 'name', 'email', 'role', 'account_suspended_at', 'account_suspension_reason', 'created_at'])
            ->withQueryString();
        if ($to = Pages::outOfRange($accounts)) {
            return redirect($to);
        }

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.accounts', [
            'accounts' => $accounts,
            'q' => $q,
            'role' => $role,
            'show' => $show,
            'suspendedCount' => User::whereNotNull('account_suspended_at')->whereNull('anonymised_at')->count(),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /admin/accounts/{id}/suspend — reason (optional, kept for the admins). */
    public function suspend(Request $request, int $id): RedirectResponse
    {
        $to = Pages::backToAny(['admin.accounts', 'admin.dashboard']);
        $user = User::find($id);
        if (! $user || $user->role === 'admin' || (int) $user->user_id === (int) $request->user()->user_id) {
            return redirect($to)->with('msg', 'err:That account cannot be suspended here.');
        }
        if ($user->account_suspended_at) {
            return redirect($to)->with('msg', 'err:' . $user->email . ' is already suspended.');
        }
        $reason = trim(mb_substr(preg_replace('/[^\P{C}]/u', '', (string) $request->input('reason', '')) ?? '', 0, 500));
        $user->forceFill(['account_suspended_at' => now(), 'account_suspension_reason' => $reason !== '' ? $reason : null, 'remember_token' => null])->save();
        \App\Support\RoomFilters::forgetListed();   // a suspended landlord's rooms leave the public lists at once
        AdminAuditLog::record($request->user(), 'account.suspended', 'user', $user->user_id, "Suspended {$user->email}." . ($reason !== '' ? " Reason: {$reason}" : ''));

        return redirect($to)->with('msg', $user->email . ' is suspended and logged out.');
    }

    /** POST /admin/accounts/{id}/restore */
    public function restore(Request $request, int $id): RedirectResponse
    {
        $to = Pages::backToAny(['admin.accounts', 'admin.dashboard']);
        $user = User::find($id);
        if (! $user || ! $user->account_suspended_at || $user->anonymised_at) {
            return redirect($to)->with('msg', 'err:That account is not suspended.');
        }
        $user->forceFill(['account_suspended_at' => null, 'account_suspension_reason' => null])->save();
        \App\Support\RoomFilters::forgetListed();
        AdminAuditLog::record($request->user(), 'account.restored', 'user', $user->user_id, "Restored {$user->email}.");

        return redirect($to)->with('msg', $user->email . ' can log in again.');
    }
}
