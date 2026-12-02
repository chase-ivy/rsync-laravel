<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Notifications\BillNotice;
use App\Support\BillNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "I've paid" on a bill in the tenant dashboard. The bill moves to "waiting for confirmation" and the room's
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

        $landlord = $bill->tenancy?->room?->owner;
        if ($landlord) {
            BillNotifier::fromRequest($landlord, BillNotice::forBill($bill, BillNotice::REPORTED, 'landlord'));
        }

        return $this->back('Thanks! Your landlord was told you paid ' . $bill->title() . ' and will confirm it.');
    }

    private function back(string $msg): RedirectResponse
    {
        return redirect()->to(route('tenant.dashboard') . '#payments')->with('msg', $msg);
    }
}
