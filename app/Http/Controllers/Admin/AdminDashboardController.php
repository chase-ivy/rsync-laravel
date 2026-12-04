<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\MessageReport;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** Platform operations only: health, landlord verification, account safety, moderation and audit. */
class AdminDashboardController extends Controller
{
    public const PER_PAGE = 15;

    public function index(Request $request): View
    {
        $userSearch = trim(mb_substr((string) $request->query('user_q', ''), 0, 100));
        $pendingQuery = User::reviewable()
            ->where('verified', false)
            ->whereNull('verification_rejected_at');
        if ($userSearch !== '') {
            $pendingQuery->where(fn ($q) => $q->where('name', 'like', '%' . $userSearch . '%')
                ->orWhere('email', 'like', '%' . $userSearch . '%'));
        }
        $pendingUsers = $pendingQuery->orderBy('created_at')->orderBy('user_id')
            ->paginate(self::PER_PAGE, pageName: 'owners_page')->withQueryString()->fragment('landlord-review');

        $accountSearch = trim(mb_substr((string) $request->query('account_q', ''), 0, 100));
        $accountsQuery = User::query()->where('role', '!=', 'admin');
        if ($accountSearch !== '') {
            $accountsQuery->where(fn ($q) => $q->where('name', 'like', '%' . $accountSearch . '%')
                ->orWhere('email', 'like', '%' . $accountSearch . '%'));
        }
        $accounts = $accountsQuery->orderByRaw('CASE WHEN account_suspended_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('name')->orderBy('user_id')
            ->paginate(self::PER_PAGE, pageName: 'accounts_page')->withQueryString()->fragment('accounts');

        try {
            DB::select('select 1');
            $databaseHealth = ['ok', 'Connected'];
        } catch (\Throwable $e) {
            report($e);
            $databaseHealth = ['error', 'Connection check failed'];
        }
        $storageHealth = is_writable(storage_path('app')) ? ['ok', 'Writable'] : ['error', 'Not writable'];
        $mailer = (string) config('mail.default', 'not set');
        $mailHealth = in_array($mailer, ['log', 'array', ''], true)
            ? ['warning', strtoupper($mailer ?: 'NOT SET') . ' driver (delivery not verified)']
            : ['ok', strtoupper($mailer) . ' configured (delivery not tested)'];

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.dashboard', [
            'pendingUsers' => $pendingUsers,
            'accounts' => $accounts,
            'userSearch' => $userSearch,
            'accountSearch' => $accountSearch,
            'health' => [
                ['name' => 'Application', 'state' => 'ok', 'detail' => config('app.env') . ' · PHP ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION],
                ['name' => 'Database', 'state' => $databaseHealth[0], 'detail' => $databaseHealth[1]],
                ['name' => 'File storage', 'state' => $storageHealth[0], 'detail' => $storageHealth[1]],
                ['name' => 'Email', 'state' => $mailHealth[0], 'detail' => $mailHealth[1]],
            ],
            'moderationCount' => MessageReport::count(),
            'auditLogs' => AdminAuditLog::with('admin:user_id,name')->latest('created_at')->latest('id')->limit(12)->get(),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    public function approveUser(Request $request, int $id): RedirectResponse
    {
        $user = $this->reviewable($id);
        if (! $user) return $this->back('err:Landlord account not found or not eligible for review.');
        $user->forceFill(['verified' => true, 'verification_rejected_at' => null])->save();
        AdminAuditLog::record($request->user(), 'landlord.approved', 'user', $user->user_id, "Approved landlord verification for {$user->name}.");

        return $this->back("{$user->name}'s landlord verification was approved.");
    }

    public function rejectUser(Request $request, int $id): RedirectResponse
    {
        $user = $this->reviewable($id);
        if (! $user) return $this->back('err:Landlord account not found or not eligible for review.');
        $user->forceFill(['verified' => false, 'verification_rejected_at' => now()])->save();
        AdminAuditLog::record($request->user(), 'landlord.rejected', 'user', $user->user_id, "Rejected landlord verification for {$user->name}.");

        return $this->back("{$user->name}'s landlord verification was rejected. The account was not deleted.");
    }

    public function suspendAccount(Request $request, int $id): RedirectResponse
    {
        $validator = Validator::make($request->all(), ['reason' => ['nullable', 'string', 'max:500']]);
        if ($validator->fails()) return back()->withErrors($validator)->withInput();
        $user = User::where('role', '!=', 'admin')->find($id);
        if (! $user || (int) $user->user_id === (int) $request->user()->user_id) return $this->back('err:That account cannot be suspended from this action.');
        $reason = trim((string) $request->input('reason'));
        $user->forceFill(['account_suspended_at' => now(), 'account_suspension_reason' => $reason !== '' ? $reason : null])->save();
        AdminAuditLog::record($request->user(), 'account.suspended', 'user', $user->user_id, "Suspended account {$user->email}." . ($reason !== '' ? " Reason: {$reason}" : ''));

        return $this->back("{$user->name}'s account was suspended.");
    }

    public function resumeAccount(Request $request, int $id): RedirectResponse
    {
        $user = User::where('role', '!=', 'admin')->find($id);
        if (! $user) return $this->back('err:Account not found.');
        $user->forceFill(['account_suspended_at' => null, 'account_suspension_reason' => null])->save();
        AdminAuditLog::record($request->user(), 'account.reactivated', 'user', $user->user_id, "Reactivated account {$user->email}.");

        return $this->back("{$user->name}'s account was reactivated.");
    }

    private function reviewable(int $id): ?User
    {
        return User::reviewable()->where('verified', false)->whereNull('verification_rejected_at')->find($id);
    }

    private function back(string $message): RedirectResponse
    {
        return redirect()->route('admin.dashboard')->with('msg', $message);
    }
}
