<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * New tenant features (not in the old app): ask for maintenance and report a payment.
 * Both start as "Pending"; the admin (and, for maintenance, the landlord) sees them.
 * Only tenants who are currently renting a room can use them.
 */
class TenantRequestController extends Controller
{
    /** POST /tenant/maintenance */
    public function storeMaintenance(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'room_id' => ['required', 'integer'],
            'description' => ['required', 'string', 'max:1000'],
        ], [
            'description.required' => 'Please describe the problem.',
        ]);
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first(), 'tenant.repairs')->withInput();
        }

        // The room must be one the tenant is renting right now.
        if (! $this->rentsRoom($request, (int) $request->input('room_id'))) {
            return $this->back('err:You can only request maintenance for a room you are renting.', 'tenant.repairs')->withInput();
        }

        // submitted_at in the app's time zone: the column default (the database's CURRENT_TIMESTAMP) is UTC,
        // which showed new requests 8 hours early ("Sent today, 2:09 AM") and put them out of order.
        $req = (new MaintenanceRequest())->forceFill([
            'tenant_id' => $request->user()->user_id,
            'room_id' => (int) $request->input('room_id'),
            'description' => trim($request->input('description')),
            'status' => 'Pending',
            'submitted_at' => now(),
        ]);
        $req->save();
        \App\Support\RepairNotifier::created($req, $request->user());   // never throws

        return $this->back('Maintenance request sent. Your landlord will be notified.', 'tenant.repairs');
    }

    /** POST /tenant/payments */
    public function storePayment(Request $request): RedirectResponse
    {
        if (! Tenancy::where('user_id', $request->user()->user_id)->where('status', 'Active')->exists()) {
            return $this->back('err:You can only submit payments while you are renting a room.', 'tenant.payments');
        }

        $v = Validator::make($request->all(), [
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:today'],
            'method' => ['required', 'in:' . implode(',', array_keys(Payment::METHODS))],
            'reference' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9 \-_.#]+$/'],
        ], [
            'amount.required' => 'Please enter the amount you paid.',
            'amount.numeric' => 'The amount must be a number, for example 3500.',
            'amount.min' => 'The amount must be at least ₱1.',
            'amount.max' => 'That amount is too large. Please check it.',
            'date.required' => 'Please choose the date you paid.',
            'date.before_or_equal' => 'The payment date cannot be in the future.',
            'method.required' => 'Please choose how you paid.',
            'method.in' => 'Please choose one of the payment methods.',
            'reference.regex' => 'The reference number can only have letters, numbers, spaces and - _ . #',
        ]);
        $v->after(function ($validator) use ($request) {
            $method = Payment::METHODS[$request->input('method')] ?? null;
            if ($method && $method['needs_reference'] && trim((string) $request->input('reference')) === '') {
                $validator->errors()->add('reference', "Please enter the {$method['label']} reference number so the RSYNC team can find the payment.");
            }
        });
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first(), 'tenant.payments')->withInput();
        }

        // The same payment sent twice (double click, refresh) is refused. A rejected one may be sent again.
        $amount = round((float) $request->input('amount'), 2);
        $duplicate = Payment::where('user_id', $request->user()->user_id)
            ->where('amount', $amount)
            ->whereDate('date', $request->input('date'))
            ->where('status', '!=', 'Rejected')
            ->exists();
        if ($duplicate) {
            return $this->back('err:You already recorded a payment of ₱' . number_format($amount, 2) . ' for that date. Check your payment history below.', 'tenant.payments')->withInput();
        }

        Payment::create([
            'method' => $request->input('method'),
            'reference' => trim((string) $request->input('reference')) ?: null,
            'user_id' => $request->user()->user_id,
            'amount' => round((float) $request->input('amount'), 2),
            'date' => $request->input('date'),
            'status' => 'Pending',
        ]);

        // Payments are confirmed by the RSYNC admin (AdminDashboardController::verifyPayment), not by the landlord.
        return $this->back('Payment recorded. It shows as Confirmed once the RSYNC team checks it.', 'tenant.payments');
    }

    /** POST /tenant/maintenance/{id}/cancel — only while nobody has started it. */
    public function cancelMaintenance(Request $request, int $id): RedirectResponse
    {
        $req = MaintenanceRequest::where('tenant_id', $request->user()->user_id)->find($id);
        if (! $req) {
            return $this->back('err:Request not found.', 'tenant.repairs');
        }
        if ($req->status !== 'Pending') {
            return $this->back('err:This request can no longer be cancelled because your landlord already started or finished it.', 'tenant.repairs');
        }

        $req->forceFill(['status' => 'Cancelled'])->save();

        return $this->back('Your repair request was cancelled.', 'tenant.repairs');
    }

    private function rentsRoom(Request $request, int $roomId): bool
    {
        return Tenancy::where('user_id', $request->user()->user_id)
            ->where('room_id', $roomId)
            ->where('status', 'Active')
            ->exists();
    }

    /** Back to the page the form is on (Payments or Repairs) with a one-line message ("err:..." = red). */
    private function back(string $msg, string $route): RedirectResponse
    {
        return redirect()->route($route)->with('msg', $msg);
    }
}