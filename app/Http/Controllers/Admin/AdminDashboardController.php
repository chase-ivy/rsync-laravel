<?php

namespace App\Http\Controllers\Admin;

use App\Support\Pages;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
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
        $userSearch = trim(mb_substr((string) $request->query('user_q', ''), 0, 100));
        $userRole = in_array($request->query('user_role'), ['tenant', 'landlord', 'sublessor'], true)
            ? $request->query('user_role')
            : '';

        $pendingQuery = User::reviewable()
            ->where('verified', false)
            ->whereNull('verification_rejected_at');

        if ($userRole !== '') {
            $pendingQuery->where('role', $userRole);
        }
        if ($userSearch !== '') {
            $pendingQuery->where(fn ($query) => $query
                ->where('name', 'like', '%' . $userSearch . '%')
                ->orWhere('email', 'like', '%' . $userSearch . '%'));
        }

        $pendingUsers = $pendingQuery->orderBy('created_at')->orderBy('user_id')
            ->simplePaginate(self::PER_PAGE, pageName: 'users_page')->withQueryString()->fragment('users');

        // Verify Payments: searchable by tenant and filterable by review status.
        $paymentSearch = trim(mb_substr((string) $request->query('payment_q', ''), 0, 100));
        $paymentStatus = in_array($request->query('payment_status'), ['Pending', 'Verified'], true)
            ? $request->query('payment_status')
            : '';
        $paymentQuery = Payment::with('user:user_id,name,email');
        if ($paymentStatus !== '') {
            $paymentQuery->where('status', $paymentStatus);
        }
        if ($paymentSearch !== '') {
            $paymentQuery->whereHas('user', fn ($query) => $query
                ->where('name', 'like', '%' . $paymentSearch . '%')
                ->orWhere('email', 'like', '%' . $paymentSearch . '%'));
        }
        $payments = $paymentQuery
            ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END")
            ->orderByDesc('date')->orderByDesc('payment_id')
            ->paginate(20, pageName: 'payments_page')->withQueryString()->fragment('payments');

        // Transaction Monitoring: filters apply to the full history; the dashboard shows a paginated slice.
        $transactionFilters = $this->transactionFilters($request);
        $transactions = $this->transactionQuery($transactionFilters)
            ->paginate(12, pageName: 'transactions_page')->withQueryString()->fragment('transactions');

        if ($to = Pages::outOfRange($pendingUsers)) {
            return redirect($to);
        }

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.dashboard', [
            'totalPayments' => $totalPayments,
            'monthlyEarnings' => $monthlyEarnings,
            'monthly' => $monthly,
            'pendingUsers' => $pendingUsers,
            'userSearch' => $userSearch,
            'userRole' => $userRole,
            'payments' => $payments,
            'paymentSearch' => $paymentSearch,
            'paymentStatus' => $paymentStatus,
            'transactions' => $transactions,
            'transactionFilters' => $transactionFilters,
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

    /** Download a PDF report of all matching transactions, newest first. */
    public function exportTransactionsPdf(Request $request)
    {
        $transactions = $this->transactionQuery($this->transactionFilters($request))
            ->orderByDesc('date')->orderByDesc('transaction_id')->get();

        return Pdf::loadView('admin.transaction-report', [
            'transactions' => $transactions,
            'generatedAt' => now(),
            'total' => (float) $transactions->sum(fn ($transaction) => (float) $transaction->amount),
        ])->setPaper('a4', 'landscape')->download('transaction-monitoring-' . now()->format('Ymd') . '.pdf');
    }

    /** Open the matching filtered PDF report in the browser so it can be printed directly. */
    public function printTransactionsPdf(Request $request)
    {
        $transactions = $this->transactionQuery($this->transactionFilters($request))
            ->orderByDesc('date')->orderByDesc('transaction_id')->get();

        return Pdf::loadView('admin.transaction-report', [
            'transactions' => $transactions,
            'generatedAt' => now(),
            'total' => (float) $transactions->sum(fn ($transaction) => (float) $transaction->amount),
        ])->setPaper('a4', 'landscape')->stream('transaction-monitoring-' . now()->format('Ymd') . '.pdf');
    }

    /** Download all matching transaction rows as a spreadsheet-friendly CSV. */
    public function exportTransactionsCsv(Request $request): StreamedResponse
    {
        $filename = 'transaction-monitoring-' . now()->format('Ymd') . '.csv';
        $filters = $this->transactionFilters($request);

        return response()->streamDownload(function () use ($filters) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Transaction ID', 'Type', 'Date', 'Amount (PHP)', 'Status', 'User ID']);
            $this->transactionQuery($filters)->orderByDesc('date')->orderByDesc('transaction_id')->chunk(500, function ($rows) use ($output) {
                foreach ($rows as $transaction) {
                    fputcsv($output, [
                        $transaction->transaction_id,
                        $transaction->type,
                        $transaction->date?->format('Y-m-d'),
                        number_format((float) $transaction->amount, 2, '.', ''),
                        $transaction->status,
                        $transaction->user_id,
                    ]);
                }
            });
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Normalize the Transaction Monitoring filters used by the page, PDF, print, and CSV. */
    private function transactionFilters(Request $request): array
    {
        $from = trim((string) $request->query('transaction_from', ''));
        $to = trim((string) $request->query('transaction_to', ''));
        $from = Carbon::hasFormat($from, 'Y-m-d') ? $from : '';
        $to = Carbon::hasFormat($to, 'Y-m-d') ? $to : '';
        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [
            'transaction_q' => trim(mb_substr((string) $request->query('transaction_q', ''), 0, 100)),
            'transaction_status' => in_array($request->query('transaction_status'), ['Pending', 'Completed'], true)
                ? $request->query('transaction_status')
                : '',
            'transaction_from' => $from,
            'transaction_to' => $to,
        ];
    }

    /** @param array{transaction_q:string,transaction_status:string,transaction_from:string,transaction_to:string} $filters */
    private function transactionQuery(array $filters): Builder
    {
        $query = Transaction::query();
        if ($filters['transaction_q'] !== '') {
            $search = $filters['transaction_q'];
            $query->where(fn ($q) => $q->where('transaction_id', 'like', '%' . $search . '%')
                ->orWhere('type', 'like', '%' . $search . '%'));
        }
        if ($filters['transaction_status'] !== '') {
            $query->where('status', $filters['transaction_status']);
        }
        if ($filters['transaction_from'] !== '') {
            $query->whereDate('date', '>=', $filters['transaction_from']);
        }
        if ($filters['transaction_to'] !== '') {
            $query->whereDate('date', '<=', $filters['transaction_to']);
        }

        return $query;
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
