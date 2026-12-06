<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Tenancy;
use App\Models\Transaction;
use App\Support\AdminSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The landlord's Money pages (ported from feature/lease-admin-update, Zhoul09: LandlordFinanceController and
 * LandlordTransactionController, merged into one):
 * - Tenant payments (/landlord/finance): payments tenants recorded, with Confirm.
 * - Transactions (/landlord/transactions): records the landlord keeps (rent, deposit, fees), with Mark as paid.
 * Both: filters, CSV download and a page to print or save as PDF (the browser's print window; the PDF file only
 * when barryvdh/laravel-dompdf is installed, like the admin report — no new package is required).
 * Every record is tied to a contract (tenancy_id) in a room the landlord owns; older records without that link
 * are never shown here. Bills (rent and utility bills with reminders) stay on the Bills page.
 */
class LandlordFinanceController extends Controller
{
    public const PER_PAGE = 25;

    public const REPORT_MAX = 2000;

    /** GET /landlord/finance */
    public function payments(Request $request)
    {
        $me = (int) $request->user()->user_id;
        $filters = $this->filters($request, 'payments');
        $query = fn () => $this->paymentQuery($me, $filters);
        $rows = $query()->with(['user:user_id,name,email', 'tenancy.room:room_id,room_name'])
            ->orderByRaw("CASE status WHEN 'Pending' THEN 0 ELSE 1 END")
            ->orderByDesc('date')->orderByDesc('payment_id')->paginate(self::PER_PAGE)->withQueryString();

        return view('landlord.finance', [
            'tab' => 'payments',
            'rows' => $rows,
            'filters' => $filters,
            'tiles' => [
                ['Waiting for you', (string) $query()->where('status', 'Pending')->count()],
                ['Confirmed', $this->peso((float) $query()->where('status', 'Verified')->sum('amount'))],
                // UI review 6: no "All shown" total (it led nowhere).
            ],
            'tenancies' => collect(),
            ...$this->flash($request),
        ]);
    }

    /** POST /landlord/payments/{payment}/verify — confirm a payment a tenant of mine recorded. */
    public function verify(Request $request, int $payment): RedirectResponse
    {
        $row = Payment::with('user:user_id,name')->whereKey($payment)
            ->whereHas('tenancy.room', fn ($q) => $q->where('owner_id', $request->user()->user_id))->first();
        $back = redirect()->to(\App\Support\Pages::backTo('landlord.finance'));
        if (! $row) {
            return $back->with('msg', 'err:That payment was not found in your rooms.');
        }
        if ($row->status === 'Verified') {
            return $back->with('msg', 'err:That payment is already confirmed.');
        }
        $row->forceFill(['status' => 'Verified'])->save();

        return $back->with('msg', 'Payment of ' . $this->peso((float) $row->amount) . ' from ' . ($row->user?->name ?? 'the tenant') . ' is confirmed.');
    }

    /** GET /landlord/transactions */
    public function transactions(Request $request)
    {
        $me = (int) $request->user()->user_id;
        $filters = $this->filters($request, 'transactions');
        $query = fn () => $this->transactionQuery($me, $filters);
        $rows = $query()->with(['user:user_id,name,email', 'tenancy.room:room_id,room_name'])
            ->orderByRaw("CASE status WHEN 'Pending' THEN 0 ELSE 1 END")
            ->orderByDesc('date')->orderByDesc('transaction_id')->paginate(self::PER_PAGE)->withQueryString();

        return view('landlord.finance', [
            'tab' => 'transactions',
            'rows' => $rows,
            'filters' => $filters,
            'tiles' => [
                ['Waiting', (string) $query()->where('status', 'Pending')->count()],
                ['Paid', $this->peso((float) $query()->where('status', 'Completed')->sum('amount'))],
            ],
            // "Record a transaction": only my current tenants.
            'tenancies' => Tenancy::with(['user:user_id,name', 'room:room_id,room_name'])
                ->whereHas('room', fn ($q) => $q->where('owner_id', $me))
                ->where('status', 'Active')->orderBy('room_id')->orderBy('tenant_id')->get(),
            ...$this->flash($request),
        ]);
    }

