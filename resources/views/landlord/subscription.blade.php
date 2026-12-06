@extends('layouts.public', ['css' => 'resources/css/subscription.css', 'js' => 'resources/js/public-nav.js'])

@section('title', 'Subscription · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

{{-- Landlord plan (ported from the final-updates branch). When each change takes effect: see App\Models\Subscription. --}}
@php
    $S = \App\Models\Subscription::class;
    $money = fn ($n) => '₱' . number_format($n, $n == floor($n) ? 0 : 2);
    $day = fn ($at) => $at?->copy()->setTimezone('Asia/Manila')->format('M j, Y');
    $active = (bool) $sub?->isActive();
    $running = $active && ! $sub->isCancelled();     // Active and not cancelled: Upgrade / Downgrade apply
    $limitWords = fn (?int $n) => $n === null ? 'unlimited rooms' : $n . ($n === 1 ? ' room' : ' rooms');
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Subscription</h1>
            <p class="summary">Your plan decides how many rooms you can list. You have {{ $roomCount }} {{ $roomCount === 1 ? 'room' : 'rooms' }} now.</p>
        </div>
    </div>

    @if ($msg)<div class="flash" role="status"><i class="bx bx-check-circle" aria-hidden="true"></i><p>{{ $msg }}</p></div>@endif
    @if ($err)<div class="flash err" role="alert"><i class="bx bx-error-circle" aria-hidden="true"></i><p>{{ $err }}</p></div>@endif

    <section class="c-card sub-now" aria-labelledby="sub-now-h">
        <h2 id="sub-now-h">Your plan</h2>
        @if (! $sub)
            <p>You have not chosen a plan yet. Choose one below.</p>
        @elseif ($active)
            <p class="sub-line"><b>{{ $sub->name() }}</b> · {{ $limitWords($sub->roomLimit()) }} ·
                {{ $sub->amount > 0 ? $money($sub->amount) . ($sub->billing === 'annual' ? ' a year' : ' a month') : 'free' }}</p>
            <dl class="sub-dates">
                <div><dt>Started</dt><dd>{{ $day($sub->started_at) ?? 'Not recorded' }}</dd></div>
                @if ($sub->onTrial())
                    <div><dt>Free trial until</dt><dd>{{ $day($sub->trial_ends_at) }}</dd></div>
                @endif
                @if ($sub->isCancelled())
                    <div><dt>Cancelled on</dt><dd>{{ $day($sub->cancelled_at) }}</dd></div>
                    <div><dt>Works until</dt><dd>{{ $day($sub->ends_at) }}</dd></div>
                @elseif ($sub->renews_at)
                    <div><dt>{{ $sub->onTrial() ? 'First payment' : 'Renews' }}</dt><dd>{{ $day($sub->renews_at) }}</dd></div>
                @endif
                @if ($sub->reference)<div><dt>Receipt</dt><dd>{{ $sub->reference }}</dd></div>@endif
            </dl>
            @if ($sub->pending_plan)
                <div class="sub-pending">
                    <p>Changes to <b>{{ $S::PLANS[$sub->pending_plan]['name'] }}</b> on {{ $day($sub->renews_at) }}. Until then you keep {{ $sub->name() }}.</p>
                    <form method="POST" action="{{ route('landlord.subscription.keep') }}">
                        @csrf
                        <button type="submit" class="btn btn-line">Keep {{ $sub->name() }}</button>
                    </form>
                </div>
            @endif
        @else
            <p><b>Ended</b> on {{ $day($sub->ends_at ?? $sub->cancelled_at) }}. Your rooms stay listed, but you cannot add new rooms until you choose a plan again.</p>
        @endif
        <p class="sub-note">Upgrades work from today. Downgrades and cancelling take effect at the end of the period you paid for. Online payment is not connected yet: a change records its price and a receipt number, and nothing is charged.</p>
    </section>

    <h2 class="sub-h2">Plans</h2>
    <div class="sub-grid">
        @foreach ($plans as $key => $p)
            @php
                $isNow = $active && $sub->plan === $key;
                $action = ! $running ? 'subscribe' : ($S::rank($key) > $S::rank($sub->plan) ? 'upgrade' : 'downgrade');
                $verb = ['subscribe' => $isNow ? 'Keep' : 'Choose', 'upgrade' => 'Upgrade to', 'downgrade' => 'Downgrade to'][$action];
                $tooSmall = $p['rooms'] !== null && $roomCount > $p['rooms'];
                $when = match ($action) {
                    'upgrade' => 'Starts today.',
                    'downgrade' => $sub->renews_at && $sub->renews_at->isFuture() ? 'Starts ' . $day($sub->renews_at) . ', when your paid period ends.' : 'Starts today.',
                    default => $isNow ? 'Undo the cancel and keep this plan.' : 'Starts today.',
                };
            @endphp
            <section class="c-card sub-plan {{ $isNow ? 'is-now' : '' }}" aria-labelledby="plan-{{ $key }}-h">
                <h3 id="plan-{{ $key }}-h">{{ $p['name'] }}@if ($isNow) <span class="sub-tag">Your plan</span>@endif</h3>
                <p class="sub-note">{{ $p['blurb'] }}</p>
                <p class="sub-price">{{ $money($p['monthly']) }} <small>a month</small></p>
                <ul>@foreach ($p['features'] as $f)<li><i class="bx bx-check" aria-hidden="true"></i>{{ $f }}</li>@endforeach</ul>
                @if ($isNow && $running)
                    <p class="sub-note sub-foot">This is your plan.</p>
                @elseif ($tooSmall)
                    <p class="sub-note sub-foot">You have {{ $roomCount }} rooms; this plan allows {{ $limitWords($p['rooms']) }}.</p>
                @elseif ($action === 'downgrade' && $sub->pending_plan === $key)
                    <p class="sub-note sub-foot">Waiting: starts {{ $day($sub->renews_at) }}.</p>
                @else
                    <form method="POST" action="{{ route('landlord.subscription.' . $action) }}" class="sub-form">
                        @csrf
                        <input type="hidden" name="plan" value="{{ $key }}">
                        @if ($p['monthly'] > 0 && $action !== 'downgrade')
                            <label for="bill-{{ $key }}">Pay</label>
                            <select id="bill-{{ $key }}" name="billing">
                                <option value="monthly">Monthly, {{ $money($S::price($key, 'monthly')) }}</option>
                                <option value="annual">Yearly, {{ $money($S::price($key, 'annual')) }} (20% off)</option>
                            </select>
                        @endif
                        <p class="sub-note">{{ $when }}</p>
                        <button type="submit" class="btn {{ $action === 'downgrade' ? 'btn-line' : 'btn-dark' }}">{{ $verb }} {{ $p['name'] }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>

    @if ($running)
        <details class="c-card sub-cancel">
            <summary>Cancel subscription</summary>
            <form method="POST" action="{{ route('landlord.subscription.cancel') }}">
                @csrf
                <p>{{ $sub->renews_at && $sub->renews_at->isFuture() ? 'Your plan keeps working until ' . $day($sub->renews_at) . '. After that' : 'From today' }} you cannot add new rooms until you choose a plan again. Rooms already listed stay listed.</p>
                <label class="sub-check"><input type="checkbox" name="confirm" value="1" required> Yes, cancel my subscription</label>
                <button type="submit" class="btn btn-line">Cancel subscription</button>
            </form>
        </details>
    @endif
</main>
@endsection
