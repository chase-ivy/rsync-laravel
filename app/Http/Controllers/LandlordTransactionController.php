<?php

namespace App\Http\Controllers;

use App\Models\Tenancy;
use App\Models\Transaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse as SymfonyStreamedResponse;

/** Landlord-owned transaction records, filters, printing and exports. */
class LandlordTransactionController extends Controller
{
    public function index(Request $request): View
    {
        $ownerId = (int) $request->user()->user_id;
        $filters = $this->filters($request);
        $query = $this->query($ownerId, $filters);
        $rows = $query->with(['user:user_id,name,email', 'tenancy.room:room_id,room_name'])
            ->orderByDesc('date')->orderByDesc('transaction_id')->paginate(25)->withQueryString();
        $tenancies = Tenancy::with(['user:user_id,name', 'room:room_id,room_name'])
            ->whereHas('room', fn ($room) => $room->where('owner_id', $ownerId))
            ->where('status', 'Active')->orderByDesc('tenant_id')->get();

        return view('landlord.transactions', [
            'transactions' => $rows,
            'tenancies' => $tenancies,
            'filters' => $filters,
            'totalAmount' => (float) (clone $query)->sum('amount'),
            'pendingCount' => (clone $query)->where('status', 'Pending')->count(),
            'msg' => $request->session()->pull('msg'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'tenancy_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(Transaction::TYPES)],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:today'],
            'status' => ['required', Rule::in(['Pending', 'Completed'])],
        ]);
        if ($v->fails()) return redirect()->route('landlord.transactions')->with('msg', 'err:' . $v->errors()->first());

        $ownerId = (int) $request->user()->user_id;
        $tenancy = Tenancy::with('user')->whereKey((int) $request->input('tenancy_id'))
            ->whereHas('room', fn ($room) => $room->where('owner_id', $ownerId))->first();
        if (! $tenancy) return redirect()->route('landlord.transactions')->with('msg', 'err:Choose a current tenant in one of your rooms.');

        $data = [
            'user_id' => $tenancy->user_id,
            'tenancy_id' => $tenancy->tenant_id,
            'type' => $request->input('type'),
            'amount' => round((float) $request->input('amount'), 2),
            'date' => $request->input('date'),
            'status' => $request->input('status'),
        ];
        for ($try = 0; $try < 3; $try++) {
            try {
                $transaction = Transaction::create(['transaction_id' => Transaction::nextId($data['date'])] + $data);
                return redirect()->route('landlord.transactions')->with('msg', "Transaction {$transaction->transaction_id} recorded.");
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                continue;
            }
        }
        return redirect()->route('landlord.transactions')->with('msg', 'err:Could not save the transaction. Please try again.');
    }

    public function markPaid(Request $request, string $transactionId): RedirectResponse
    {
        $transaction = Transaction::whereKey($transactionId)
            ->whereHas('tenancy.room', fn ($room) => $room->where('owner_id', $request->user()->user_id))->first();
        if (! $transaction) return redirect()->route('landlord.transactions')->with('msg', 'err:Transaction not found for your properties.');
        if ($transaction->status === 'Completed') return redirect()->route('landlord.transactions')->with('msg', 'err:That transaction is already completed.');
        $transaction->update(['status' => 'Completed']);
        return redirect()->route('landlord.transactions')->with('msg', "{$transaction->transaction_id} marked as paid.");
    }

    public function print(Request $request)
    {
        return $this->pdfResponse($request, false);
    }

    public function downloadPdf(Request $request)
    {
        return $this->pdfResponse($request, true);
    }

    private function pdfResponse(Request $request, bool $download)
    {
        $rows = $this->reportRows((int) $request->user()->user_id, $this->filters($request));
        $pdf = Pdf::loadView('landlord.transaction-report', ['transactions' => $rows, 'generatedAt' => now(), 'total' => (float) $rows->sum('amount')])
            ->setPaper('a4', 'landscape');
        $filename = 'rental-transactions-' . now()->format('Ymd') . '.pdf';
        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    public function downloadCsv(Request $request): SymfonyStreamedResponse
    {
        $ownerId = (int) $request->user()->user_id;
        $filters = $this->filters($request);
        return response()->streamDownload(function () use ($ownerId, $filters) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Transaction ID', 'Type', 'Tenant', 'Room', 'Date', 'Amount (PHP)', 'Status']);
            $this->query($ownerId, $filters)->with(['user:user_id,name', 'tenancy.room:room_id,room_name'])
                ->orderBy('transaction_id')->chunk(500, function ($rows) use ($out): void {
                    foreach ($rows as $row) {
                        fputcsv($out, [$row->transaction_id, $row->type, $row->user?->name ?? 'Deleted user', $row->tenancy?->room?->room_name ?? '—', $row->date?->format('Y-m-d'), number_format((float) $row->amount, 2, '.', ''), $row->status]);
                    }
                });
            fclose($out);
        }, 'rental-transactions-' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function reportRows(int $ownerId, array $filters)
    {
        return $this->query($ownerId, $filters)->with(['user:user_id,name', 'tenancy.room:room_id,room_name'])
            ->orderByDesc('date')->orderByDesc('transaction_id')->get();
    }

    private function query(int $ownerId, array $filters): Builder
    {
        $query = Transaction::query()->whereHas('tenancy.room', fn ($room) => $room->where('owner_id', $ownerId));
        if ($filters['status'] !== '') $query->where('status', $filters['status']);
        if ($filters['type'] !== '') $query->where('type', $filters['type']);
        if ($filters['from'] !== '') $query->whereDate('date', '>=', $filters['from']);
        if ($filters['to'] !== '') $query->whereDate('date', '<=', $filters['to']);
        if ($filters['q'] !== '') {
            $search = $filters['q'];
            $query->where(fn ($q) => $q->where('transaction_id', 'like', "%{$search}%")
                ->orWhere('type', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%"))
                ->orWhereHas('tenancy.room', fn ($room) => $room->where('room_name', 'like', "%{$search}%")));
        }
        return $query;
    }

    private function filters(Request $request): array
    {
        $v = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', 'in:Pending,Completed'],
            'type' => ['nullable', Rule::in(Transaction::TYPES)], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $input = $v->fails() ? [] : $v->validated();
        $from = $input['from'] ?? '';
        $to = $input['to'] ?? '';
        if ($from !== '' && $to !== '' && $from > $to) [$from, $to] = [$to, $from];
        return ['q' => trim((string) ($input['q'] ?? '')), 'status' => $input['status'] ?? '', 'type' => $input['type'] ?? '', 'from' => $from, 'to' => $to];
    }
}