    /** POST /landlord/transactions */
    public function store(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'tenancy_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(Transaction::TYPES)],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:today'],
            'status' => ['required', Rule::in(['Pending', 'Completed'])],
        ], [
            'tenancy_id.required' => 'Please choose the tenant.',
            'type.in' => 'Please choose a type from the list.',
            'amount.required' => 'Please enter the amount.',
            'amount.min' => 'The amount must be at least ₱1.',
            'amount.max' => 'The amount looks too high. Please check it.',
            'date.date_format' => 'Please enter a valid date.',
            'date.before_or_equal' => 'The date cannot be in the future.',
            'status.in' => 'Please choose Pending or Completed.',
        ]);
        $back = redirect()->route('landlord.transactions');
        if ($v->fails()) {
            return $back->with('msg', 'err:' . $v->errors()->first())->withInput();
        }

        $tenancy = Tenancy::whereKey((int) $request->input('tenancy_id'))->where('status', 'Active')
            ->whereHas('room', fn ($q) => $q->where('owner_id', $request->user()->user_id))->first();
        if (! $tenancy) {
            return $back->with('msg', 'err:Please choose a current tenant in one of your rooms.')->withInput();
        }

        $data = [
            'user_id' => $tenancy->user_id,
            'tenancy_id' => $tenancy->tenant_id,
            'type' => $request->input('type'),
            'amount' => round((float) $request->input('amount'), 2),
            'date' => $request->input('date'),
            'status' => $request->input('status'),
        ];
        // The ID is the next number of that month (Transaction::nextId); two saves at once may pick the same one.
        for ($try = 0; $try < 3; $try++) {
            try {
                $row = Transaction::create(['transaction_id' => Transaction::nextId($data['date'])] + $data);

                return $back->with('msg', "Transaction {$row->transaction_id} was saved.");
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                continue;
            }
        }

        return $back->with('msg', 'err:The transaction could not be saved. Please try again.')->withInput();
    }

    /** POST /landlord/transactions/{transaction}/paid */
    public function markPaid(Request $request, string $transaction): RedirectResponse
    {
        $row = Transaction::whereKey($transaction)
            ->whereHas('tenancy.room', fn ($q) => $q->where('owner_id', $request->user()->user_id))->first();
        $back = redirect()->to(\App\Support\Pages::backTo('landlord.transactions'));
        if (! $row) {
            return $back->with('msg', 'err:That transaction was not found in your rooms.');
        }
        if ($row->status === 'Completed') {
            return $back->with('msg', 'err:That transaction is already paid.');
        }
        $row->forceFill(['status' => 'Completed'])->save();

        return $back->with('msg', "{$row->transaction_id} is marked as paid.");
    }

    /** GET /landlord/{finance|transactions}/export.csv */
    public function csv(Request $request, string $tab): StreamedResponse
    {
        $me = (int) $request->user()->user_id;
        $filters = $this->filters($request, $tab);
        $isPay = $tab === 'payments';
        $query = $isPay ? $this->paymentQuery($me, $filters) : $this->transactionQuery($me, $filters);
        $key = $isPay ? 'payment_id' : 'transaction_id';
        $cell = fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $v : $v;   // no spreadsheet formulas

        return response()->streamDownload(function () use ($query, $key, $isPay, $cell) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");   // UTF-8 mark: Excel then shows ₱, ñ and é correctly (QA D7)
            fputcsv($out, $isPay ? ['Payment ID', 'Tenant', 'Room', 'Date', 'Amount (PHP)', 'Status'] : ['Transaction ID', 'Type', 'Tenant', 'Room', 'Date', 'Amount (PHP)', 'Status']);
            $query->with(['user:user_id,name', 'tenancy.room:room_id,room_name'])->chunkById(500, function ($rows) use ($out, $isPay, $cell) {
                foreach ($rows as $r) {
                    $common = [$cell($r->user?->name ?? 'Former user'), $cell($r->tenancy?->room?->room_name ?? ''), $r->date?->format('Y-m-d'), number_format((float) $r->amount, 2, '.', ''), $r->status];
                    fputcsv($out, $isPay ? [$r->payment_id, ...$common] : [$r->transaction_id, $cell($r->type), ...$common]);
                }
            }, $key);
            fclose($out);
        }, 'rsync-' . ($isPay ? 'payments' : 'transactions') . '-' . now('Asia/Manila')->format('Y-m-d') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** GET /landlord/{finance|transactions}/report — a page to print or save as PDF. */
    public function report(Request $request, string $tab)
    {
        $me = (int) $request->user()->user_id;
        $filters = $this->filters($request, $tab);
        $isPay = $tab === 'payments';
        $rows = ($isPay ? $this->paymentQuery($me, $filters) : $this->transactionQuery($me, $filters))
            ->with(['user:user_id,name', 'tenancy.room:room_id,room_name'])
            ->orderByDesc('date')->limit(self::REPORT_MAX + 1)->get();

        return response()->view('landlord.finance-report', [
            'tab' => $tab,
            'rows' => $rows->take(self::REPORT_MAX),
            'cut' => $rows->count() > self::REPORT_MAX,
            'filters' => $filters,
            'total' => (float) $rows->take(self::REPORT_MAX)->sum(fn ($r) => (float) $r->amount),
            'generatedAt' => now('Asia/Manila'),
            'landlord' => $request->user(),
        ])->header('Cache-Control', 'private, no-store');
    }

    // ---------------------------------------------------------------- helpers

    private function paymentQuery(int $ownerId, array $f): Builder
    {
        return Payment::query()->whereHas('tenancy.room', fn ($q) => $q->where('owner_id', $ownerId))
            ->when($f['status'] !== '', fn ($q) => $q->where('status', $f['status']))
            ->when($f['from'] !== '', fn ($q) => $q->whereDate('date', '>=', $f['from']))
            ->when($f['to'] !== '', fn ($q) => $q->whereDate('date', '<=', $f['to']))
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('user', fn ($u) => AdminSearch::whereAnyContains($u, ['name'], $f['q']))
                ->orWhereHas('tenancy.room', fn ($r) => AdminSearch::whereAnyContains($r, ['room_name'], $f['q']))));
    }

    private function transactionQuery(int $ownerId, array $f): Builder
    {
        return Transaction::query()->whereHas('tenancy.room', fn ($q) => $q->where('owner_id', $ownerId))
            ->when($f['status'] !== '', fn ($q) => $q->where('status', $f['status']))
            ->when($f['type'] !== '', fn ($q) => $q->where('type', $f['type']))
            ->when($f['from'] !== '', fn ($q) => $q->whereDate('date', '>=', $f['from']))
            ->when($f['to'] !== '', fn ($q) => $q->whereDate('date', '<=', $f['to']))
            ->when($f['q'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('user', fn ($u) => AdminSearch::whereAnyContains($u, ['name'], $f['q']))
                ->orWhereHas('tenancy.room', fn ($r) => AdminSearch::whereAnyContains($r, ['room_name'], $f['q']))
                ->orWhere(fn ($t) => AdminSearch::whereAnyContains($t, ['transaction_id'], $f['q']))));
    }

    /** Search, status, type (transactions), from/to dates. Anything unknown is dropped. */
    private function filters(Request $request, string $tab): array
    {
        $statuses = $tab === 'payments' ? ['Pending', 'Verified'] : ['Pending', 'Completed'];
        $v = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($statuses)],
            'type' => ['nullable', Rule::in(Transaction::TYPES)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $in = $v->fails() ? array_intersect_key($v->valid(), array_flip(['q', 'status', 'type', 'from', 'to'])) : $v->validated();
        $from = (string) ($in['from'] ?? '');
        $to = (string) ($in['to'] ?? '');
        if ($from !== '' && $to !== '' && $from > $to) {
            [$from, $to] = [$to, $from];
        }
        // Case-insensitive on Postgres too; % and _ are searched as plain text (AdminSearch).
        $q = AdminSearch::text($in['q'] ?? '');

        return ['q' => $q, 'status' => (string) ($in['status'] ?? ''), 'type' => $tab === 'payments' ? '' : (string) ($in['type'] ?? ''), 'from' => $from, 'to' => $to];
    }

    private function peso(float $v): string
    {
        return '₱' . number_format($v, fmod($v, 1.0) === 0.0 ? 0 : 2);
    }

    private function flash(Request $request): array
    {
        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return ['msg' => $isErr ? substr($msg, 4) : $msg, 'isErr' => (bool) $isErr];
    }
}
