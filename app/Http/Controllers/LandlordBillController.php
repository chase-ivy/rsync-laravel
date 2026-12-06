<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Tenancy;
use App\Notifications\BillNotice;
use App\Support\BillNotifier;
use App\Support\BillReminders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The landlord's Bills page: bills of their own tenants only. Add a water / electricity / internet / other bill
 * (the tenant is told at once), confirm that a bill was paid (the tenant is told), remove a mistaken bill.
 * Rent bills are made by the daily job from each contract (App\Support\BillReminders).
 * (Ported from the billsNotification branch by R3im0n; the page uses the shared top bar.)
 */
class LandlordBillController extends Controller
{
    /** Paid bills shown under "Paid recently". */
    public const PAID_SHOWN = 10;

    public function index(Request $request)
    {
        $me = $request->user();
        $today = Carbon::parse(now('Asia/Manila')->toDateString());
        $with = ['tenancy.user:user_id,name', 'tenancy.room:room_id,room_name'];

        $open = Bill::ownedBy($me->user_id)->with($with)
            ->whereIn('status', [Bill::UNPAID, Bill::REPORTED])
            ->orderBy('due_date')->orderBy('bill_id')
            ->get();
        $unpaid = $open->where('status', Bill::UNPAID);

        $paid = Bill::ownedBy($me->user_id)->with($with)
            ->where('status', Bill::PAID)
            ->orderByDesc('paid_at')->orderByDesc('bill_id')
            ->limit(self::PAID_SHOWN)
            ->get();

        $tenancies = Tenancy::with(['user:user_id,name', 'room:room_id,room_name'])
            ->where('status', 'Active')
            ->whereHas('room', fn ($q) => $q->where('owner_id', $me->user_id))
            ->orderBy('room_id')->orderBy('tenant_id')
            ->get();

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');
        BillReminders::runOncePerDay();   // after the page is sent; see docs/BILLS.md

        return view('landlord.bills', [
            'today' => $today,
            'reported' => $open->where('status', Bill::REPORTED)->values(),
            'overdue' => $unpaid->filter(fn (Bill $b) => $b->daysLeft($today) < 0)->values(),
            'upcoming' => $unpaid->filter(fn (Bill $b) => $b->daysLeft($today) >= 0)->values(),
            'paid' => $paid,
            'tenancies' => $tenancies,
            'types' => array_intersect_key(Bill::TYPES, array_flip(Bill::UTILITY_TYPES)),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /landlord/bills — send a bill to one of my current tenants. */
    public function store(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'tenancy_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(Bill::UTILITY_TYPES)],
            'label' => [Rule::requiredIf(fn () => $request->input('type') === 'other'), 'nullable', 'string', 'max:60'],
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],   // pesos
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:' . now()->addYear()->toDateString()],
        ], [
            'label.required' => 'Please say what the bill is for.',
            'label.string' => 'Please write the note as plain text.',
            'label.max' => 'Please keep the note to 60 characters or fewer.',
            'due_date.after_or_equal' => 'The due date cannot be in the past.',
            'due_date.before_or_equal' => 'The due date is too far away. Pick a date within a year.',
            'due_date.required' => 'Please pick the due date.',
            'due_date.date_format' => 'Please pick a real due date.',
            'amount.required' => 'Please enter the amount.',
            'amount.numeric' => 'Please enter the amount as a number, for example 350.',
            'amount.min' => 'The amount must be at least ₱1.',
            'amount.max' => 'The amount is too large.',
            'type.in' => 'Please choose what the bill is for.',
            'type.required' => 'Please choose what the bill is for.',
            'tenancy_id.required' => 'Please pick one of your current tenants.',
            'tenancy_id.integer' => 'Please pick one of your current tenants.',
        ]);
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first())->withInput();
        }

        $tenancy = Tenancy::where('status', 'Active')
            ->whereHas('room', fn ($q) => $q->where('owner_id', $request->user()->user_id))
            ->find((int) $request->input('tenancy_id'));
        if (! $tenancy) {
            return $this->back('err:Please pick one of your current tenants.')->withInput();
        }

        $bill = Bill::create([
            'tenancy_id' => $tenancy->tenant_id,
            'type' => $request->input('type'),
            'label' => trim((string) $request->input('label', '')) ?: null,
            'amount' => round((float) $request->input('amount'), 2),
            'due_date' => $request->input('due_date'),
            'status' => Bill::UNPAID,
        ]);

        // The tenant is told about the new bill right now. If its due date is already close, that counts as
        // the current reminder, so the daily job doesn't repeat it the next morning.
        $stage = Bill::stageFor($bill->daysLeft(Carbon::parse(now('Asia/Manila')->toDateString())), BillReminders::remindDays());
        if ($stage !== null) {
            $bill->markReminded($stage);
        }
        $tenant = $tenancy->user()->first();
        if ($tenant) {
            BillNotifier::fromRequest($tenant, BillNotice::forBill($bill, BillNotice::NEW, 'tenant'));
        }

        return $this->back('Bill sent. ' . ($tenant?->name ?? 'The tenant') . ' was notified.');
    }

    /** POST /landlord/bills/{id}/paid — "Mark as paid" (also confirms a payment the tenant reported). */
    public function markPaid(Request $request, int $id): RedirectResponse
    {
        $bill = $this->own($request, $id);
        if (! $bill) {
            return $this->back('err:Bill not found.');
        }
        if ($bill->status === Bill::PAID) {
            return $this->back('err:That bill is already marked as paid.');
        }
        $bill->update(['status' => Bill::PAID, 'paid_at' => now()]);

        $tenant = $bill->tenancy?->user()->first();
        if ($tenant) {
            BillNotifier::fromRequest($tenant, BillNotice::forBill($bill, BillNotice::PAID, 'tenant'));
        }

        return $this->back($bill->title() . ' marked as paid.');
    }

    /** POST /landlord/bills/{id}/delete — remove a bill added by mistake (not paid ones, not rent). */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $bill = $this->own($request, $id);
        if (! $bill) {
            return $this->back('err:Bill not found.');
        }
        if ($bill->type === 'rent') {
            return $this->back('err:Rent bills come from the contract. Mark it as paid instead.');
        }
        if ($bill->status === Bill::PAID) {
            return $this->back('err:A paid bill stays on record.');
        }
        $bill->delete();

        return $this->back('Bill removed.');
    }

    /** The bill, only when it belongs to one of this landlord's rooms. */
    private function own(Request $request, int $id): ?Bill
    {
        return Bill::ownedBy($request->user()->user_id)->with('tenancy.room.owner', 'tenancy.user')->find($id);
    }

    private function back(string $msg): RedirectResponse
    {
        return redirect()->route('landlord.bills')->with('msg', $msg);
    }
}
