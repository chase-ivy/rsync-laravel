<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The landlord / sublessor Subscription page and its actions: Subscribe (first time, again after it ended, or resume
 * a cancelled plan that is still running), Upgrade (today), Downgrade (at the end of the paid period, if the rooms fit),
 * Keep my plan (undo a waiting downgrade) and Cancel (works until the end of the paid period).
 * Ported from the final-updates branch (R3im0n); effective dates made explicit. See Subscription for the rules.
 * No online payment service is connected: each change records the price and a receipt number but charges nothing.
 */
class SubscriptionController extends Controller
{
    /** GET /landlord/subscription */
    public function show(Request $request)
    {
        $me = $request->user();

        return view('landlord.subscription', [
            'sub' => Subscription::forUser($me),
            'plans' => Subscription::PLANS,
            'roomCount' => Room::where('owner_id', $me->user_id)->count(),
            'msg' => $request->session()->pull('sub_msg'),
            'err' => $request->session()->pull('sub_err'),
        ]);
    }

    /** POST /landlord/subscription/subscribe — plan, billing. No plan yet, an ended one, or a cancelled one still running. */
    public function subscribe(Request $request): RedirectResponse
    {
        [$plan, $billing] = $this->choice($request);
        if (! $plan) {
            return $this->back(null, 'Please choose a plan.');
        }
        $sub = Subscription::forUser($request->user());
        if ($sub && $sub->isActive() && ! $sub->isCancelled()) {
            return $this->back(null, 'You already have a plan. Use Upgrade or Downgrade to change it.');
        }
        if ($error = $this->roomsFit($request, $plan)) {
            return $this->back(null, $error);
        }

        // A cancelled plan that still runs: pressing Subscribe on the same plan simply keeps it.
        if ($sub && $sub->isActive() && $sub->isCancelled() && $sub->plan === $plan && $sub->billing === $billing) {
            $sub->forceFill(['status' => Subscription::ACTIVE, 'cancelled_at' => null, 'ends_at' => null])->save();

            return $this->back('Your ' . $sub->name() . ' plan continues' . ($sub->renews_at ? ' and renews on ' . $this->day($sub->renews_at) : '') . '.', null);
        }

        $this->startNow($request, $sub, $plan, $billing);

        return $this->back('You are subscribed to ' . Subscription::PLANS[$plan]['name'] . ', starting today.', null);
    }

    /** POST /landlord/subscription/upgrade — only to a bigger plan; takes effect today. */
    public function upgrade(Request $request): RedirectResponse
    {
        [$plan, $billing] = $this->choice($request);
        $sub = Subscription::forUser($request->user());
        if (! $plan) {
            return $this->back(null, 'Please choose a plan.');
        }
        if (! $sub?->isActive()) {
            return $this->back(null, 'Subscribe to a plan first.');
        }
        if (Subscription::rank($plan) <= Subscription::rank($sub->plan)) {
            return $this->back(null, 'Please choose a bigger plan than your current one.');
        }

        $this->startNow($request, $sub, $plan, $billing);

        return $this->back('Upgraded to ' . Subscription::PLANS[$plan]['name'] . '. It works from today.', null);
    }

    /** POST /landlord/subscription/downgrade — only to a smaller plan, only if the rooms fit; at the end of the paid period. */
    public function downgrade(Request $request): RedirectResponse
    {
        [$plan] = $this->choice($request);
        $sub = Subscription::forUser($request->user());
        if (! $plan) {
            return $this->back(null, 'Please choose a plan.');
        }
        if (! $sub?->isActive() || $sub->isCancelled()) {
            return $this->back(null, 'Subscribe to a plan first.');
        }
        if (Subscription::rank($plan) >= Subscription::rank($sub->plan)) {
            return $this->back(null, 'Please choose a smaller plan than your current one.');
        }
        if ($error = $this->roomsFit($request, $plan)) {
            return $this->back(null, $error);
        }

        $name = Subscription::PLANS[$plan]['name'];
        if ($sub->renews_at && $sub->renews_at->isFuture()) {
            $sub->forceFill(['pending_plan' => $plan, 'reference' => $this->reference()])->save();

            return $this->back("Your plan changes to {$name} on " . $this->day($sub->renews_at) . ". Until then you keep {$sub->name()}.", null);
        }

        $this->startNow($request, $sub, $plan, $sub->billing);

        return $this->back("Downgraded to {$name}. It works from today.", null);
    }

