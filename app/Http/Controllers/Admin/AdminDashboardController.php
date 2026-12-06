<?php

namespace App\Http\Controllers\Admin;

use App\Support\Pages;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Replaces the demo admin_dashboard.php with real data:
 * Financial Summary, Verify Users, Verify Payments and Transaction Monitoring.
 */
class AdminDashboardController extends Controller
{
    /** Rows per page in Verify Users. */
    public const PER_PAGE = 25;

    public function index(Request $request)
    {
        $now = Carbon::now();

        // Money only counts once the admin has verified the payment. All-time and this month in one query.
        $sums = Payment::toBase()->where('status', 'Verified')
            ->selectRaw('COALESCE(SUM(amount), 0) AS total, COALESCE(SUM(CASE WHEN "date" BETWEEN ? AND ? THEN amount ELSE 0 END), 0) AS month',
                [$now->copy()->startOfMonth()->toDateString(), $now->copy()->endOfMonth()->toDateString()])
            ->first();
        $totalPayments = (float) $sums->total;
        $monthlyEarnings = (float) $sums->month;

        // Pie chart: verified payments per month of this year.
        $monthly = Payment::monthlyVerifiedTotals();

        // Verify Users (oopPHP::get_pending_users: not a landlord and not yet verified) — admins excluded,
        // and users the admin already rejected are not shown again.
        // New: landlords show up too once they upload a business permit.
        $pendingUsers = User::reviewable()
            ->where('verified', false)
            ->whereNull('verification_rejected_at')
            ->orderBy('created_at')
            ->orderBy('user_id')
            ->simplePaginate(self::PER_PAGE, pageName: 'users_page')->withQueryString()->fragment('users');

        // Verify Payments: everything still Pending first, then the newest verified ones.
        $payments = Payment::with('user:user_id,name,email')
            ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END")
            ->orderByDesc('date')
            ->orderByDesc('payment_id')
            ->limit(20)
            ->get();

        // Transaction Monitoring (oopPHP::get_transactions: newest 12).
        $transactions = Transaction::orderByDesc('date')->orderByDesc('transaction_id')->limit(12)->get();

        // Registered users (one query) and the accounts list with Suspend / Restore.
        $byRole = User::query()->selectRaw('role, COUNT(*) as n')->groupBy('role')->pluck('n', 'role');
        $counts = [
            'total' => (int) $byRole->sum(),
            'tenants' => (int) ($byRole['tenant'] ?? 0),
            'landlords' => (int) (($byRole['landlord'] ?? 0) + ($byRole['sublessor'] ?? 0)),
            'suspended' => User::whereNotNull('account_suspended_at')->count(),
        ];
        $accounts = User::where('role', '!=', 'admin')
            ->orderByRaw('CASE WHEN account_suspended_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('created_at')->orderByDesc('user_id')
            ->simplePaginate(10, ['user_id', 'name', 'email', 'role', 'account_suspended_at', 'account_suspension_reason'], 'accounts_page')
            ->withQueryString()->fragment('accounts');

        if ($to = Pages::outOfRange($pendingUsers, $accounts)) {
            return redirect($to);
        }

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.dashboard', [
            'counts' => $counts,
            'accounts' => $accounts,
            'totalPayments' => $totalPayments,
            'monthlyEarnings' => $monthlyEarnings,
            'monthly' => $monthly,
            'pendingUsers' => $pendingUsers,
            'payments' => $payments,
            'transactions' => $transactions,
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /admin/users/{id}/approve — oopPHP::verify_user (verified = 1). */
    public function approveUser(int $id): RedirectResponse
    {
        $user = $this->reviewable($id);
        if (! $user) {
            return $this->back('err:User not found.');
        }
        $user->forceFill(['verified' => true, 'verification_rejected_at' => null])->save();

        return $this->back("{$user->name} is now verified.");
    }

    /** POST /admin/users/{id}/reject — stays unverified and leaves the list. Nothing is deleted. */
    public function rejectUser(int $id): RedirectResponse
    {
        $user = $this->reviewable($id);
        if (! $user) {
            return $this->back('err:User not found.');
        }
        $user->forceFill(['verified' => false, 'verification_rejected_at' => now()])->save();

        return $this->back("{$user->name} was rejected.");
    }

    /** POST /admin/payments/{id}/verify — oopPHP::verify_payment (status = 'Verified'). */
    public function verifyPayment(int $id): RedirectResponse
    {
        $payment = Payment::find($id);
        if (! $payment) {
            return $this->back('err:Payment not found.');
        }
        if ($payment->status === 'Verified') {
            return $this->back('err:That payment is already verified.');
        }
        $payment->update(['status' => 'Verified']);

        return $this->back('Payment of ₱' . number_format((float) $payment->amount, 2) . ' verified.');
    }

    /** POST /admin/users/{id}/suspend — the person is logged out on their next click and cannot log in. Nothing is deleted. */
    public function suspendAccount(Request $request, int $id): RedirectResponse
    {
        $user = User::where('role', '!=', 'admin')->find($id);
        if (! $user || (int) $user->user_id === (int) $request->user()->user_id) {
            return $this->back('err:That account cannot be suspended from here.');
        }
        $reason = trim((string) $request->input('reason', ''));
        $user->forceFill(['account_suspended_at' => now(), 'account_suspension_reason' => $reason !== '' ? mb_substr($reason, 0, 500) : null])->save();

        return $this->back("{$user->name}'s account was suspended.");
    }

    /** POST /admin/users/{id}/resume — gives access back. */
    public function resumeAccount(int $id): RedirectResponse
    {
        $user = User::where('role', '!=', 'admin')->find($id);
        if (! $user) {
            return $this->back('err:Account not found.');
        }
        $user->forceFill(['account_suspended_at' => null, 'account_suspension_reason' => null])->save();

        return $this->back("{$user->name} can log in again.");
    }

    /** POST /admin/payments/{id}/reject — the tenant sees "Not accepted" (with the reason) and can send it again. */
    public function rejectPayment(Request $request, int $id): RedirectResponse
    {
        $payment = Payment::find($id);
        if (! $payment) {
            return $this->back('err:Payment not found.');
        }
        if ($payment->status !== 'Pending') {
            return $this->back('err:Only a payment that is still waiting can be rejected.');
        }
        $reason = trim((string) $request->input('reason', ''));
        $payment->update(['status' => 'Rejected', 'note' => $reason !== '' ? mb_substr($reason, 0, 200) : null]);

        return $this->back('Payment of ₱' . number_format((float) $payment->amount, 2) . ' was rejected.');
    }

    /** Admins are never in the Verify Users list; landlords only after uploading a business permit. */
    private function reviewable(int $id): ?User
    {
        return User::reviewable()->find($id);
    }

    private function back(string $msg): RedirectResponse
    {
        return redirect()->to(Pages::backTo('admin.dashboard'))->with('msg', $msg);
    }
}
