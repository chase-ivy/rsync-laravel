<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The landlord / sublessor Subscription page and its four actions: Subscribe (first time, or again after
 * cancelling), Upgrade, Downgrade and Cancel. See Subscription for the plans and rules.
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

    /** POST /landlord/subscription/subscribe — plan, billing. For someone with no plan yet or a cancelled one. */
    public function subscribe(Request $request): RedirectResponse
    {
        [$plan, $billing] = $this->choice($request);
        if (! $plan) {
            return $this->back(null, 'Please choose a plan.');
        }
        $sub = Subscription::forUser($request->user());
        if ($sub?->isActive()) {
            return $this->back(null, 'You already have a plan. Use Upgrade or Downgrade to change it.');
        }

        $this->save($request, $sub, $plan, $billing);

        return $this->back('You are subscribed to ' . Subscription::PLANS[$plan]['name'] . '.', null);
    }

    /** POST /landlord/subscription/upgrade — only to a bigger plan. */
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

        $this->save($request, $sub, $plan, $billing);

        return $this->back('Upgraded to ' . Subscription::PLANS[$plan]['name'] . '. The new benefits are on now.', null);
    }

    /** POST /landlord/subscription/downgrade — only to a smaller plan, and only if the rooms still fit. */
    public function downgrade(Request $request): RedirectResponse
    {
        [$plan, $billing] = $this->choice($request);
        $sub = Subscription::forUser($request->user());
        if (! $plan) {
            return $this->back(null, 'Please choose a plan.');
        }
        if (! $sub?->isActive()) {
            return $this->back(null, 'Subscribe to a plan first.');
        }
        if (Subscription::rank($plan) >= Subscription::rank($sub->plan)) {
            return $this->back(null, 'Please choose a smaller plan than your current one.');
        }

        $limit = Subscription::PLANS[$plan]['rooms'];
        $rooms = Room::where('owner_id', $request->user()->user_id)->count();
        if ($limit !== null && $rooms > $limit) {
            return $this->back(null, 'You have ' . $rooms . ' rooms but ' . Subscription::PLANS[$plan]['name'] . " allows {$limit}. Remove " . ($rooms - $limit) . ' first, then downgrade.');
        }

        $this->save($request, $sub, $plan, $billing);

        return $this->back('Downgraded to ' . Subscription::PLANS[$plan]['name'] . '.', null);
    }

    /** POST /landlord/subscription/cancel — needs the confirm box ticked. */
    public function cancel(Request $request): RedirectResponse
    {
        $sub = Subscription::forUser($request->user());
        if (! $sub?->isActive()) {
            return $this->back(null, 'You have no active subscription to cancel.');
        }
        if (! $request->boolean('confirm')) {
            return $this->back(null, 'Please tick the box to confirm that you want to cancel.');
        }

        $sub->forceFill(['status' => Subscription::CANCELLED, 'cancelled_at' => now(), 'renews_at' => null])->save();

        return $this->back('Your subscription is cancelled. Your rooms stay listed, but you cannot add new ones until you subscribe again.', null);
    }

    /** The chosen plan key (or null) and billing ("monthly" or "annual"; the free plan is always monthly). */
    private function choice(Request $request): array
    {
        $plan = $request->input('plan');
        $plan = is_string($plan) && isset(Subscription::PLANS[$plan]) ? $plan : null;
        $billing = $request->input('billing') === 'annual' && $plan && Subscription::PLANS[$plan]['monthly'] > 0 ? 'annual' : 'monthly';

        return [$plan, $billing];
    }

    private function save(Request $request, ?Subscription $sub, string $plan, string $billing): void
    {
        $price = Subscription::price($plan, $billing);
        $paid = $price > 0;
        $data = [
            'plan' => $plan,
            'billing' => $billing,
            'status' => Subscription::ACTIVE,
            'amount' => $price,
            'reference' => 'RS-' . strtoupper(Str::random(8)),
            'started_at' => now(),
            'renews_at' => $paid ? ($billing === 'annual' ? now()->addYear() : now()->addMonth()) : null,
            'cancelled_at' => null,
        ];
        $sub ? $sub->forceFill($data)->save() : Subscription::create(['user_id' => $request->user()->user_id] + $data);
    }

    private function back(?string $msg, ?string $err): RedirectResponse
    {
        return redirect()->route('landlord.subscription')->with($err ? 'sub_err' : 'sub_msg', $err ?? $msg);
    }
}
