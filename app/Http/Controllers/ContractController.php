<?php

namespace App\Http\Controllers;

use App\Models\Tenancy;
use App\Support\Terminations;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Printable rental agreement for one contract (one row of `tenants`).
 * Built from the data in the app (the terms are the ones the landlord set, see Tenancy::contractTerms()); the browser's "Print / Save as PDF" turns it into a PDF.
 * The tenant can also accept ("I agree") their contract here, and either side can ask to end it early
 * (request / confirm / withdraw; App\Support\Terminations, ported from repair-reports/contracts).
 */
class ContractController extends Controller
{
    /** GET /contracts/{tenancy}: only the tenant and the landlord who owns the room (admins: 403, need-to-know). */
    public function show(Request $request, Tenancy $tenancy): View
    {
        $tenancy->load(['user', 'room.owner']);
        $viewer = $request->user();
        // An early end whose day has come is applied before the page shows (the daily job does it too).
        Terminations::settle($tenancy);

        $isTenant = (int) $tenancy->user_id === (int) $viewer->user_id;
        $allowed = $isTenant
            || ($viewer->isOwner() && $tenancy->room && (int) $tenancy->room->owner_id === (int) $viewer->user_id);
        abort_unless($allowed, 403);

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
            'code' => Tenancy::code($tenancy->tenant_id),
            'tenant' => $tenancy->user,
            'room' => $tenancy->room,
            'landlord' => $tenancy->room?->owner,
            'months' => $start && $end ? max(1, (int) round($start->floatDiffInMonths($end))) : null,
            'backRoute' => $viewer->homeRoute(),
            // Only the tenant of this contract can accept it, and only while it is Active.
            'canAccept' => $isTenant && $viewer->role === 'tenant' && $tenancy->status === 'Active' && ! $tenancy->isAccepted(),
            // Ending early: which side the viewer is (admins only read), and the dates for the form and the status.
            'party' => Terminations::partyOf($tenancy, $viewer),
            'ending' => $this->ending($tenancy),
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** POST /contracts/{tenancy}/termination — the tenant or the landlord asks to end the contract early. */
    public function requestTermination(Request $request, Tenancy $tenancy): RedirectResponse
    {
        abort_unless(Terminations::partyOf($tenancy, $request->user()) !== null, 403);
        $back = redirect()->to(route('contracts.show', $tenancy->tenant_id) . '#ending');

        $request->merge(['reason' => trim(preg_replace('/[^\P{C}\n\t]/u', '', str_replace("\r\n", "\n", (string) $request->input('reason'))) ?? '')]);
        $isLandlord = Terminations::partyOf($tenancy, $request->user()) === 'landlord';
        $data = $request->validate([
            'last_day' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'min:' . Terminations::REASON_MIN, 'max:' . Terminations::REASON_MAX],
            // Landlords pick the tenant's agreement or a ground the law allows (RA 9653 Sec. 9).
            'ground' => $isLandlord ? ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(Terminations::GROUNDS))] : ['nullable'],
        ], [
            'ground.required' => 'Please choose why you want to end the contract.',
            'ground.in' => 'Please choose one of the reasons in the list.',
            'last_day.required' => 'Please pick the last day.',
            'last_day.date_format' => 'Please pick a valid last day.',
            'reason.required' => 'Please say why you want to end the contract.',
            'reason.min' => 'Please write a little more: at least ' . Terminations::REASON_MIN . ' characters.',
            'reason.max' => 'Please keep the reason to ' . Terminations::REASON_MAX . ' characters or fewer.',
        ]);

        if ($error = Terminations::request($tenancy, $request->user(), $data['last_day'], $data['reason'], $isLandlord ? $data['ground'] : null)) {
            return $back->with('msg', 'err:' . $error)->withInput();
        }

        return $back->with('msg', 'Your request was sent. The other side was told and can confirm it.');
    }

    /** POST /contracts/{tenancy}/termination/confirm — the other side agrees to the asked last day. */
    public function confirmTermination(Request $request, Tenancy $tenancy): RedirectResponse
    {
        abort_unless(Terminations::partyOf($tenancy, $request->user()) !== null, 403);
        $back = redirect()->to(route('contracts.show', $tenancy->tenant_id) . '#ending');
        if (! $request->boolean('agree')) {
            return $back->with('msg', 'err:Please tick the box to confirm the end date.');
        }
        if ($error = Terminations::confirm($tenancy, $request->user())) {
            return $back->with('msg', 'err:' . $error);
        }
        $tenancy->refresh();

        return $back->with('msg', $tenancy->status === 'Active'
            ? 'Confirmed. The contract ends on ' . $tenancy->end_date?->format('M j, Y') . '.'
            : 'Confirmed. The contract has ended.');
    }

    /** POST /contracts/{tenancy}/termination/withdraw — the person who asked takes it back. */
    public function withdrawTermination(Request $request, Tenancy $tenancy): RedirectResponse
    {
        abort_unless(Terminations::partyOf($tenancy, $request->user()) !== null, 403);
        $back = redirect()->to(route('contracts.show', $tenancy->tenant_id) . '#ending');
        if ($error = Terminations::withdraw($tenancy, $request->user())) {
            return $back->with('msg', 'err:' . $error);
        }

        return $back->with('msg', 'Your request was withdrawn. The contract continues.');
    }

    /** Dates for the "Ending early" part: notice days, the asked/automatic end, and the date picker's limits. */
    private function ending(Tenancy $t): array
    {
        $today = Terminations::today();
        $notice = Terminations::noticeDays($t);
        // The last day can't be before the contract starts (a contract that has not started yet).
        $first = $t->start_date && Carbon::parse($t->start_date->toDateString())->gt($today) ? Carbon::parse($t->start_date->toDateString()) : $today;
        $lastPossible = $t->end_date ? Carbon::parse($t->end_date->toDateString())->subDay() : $today->copy()->addYear();
        $suggested = $today->copy()->addDays($notice);
        if ($suggested->gt($lastPossible)) {
            $suggested = $lastPossible->copy();
        }
        if ($suggested->lt($first)) {
            $suggested = $first->copy();
        }

        return [
            'notice' => $notice,
            'auto' => Terminations::autoEndDate($t),
            'end' => Terminations::endDate($t),
            'min' => $first->toDateString(),
            'max' => $lastPossible->toDateString(),
            'suggested' => $suggested->lt($today) ? $today->toDateString() : $suggested->toDateString(),
        ];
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

        // Phase B (contract v2): three required boxes, none ticked in advance, each saved with its own time (RA 10173:
        // consent is specific and recorded), plus the optional announcements box. Older forms that only send
        // "agree" are refused with the message of the first missing box.
        $request->validate([
            'agree' => ['accepted'],
            'rules' => ['accepted'],
            'privacy' => ['accepted'],
            'announcements' => ['nullable', 'in:1,on,true,yes'],
        ], [
            'agree.accepted' => 'Please tick "I have read and agree to this contract" first.',
            'rules.accepted' => 'Please tick the box about the house rules first.',
            'privacy.accepted' => 'Please tick the box about your data (section 11) first.',
            'announcements.in' => 'Please tick or leave the announcements box.',
        ]);

        $now = now();
        $tenancy->update([
            'accepted_at' => $now,
            'accepted_ip' => $request->ip(),
            'accepted_rules_at' => $now,
            'consent_data_at' => $now,
            'consent_announcements_at' => $request->boolean('announcements') ? $now : null,
            'accepted_user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
            'accepted_hash' => $tenancy->agreementHash(),   // a code of the exact version accepted
        ]);

        return $back->with('msg', 'Thank you. You accepted this contract.');
    }
}
