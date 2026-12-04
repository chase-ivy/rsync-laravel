<?php

namespace App\Http\Controllers;

use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * New tenant features (not in the old app): ask for maintenance and report a payment.
 * Both start as "Pending"; the admin (and, for maintenance, the landlord) sees them.
 * Only tenants who are currently renting a room can use them.
 * A refused form comes back to its own page with what was typed; a sent one goes to the list it belongs to.
 */
class TenantRequestController extends Controller
{
    /** POST /tenant/maintenance */
    public function storeMaintenance(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'room_id' => ['required', 'integer'],
            'description' => ['required', 'string', 'max:1000'],
            // One optional private image; cap matches the usual local PHP upload limit.
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'description.required' => 'Please describe the problem.',
            'photo.image' => 'Please choose a valid image file.',
            'photo.mimes' => 'Repair photos must be JPG, PNG, or WebP.',
            'photo.max' => 'The repair photo must be 2 MB or smaller.',
        ]);
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first(), 'tenant.maintenance');
        }

        // The room must be one the tenant is renting right now.
        if (! $this->rentsRoom($request, (int) $request->input('room_id'))) {
            return $this->back('err:You can only request maintenance for a room you are renting.', 'tenant.maintenance');
        }

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $request->file('photo')->store('maintenance-requests', 'local');
            if (! $photoPath) {
                return $this->back('err:The photo could not be saved. Please try again.', 'tenant.maintenance');
            }
        }

        // Private storage means only the tenant, room owner, and admin can view the photo.
        try {
            $req = (new MaintenanceRequest())->forceFill([
                'tenant_id' => $request->user()->user_id,
                'room_id' => (int) $request->input('room_id'),
                'description' => trim($request->input('description')),
                'status' => 'Pending',
                'submitted_at' => now(),
                'photo_path' => $photoPath,
            ]);
            $req->save();
        } catch (Throwable $e) {
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }
            throw $e;
        }
        \App\Support\RepairNotifier::created($req, $request->user());

        return redirect()->route('tenant.repairs')->with('msg', 'Maintenance request sent. Your landlord will be notified.');
    }

    /** POST /tenant/payments */
    public function storePayment(Request $request): RedirectResponse
    {
        $tenancy = Tenancy::where('user_id', $request->user()->user_id)->where('status', 'Active')->first();
        if (! $tenancy) {
            return $this->back('err:You can only submit payments while you are renting a room.', 'tenant.payments');
        }

        $v = Validator::make($request->all(), [
            'amount' => ['required', 'numeric', 'min:1', 'max:1000000'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:today'],
        ], [
            'date.before_or_equal' => 'The payment date cannot be in the future.',
        ]);
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first(), 'tenant.payments');
        }

        Payment::create([
            'user_id' => $request->user()->user_id,
            'tenancy_id' => $tenancy->tenant_id,
            'amount' => round((float) $request->input('amount'), 2),
            'date' => $request->input('date'),
            'status' => 'Pending',
        ]);

        return redirect()->route('tenant.payment-history')->with('msg', 'Payment submitted. Your landlord can confirm it after checking their records.');
    }

    private function rentsRoom(Request $request, int $roomId): bool
    {
        return Tenancy::where('user_id', $request->user()->user_id)
            ->where('room_id', $roomId)
            ->where('status', 'Active')
            ->exists();
    }

    /** Back to the form's page with a message ("err:..." = red) and the values that were typed. */
    private function back(string $msg, string $route): RedirectResponse
    {
        return redirect()->route($route)->with('msg', $msg)->withInput();
    }
}