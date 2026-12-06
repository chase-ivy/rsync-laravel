@extends('layouts.public', ['css' => 'resources/css/subscription.css', 'js' => 'resources/js/public-nav.js'])

@section('title', 'Subscription · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@php
    $money = fn ($n) => '₱' . number_format($n, $n == floor($n) ? 0 : 2);
    $active = $sub?->isActive();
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
            <p>You have not chosen a plan yet. Choose one below to subscribe.</p>
        @elseif ($active)
            <p><b>{{ $plans[$sub->plan]['name'] }}</b> · {{ $limitWords($sub->roomLimit()) }} ·
                {{ $sub->amount > 0 ? $money($sub->amount) . ($sub->billing === 'annual' ? ' a year' : ' a month') : 'free' }}</p>
            <p class="sub-note">@if ($sub->renews_at)Renews {{ $sub->renews_at->format('M j, Y') }}. @endif Receipt {{ $sub->reference }}.</p>
        @else
            <p><b>Cancelled</b> on {{ $sub->cancelled_at?->format('M j, Y') }}. Your rooms stay listed, but you cannot add new rooms until you subscribe again.</p>
        @endif
        <p class="sub-note">Online payment is not connected yet: choosing a plan records its price and a receipt number, and nothing is charged.</p>
    </section>

    <div class="sub-grid">
        @foreach ($plans as $key => $p)
            @php
                $rank = \App\Models\Subscription::rank($key);
                $isNow = $active && $sub->plan === $key;
                $action = ! $active ? 'subscribe' : ($rank > \App\Models\Subscription::rank($sub->plan) ? 'upgrade' : 'downgrade');
                $label = ['subscribe' => 'Subscribe to', 'upgrade' => 'Upgrade to', 'downgrade' => 'Downgrade to'][$action] . ' ' . $p['name'];
            @endphp
            <section class="c-card sub-plan {{ $isNow ? 'is-now' : '' }}" aria-labelledby="plan-{{ $key }}-h">
                <h3 id="plan-{{ $key }}-h">{{ $p['name'] }}@if ($isNow) <span class="opt">(current)</span>@endif</h3>
                <p class="sub-note">{{ $p['blurb'] }}</p>
                <p class="sub-price">{{ $money($p['monthly']) }} <small>/ month</small></p>
                <ul>@foreach ($p['features'] as $f)<li>{{ $f }}</li>@endforeach</ul>
                @if ($isNow)
                    <button type="button" class="btn btn-line" disabled>Current plan</button>
                @else
                    <form method="POST" action="{{ route('landlord.subscription.' . $action) }}">
                        @csrf
                        <input type="hidden" name="plan" value="{{ $key }}">
                        @if ($p['monthly'] > 0)
                            <label class="sr" for="bill-{{ $key }}">Billing for {{ $p['name'] }}</label>
                            <select id="bill-{{ $key }}" name="billing">
                                <option value="monthly">Monthly: {{ $money(\App\Models\Subscription::price($key, 'monthly')) }} a month</option>
                                <option value="annual">Yearly: {{ $money(\App\Models\Subscription::price($key, 'annual')) }} a year (20% off)</option>
                            </select>
                        @endif
                        <button type="submit" class="btn btn-dark">{{ $label }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>

    @if ($active)
        <details class="c-card sub-cancel">
            <summary>Cancel subscription</summary>
            <form method="POST" action="{{ route('landlord.subscription.cancel') }}">
                @csrf
                <p>If you cancel, you cannot add new rooms until you subscribe again. Rooms already listed stay listed.</p>
                <label><input type="checkbox" name="confirm" value="1" required> Yes, cancel my subscription</label>
                <button type="submit" class="btn btn-line">Cancel subscription</button>
            </form>
        </details>
    @endif
</main>
@endsection
