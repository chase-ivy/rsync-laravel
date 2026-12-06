<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Notifications\BillNotice;
use App\Support\BillNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "I've paid" on a bill (the tenant's Payments page). The bill moves to "waiting for confirmation" and the room's
 * landlord is notified; the landlord confirms it on their Bills page (then the tenant is notified back).
 */
class TenantBillController extends Controller
{
    /** POST /tenant/bills/{id}/paid */
    public function reportPaid(Request $request, int $id): RedirectResponse
    {
        $bill = Bill::forTenant($request->user()->user_id)->with('tenancy.room.owner', 'tenancy.user')->find($id);
        if (! $bill) {
            return $this->back('err:Bill not found.');
        }
        if ($bill->status !== Bill::UNPAID) {
            return $this->back($bill->status === Bill::PAID ? 'err:That bill is already marked as paid.' : 'err:You already told your landlord about this payment.');
        }
        $bill->update(['status' => Bill::REPORTED, 'reported_at' => now()]);
        $this->stay = $bill->tenancy;

        $landlord = $bill->tenancy?->room?->owner;
        if ($landlord) {
            BillNotifier::fromRequest($landlord, BillNotice::forBill($bill, BillNotice::REPORTED, 'landlord'));
        }

        $who = \App\Support\TenantRooms::landlordFirst($bill->tenancy);

        return $this->back('Thank you. ' . ucfirst($who) . ' was told you paid ' . $bill->title() . ' and will confirm it.');
    }

    /** The bill's contract, so the page comes back on that room when the tenant rents several. */
    private ?\App\Models\Tenancy $stay = null;

    private function back(string $msg): RedirectResponse
    {
        $several = $this->stay && \App\Models\Tenancy::where('user_id', $this->stay->user_id)->where('status', 'Active')->count() > 1;

        return redirect()->to(route('tenant.payments', $several ? ['room' => $this->stay->tenant_id] : []) . '#bills')->with('msg', $msg);
    }
}
