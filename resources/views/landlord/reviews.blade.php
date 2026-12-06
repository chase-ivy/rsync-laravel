@extends('layouts.public', ['css' => 'resources/css/landlord-dashboard.css', 'js' => 'resources/js/public-nav.js'])

@section('title', 'Ratings and reviews · RSYNC')

@push('head')
@vite('resources/css/reviews.css')
@endpush

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

{{-- What tenants say about my rooms and me (ported from the final-updates branch). Hidden reviews are left out. --}}
@php
    $words = fn (array $s) => $s['avg'] === null ? 'no ratings yet' : number_format($s['avg'], 1) . ' out of 5 · ' . $s['count'] . ($s['count'] === 1 ? ' rating' : ' ratings');
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap rv-page" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Ratings and reviews</h1>
            <p class="summary">What tenants say about your rooms and about you. Only tenants who stayed in one of your rooms can rate.</p>
        </div>
    </div>

    <section class="c-card rv-sum" aria-label="Averages">
        <p class="rate-sum">@include('partials.stars', ['value' => $landlordSummary['avg']])<b>You</b> <span>{{ $words($landlordSummary) }}</span></p>
        @foreach ($rooms as $r)
            <p class="rate-sum">@include('partials.stars', ['value' => $r['avg']])<b>{{ $r['room']->room_name }}</b> <span>{{ $words($r) }}</span></p>
        @endforeach
    </section>

    <h2 class="sr">Reviews, newest first</h2>
    <ul class="rv-list">
        @forelse ($reviews as $rv)
            <li class="rv">
                <div class="rv-top">@include('partials.stars', ['value' => $rv->rating])<b>{{ $rv->reviewerName() }}</b>
                    <span class="rv-about">about {{ $rv->type === 'landlord' ? 'you' : ($rv->room?->room_name ?? 'a removed room') }}</span>
                    <span class="rv-date">{{ $rv->created_at?->format('M j, Y') }}</span></div>
                @if ($rv->comment)<p>{!! nl2br(e($rv->comment)) !!}</p>@endif
            </li>
        @empty
            <li class="rv-empty">No reviews yet. They show here when a tenant rates one of your rooms or you.</li>
        @endforelse
    </ul>
    {{ $reviews->links('partials.pagination') }}
</main>
@endsection