    /** POST /landlord/subscription/keep — undo a downgrade that is still waiting. */
    public function keep(Request $request): RedirectResponse
    {
        $sub = Subscription::forUser($request->user());
        if (! $sub?->pending_plan) {
            return $this->back(null, 'There is no plan change waiting.');
        }
        $sub->forceFill(['pending_plan' => null])->save();

        return $this->back('You keep your ' . $sub->name() . ' plan.', null);
    }

    /** POST /landlord/subscription/cancel — needs the confirm box ticked. */
    public function cancel(Request $request): RedirectResponse
    {
        $sub = Subscription::forUser($request->user());
        if (! $sub?->isActive() || $sub->isCancelled()) {
            return $this->back(null, 'You have no active subscription to cancel.');
        }
        if (! $request->boolean('confirm')) {
            return $this->back(null, 'Please tick the box to confirm that you want to cancel.');
        }

        $runsUntil = $sub->renews_at && $sub->renews_at->isFuture() ? $sub->renews_at : now();
        $sub->forceFill(['status' => Subscription::CANCELLED, 'cancelled_at' => now(), 'ends_at' => $runsUntil, 'pending_plan' => null])->save();

        return $this->back($runsUntil->isFuture()
            ? 'Your subscription is cancelled. It keeps working until ' . $this->day($runsUntil) . '. Your rooms stay listed, but after that you cannot add new ones.'
            : 'Your subscription is cancelled. Your rooms stay listed, but you cannot add new ones until you subscribe again.', null);
    }

    /** The chosen plan key (or null) and billing ("monthly" or "annual"; the free plan is always monthly). */
    private function choice(Request $request): array
    {
        $plan = $request->input('plan');
        $plan = is_string($plan) && isset(Subscription::PLANS[$plan]) ? $plan : null;
        $billing = $request->input('billing') === 'annual' && $plan && Subscription::PLANS[$plan]['monthly'] > 0 ? 'annual' : 'monthly';

        return [$plan, $billing];
    }

    /** Null when the person's rooms fit in the plan, otherwise the reason. */
    private function roomsFit(Request $request, string $plan): ?string
    {
        $limit = Subscription::PLANS[$plan]['rooms'];
        $rooms = Room::where('owner_id', $request->user()->user_id)->count();
        if ($limit !== null && $rooms > $limit) {
            $extra = $rooms - $limit;

            return 'You have ' . $rooms . ' rooms but ' . Subscription::PLANS[$plan]['name'] . " allows {$limit}. Remove {$extra} " . ($extra === 1 ? 'room' : 'rooms') . ' first, then change the plan.';
        }

        return null;
    }

    /** The plan starts today: a new paid period (no prorating), no waiting change, not cancelled. */
    private function startNow(Request $request, ?Subscription $sub, string $plan, string $billing): void
    {
        $price = Subscription::price($plan, $billing);
        $data = [
            'plan' => $plan,
            'billing' => $billing,
            'status' => Subscription::ACTIVE,
            'amount' => $price,
            'reference' => $this->reference(),
            'started_at' => now(),
            'renews_at' => $price > 0 ? ($billing === 'annual' ? now()->addYear() : now()->addMonth()) : null,
            'cancelled_at' => null,
            'ends_at' => null,
            'pending_plan' => null,
            'trial_ends_at' => null,
        ];
        $sub ? $sub->forceFill($data)->save() : Subscription::create(['user_id' => $request->user()->user_id] + $data);
    }

    private function reference(): string
    {
        return 'RS-' . strtoupper(Str::random(8));
    }

    private function day(\Carbon\CarbonInterface $at): string
    {
        return $at->copy()->setTimezone('Asia/Manila')->format('M j, Y');
    }

    private function back(?string $msg, ?string $err): RedirectResponse
    {
        return redirect()->route('landlord.subscription')->with($err ? 'sub_err' : 'sub_msg', $err ?? $msg);
    }
}
