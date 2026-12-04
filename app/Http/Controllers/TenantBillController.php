<?php

namespace App\Http\Controllers;

use App\Models\TenantBill;
use App\Models\Tenancy;
use App\Notifications\BillDueNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Landlords enter variable utility charges; tenants see their due dates and in-app notices. */
class TenantBillController extends Controller
{
    public const TYPES = ['Water', 'Electricity', 'Gas', 'Internet', 'Other'];

    public function landlordIndex(Request $request): View
    {
        $ownerId = (int) $request->user()->user_id;
        $tenancies = Tenancy::with(['user:user_id,name,email', 'room:room_id,room_name,owner_id'])
            ->where('status', 'Active')
            ->whereHas('room', fn ($q) => $q->where('owner_id', $ownerId))
            ->orderBy('room_id')->orderBy('start_date')->get();

        $bills = TenantBill::with(['tenancy.user:user_id,name,email', 'tenancy.room:room_id,room_name,owner_id'])
            ->whereHas('tenancy.room', fn ($q) => $q->where('owner_id', $ownerId))
            ->orderByRaw("CASE status WHEN 'Pending' THEN 0 ELSE 1 END")
            ->orderBy('due_date')->orderByDesc('bill_id')->paginate(25)->withQueryString();

        $msg = $request->session()->pull('msg');

        return view('landlord.bills', [
            'tenancies' => $tenancies,
            'bills' => $bills,
            'types' => self::TYPES,
            'msg' => $msg && str_starts_with($msg, 'err:') ? substr($msg, 4) : $msg,
            'isErr' => (bool) ($msg && str_starts_with($msg, 'err:')),
        ]);
    }

    public function tenantIndex(Request $request): View
    {
        $user = $request->user();
        $bookings = Tenancy::with(['room:room_id,room_name,owner_id,price,price_type', 'room.owner:user_id,name'])
            ->where('user_id', $user->user_id)->where('status', 'Active')
            ->orderBy('start_date')->orderBy('tenant_id')->get();
        $ids = $bookings->pluck('tenant_id');
        $bills = $ids->isEmpty() ? collect() : TenantBill::with('tenancy.room:room_id,room_name')
            ->whereIn('tenancy_id', $ids)->orderBy('due_date')->orderByDesc('bill_id')->get();
        $rentDue = $bookings->map(function (Tenancy $tenancy) {
            $due = $tenancy->nextRentDue(now('Asia/Manila'));
            if (! $due) return null;
            return (object) [
                'type' => 'Rent',
                'amount' => $tenancy->monthly_rent ?? $tenancy->room?->perPersonRent() ?? $tenancy->room?->price ?? 0,
                'due_date' => $due,
                'room_name' => $tenancy->room?->room_name ?? 'Your room',
            ];
        })->filter()->values();
        $msg = $request->session()->pull('msg');

        return view('tenant.bills', [
            'bookings' => $bookings,
            'bills' => $bills,
            'rentDue' => $rentDue,
            'msg' => $msg && str_starts_with($msg, 'err:') ? substr($msg, 4) : $msg,
            'isErr' => (bool) ($msg && str_starts_with($msg, 'err:')),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenancy_id' => ['required', 'integer'],
            'bill_type' => ['required', 'string', 'in:' . implode(',', self::TYPES)],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        $tenancy = Tenancy::with(['user', 'room'])
            ->where('tenant_id', (int) $data['tenancy_id'])
            ->where('status', 'Active')
            ->whereHas('room', fn ($q) => $q->where('owner_id', $request->user()->user_id))
            ->first();
        if (! $tenancy || ! $tenancy->user) {
            return redirect()->route('landlord.bills')->with('msg', 'err:That active tenancy was not found in your rooms.');
        }

        $bill = TenantBill::create([
            'tenancy_id' => $tenancy->tenant_id,
            'bill_type' => $data['bill_type'],
            'amount' => round((float) $data['amount'], 2),
            'due_date' => $data['due_date'],
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'status' => 'Pending',
        ]);
        $bill->setRelation('tenancy', $tenancy);
        try {
            $tenancy->user->notify(new BillDueNotice($bill));
        } catch (\Throwable $e) {
            report($e); // Keep the charge even if the optional notification channel is unavailable.
        }

        return redirect()->route('landlord.bills')->with('msg', 'Bill recorded and the tenant was notified.');
    }

    public function markPaid(Request $request, TenantBill $bill): RedirectResponse
    {
        abort_unless($bill->tenancy()->whereHas('room', fn ($q) => $q->where('owner_id', $request->user()->user_id))->exists(), 403);
        if ($bill->status !== 'Paid') {
            $bill->forceFill(['status' => 'Paid', 'paid_at' => now()])->save();
        }

        return redirect()->route('landlord.bills')->with('msg', 'Bill marked as paid.');
    }
}
