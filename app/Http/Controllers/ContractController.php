<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\AdminTenantController;
use App\Models\Tenancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Printable rental agreement for one contract (one row of `tenants`).
 * Built from the data in the app (the terms are the ones the landlord set, see Tenancy::contractTerms()); the browser's "Print / Save as PDF" turns it into a PDF.
 * The tenant can also accept ("I agree") their contract here.
 */
class ContractController extends Controller
{
    /** GET /contracts/{tenancy}: only the tenant, the landlord who owns the room, and admins. */
    public function show(Request $request, Tenancy $tenancy): View
    {
        $tenancy->load(['user', 'room.owner']);
        $viewer = $request->user();

        $isTenant = $this->authorizeViewer($viewer, $tenancy);

        // The tenant opened their contract: notices about it on the dashboard count as read.
        // One UPDATE for all of them (was one per notice).
        if ($isTenant) {
            $ids = $viewer->unreadNotifications
                ->filter(fn ($n) => (int) ($n->data['tenancy_id'] ?? 0) === (int) $tenancy->tenant_id)
                ->modelKeys();
            if ($ids) {
                $viewer->unreadNotifications()->whereKey($ids)->update(['read_at' => now()]);
            }
        }

        $start = $tenancy->start_date;
        $end = $tenancy->end_date;

        $msg = $request->session()->pull('msg');   // after "Accept contract"
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('contracts.show', [
            'contract' => $tenancy,
            'terms' => $tenancy->contractTerms(),   // saved copy, or the landlord's template for older contracts
            'code' => AdminTenantController::code($tenancy->tenant_id),
            'tenant' => $tenancy->user,
            'room' => $tenancy->room,
            'landlord' => $tenancy->room?->owner,
            'state' => $tenancy->leaseState(),
            'months' => $start && $end ? max(1, (int) round($start->floatDiffInMonths($end))) : null,
            'backRoute' => $viewer->homeRoute(),
            // Only the tenant of this contract can accept it, and only while it is Active.
            'canAccept' => $isTenant && $viewer->role === 'tenant' && $tenancy->status === 'Active' && ! $tenancy->isAccepted(),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** The tenant of the contract, the landlord who owns the room, and admins. Returns true when the viewer is the tenant. */
    private function authorizeViewer($viewer, Tenancy $tenancy): bool
    {
        $isTenant = (int) $tenancy->user_id === (int) $viewer->user_id;
        $allowed = $viewer->role === 'admin'
            || $isTenant
            || ($viewer->isOwner() && $tenancy->room && (int) $tenancy->room->owner_id === (int) $viewer->user_id);
        abort_unless($allowed, 403);

        return $isTenant;
    }

    /**
     * GET /contracts/{tenancy}/download: the agreement as a file (same people as the contract page).
     * A real PDF when the PDF package is installed (composer require barryvdh/laravel-dompdf);
     * without it, a self-contained web page file that opens in any browser and can be printed to PDF.
     */
    public function download(Request $request, Tenancy $tenancy)
    {
        $tenancy->load(['user', 'room.owner']);
        $this->authorizeViewer($request->user(), $tenancy);

        $code = AdminTenantController::code($tenancy->tenant_id);
        $data = [
            'contract' => $tenancy,
            'terms' => $tenancy->contractTerms(),
            'code' => $code,
            'tenant' => $tenancy->user,
            'room' => $tenancy->room,
            'landlord' => $tenancy->room?->owner,
            'state' => $tenancy->leaseState(),
        ];

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            return \Barryvdh\DomPDF\Facade\Pdf::loadView('contracts.pdf', $data)->setPaper('a4')->download("rsync-contract-{$code}.pdf");
        }

        return response(view('contracts.pdf', $data)->render(), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"rsync-contract-{$code}.html\"",
        ]);
    }

    /** POST /contracts/{tenancy}/accept — the tenant ticks "I have read and agree" and accepts. */
    public function accept(Request $request, Tenancy $tenancy): RedirectResponse
    {
        abort_unless((int) $tenancy->user_id === (int) $request->user()->user_id, 403);

        $back = redirect()->route('contracts.show', $tenancy->tenant_id);

        if ($tenancy->status !== 'Active') {
            return $back->with('msg', 'err:Only current (Active) contracts can be accepted.');
        }
        if ($tenancy->isAccepted()) {
            return $back->with('msg', 'You already accepted this contract.');
        }

        $request->validate(
            ['agree' => ['accepted']],
            ['agree.accepted' => 'Please tick "I have read and agree to this contract" first.'],
        );

        $tenancy->update(['accepted_at' => now(), 'accepted_ip' => $request->ip()]);

        return $back->with('msg', 'Thank you. You accepted this contract.');
    }
}
