<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Tenancy;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** Landlord-scoped rent records and exports. Every record is tied to a tenancy, not just a user ID. */
class LandlordFinanceController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $filters = $this->filters($request);
        $query = $this->query((int) $request->user()->user_id, $filters);
        $total = (clone $query)->sum('amount');
        $pendingCount = (clone $query)->where('status', 'Pending')->count();
        $payments = $query->with(['user:user_id,name,email', 'tenancy.room:room_id,room_name'])
            ->orderByDesc('date')->orderByDesc('payment_id')->paginate(25)->withQueryString();

        return view('landlord.finance', [
            'payments' => $payments,
            'filters' => $filters,
            'totalAmount' => (float) $total,
            'pendingCount' => $pendingCount,
            'verifiedAmount' => (float) (clone $this->query((int) $request->user()->user_id, $filters))->where('status', 'Verified')->sum('amount'),
            'msg' => $request->session()->pull('msg'),
        ]);
    }

    public function verify(Request $request, int $paymentId): RedirectResponse
    {
        $payment = $this->ownedPayment($request, $paymentId);
        if (! $payment) return redirect()->route('landlord.finance')->with('msg', 'err:Payment record not found for your properties.');
        if ($payment->status === 'Verified') return redirect()->route('landlord.finance')->with('msg', 'err:That payment is already confirmed.');
        $payment->update(['status' => 'Verified']);

        return redirect()->route('landlord.finance')->with('msg', 'Payment confirmed for ' . ($payment->user?->name ?? 'tenant') . '.');
    }

    public function print(Request $request)
    {
        $rows = $this->reportRows((int) $request->user()->user_id, $this->filters($request));
        return Pdf::loadView('landlord.finance-report', ['payments' => $rows, 'generatedAt' => now(), 'total' => (float) $rows->sum('amount')])
            ->setPaper('a4', 'landscape')->stream('rental-payments-' . now()->format('Ymd') . '.pdf');
    }

    public function downloadPdf(Request $request)
    {
        $rows = $this->reportRows((int) $request->user()->user_id, $this->filters($request));
        return Pdf::loadView('landlord.finance-report', ['payments' => $rows, 'generatedAt' => now(), 'total' => (float) $rows->sum('amount')])
            ->setPaper('a4', 'landscape')->download('rental-payments-' . now()->format('Ymd') . '.pdf');
    }

    public function downloadCsv(Request $request): StreamedResponse
    {
        $ownerId = (int) $request->user()->user_id;
        $filters = $this->filters($request);
        return response()->streamDownload(function () use ($ownerId, $filters) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Payment ID', 'Tenant', 'Room', 'Date', 'Amount (PHP)', 'Status']);
            $this->query($ownerId, $filters)->with(['user:user_id,name', 'tenancy.room:room_id,room_name'])
                ->orderBy('payment_id')->chunkById(500, function ($rows) use ($out) {
                    foreach ($rows as $payment) {
                        fputcsv($out, [$payment->payment_id, $payment->user?->name ?? 'Deleted user', $payment->tenancy?->room?->room_name ?? '—', $payment->date?->format('Y-m-d'), number_format((float) $payment->amount, 2, '.', ''), $payment->status]);
                    }
                }, 'payment_id');
            fclose($out);
        }, 'rental-payments-' . now()->format('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function reportRows(int $ownerId, array $filters)
    {
        return $this->query($ownerId, $filters)->with(['user:user_id,name', 'tenancy.room:room_id,room_name'])
            ->orderByDesc('date')->orderByDesc('payment_id')->get();
    }

    private function query(int $ownerId, array $filters): Builder
    {
        $query = Payment::query()->whereHas('tenancy.room', fn ($room) => $room->where('owner_id', $ownerId));
        if ($filters['status'] !== '') $query->where('status', $filters['status']);
        if ($filters['from'] !== '') $query->whereDate('date', '>=', $filters['from']);
        if ($filters['to'] !== '') $query->whereDate('date', '<=', $filters['to']);
        if ($filters['q'] !== '') {
            $search = $filters['q'];
            $query->where(fn ($q) => $q->whereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                ->orWhereHas('tenancy.room', fn ($room) => $room->where('room_name', 'like', "%{$search}%")));
        }
        return $query;
    }

    private function filters(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:Pending,Verified'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $input = $validator->fails() ? [] : $validator->validated();
        $from = $input['from'] ?? '';
        $to = $input['to'] ?? '';
        if ($from !== '' && $to !== '' && $from > $to) [$from, $to] = [$to, $from];
        return ['q' => trim((string) ($input['q'] ?? '')), 'status' => $input['status'] ?? '', 'from' => $from, 'to' => $to];
    }

    private function ownedPayment(Request $request, int $paymentId): ?Payment
    {
        return Payment::with('user')->whereKey($paymentId)
            ->whereHas('tenancy.room', fn ($room) => $room->where('owner_id', $request->user()->user_id))
            ->first();
    }
}
