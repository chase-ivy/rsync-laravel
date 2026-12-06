@extends('layouts.public', ['css' => 'resources/css/home.css', 'js' => 'resources/js/home.js'])

@section('title', 'RSYNC · Find a room in Baguio')

@if ($hasPins)
@push('head')
@include('partials.leaflet')
@endpush
@endif

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;700'])
@endsection

{{-- Values the page script needs. The room list keeps its own values on the list itself (partials/room-browse). --}}
@section('body_attrs')
data-register-url="{{ route('register') }}"
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
<main id="main">

{{-- The map is the hero: every matching room is a price pin, with the search card floating on its left (stacked under a shorter map on phones). --}}
<div class="home-top {{ $hasPins ? 'home-top--map' : '' }}">
    <div class="search-card" data-map-cover>
        <h1>Find a room that feels like <em>home</em></h1>
        <p class="search-sub">Boarding houses and bed spaces in Baguio City.</p>
        @include('partials.room-filters', ['action' => route('home'), 'stacked' => true])
        @if ($filters->isActive())
            <p class="search-result">
                <a href="#rooms"><strong>{{ $total }} {{ $total === 1 ? 'room' : 'rooms' }}</strong> {{ $total === 1 ? 'matches' : 'match' }}</a>
                <a href="{{ route('home') }}" class="search-clear">Clear filters</a>
            </p>
        @endif
    </div>

    @include('partials.room-browse', [
        'heading' => 'Rooms in Baguio City',
        'cards' => $cards->take(8),   // two full rows of 4 on a laptop
        'baseUrl' => route('home'),
        'moreUrl' => route('rooms.index', $filters->query()),
    ])
</div>

{{-- Landlord plans (Phase B, UI review 8): plain words, no "Hot" tag, no feature tiles, at most three points a plan.
     Every button is a plain link to sign-up (no inline onclick); the Monthly / Yearly switch is in home.js. --}}
@php
    $plans = \App\Models\Subscription::PLANS;
    $yearly = fn (int $m) => (int) round($m * (1 - \App\Models\Subscription::ANNUAL_DISCOUNT));
@endphp
<section class="section plans" id="plans" aria-labelledby="plans-h">
    <div class="plan-hero">
        <div>
            <h2 class="sec-title" id="plans-h">For landlords: simple prices</h2>
            <p class="plan-note">List your rooms, add tenants and keep contracts, rent and repairs in one place.</p>
        </div>
        <div class="billing-toggle" role="group" aria-label="Billing period">
            <button type="button" class="tgl active" id="btn-m" data-billing="monthly" aria-pressed="true">Monthly</button>
            <button type="button" class="tgl" id="btn-a" data-billing="annual" aria-pressed="false">Yearly, 20% less</button>
        </div>
        <p class="plan-trial">Every plan starts with a {{ \App\Models\Subscription::TRIAL_DAYS }}-day free trial. No card needed.</p>
    </div>

    <div class="plans-grid">
        @foreach ($plans as $key => $plan)
            <div class="plan-card {{ $key === 'professional' ? 'featured-plan' : '' }}">
                <div class="plan-card-top">
                    <div>
                        <h3 class="plan-name">{{ $plan['name'] }}</h3>
                        <p class="plan-desc">{{ $plan['blurb'] }}</p>
                    </div>
                </div>
                <div class="plan-price-row">
                    <span class="plan-curr">₱</span>
                    <span class="plan-amt" data-monthly="{{ $plan['monthly'] }}" data-annual="{{ $yearly($plan['monthly']) }}">{{ number_format($plan['monthly']) }}</span>
                    <span class="plan-per">a month</span>
                </div>
                <hr class="plan-divider">
                <ul class="plan-feats">
                    @foreach (array_slice($plan['features'], 0, 3) as $feature)
                        <li class="pf"><i class="bx bx-check" aria-hidden="true"></i><span>{{ $feature }}</span></li>
                    @endforeach
                </ul>
                <a class="plan-btn {{ $key === 'professional' ? 'amber-btn' : '' }}" href="{{ route('register', ['role' => 'landlord', 'plan' => $plan['name']]) }}">Choose {{ $plan['name'] }}</a>
            </div>
        @endforeach
    </div>
</section>
</main>

@include('partials.public-footer')
@endsection