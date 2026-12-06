@extends('layouts.public', ['css' => 'resources/css/landlord-dashboard.css', 'js' => 'resources/js/public-nav.js'])

@section('title', 'Ratings & reviews · RSYNC')

@push('head')
@vite('resources/css/reviews.css')
@endpush

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Ratings &amp; reviews</h1>
            <p class="summary">What tenants say about your rooms and about you. Only tenants who rented from you can rate.</p>
        </div>
    </div>

    <div class="c-card" style="padding:18px;margin-bottom:16px">
        <div class="rate-sum" style="margin-top:0">@include('partials.stars', ['value' => $landlordSummary['avg']])<b>You</b>
            {{ $landlordSummary['avg'] === null ? 'no ratings yet' : number_format($landlordSummary['avg'], 1) . ' out of 5 · ' . $landlordSummary['count'] . ($landlordSummary['count'] === 1 ? ' rating' : ' ratings') }}</div>
        @foreach ($rooms as $r)
            <div class="rate-sum">@include('partials.stars', ['value' => $r['avg']])<b>{{ $r['room']->room_name }}</b>
                {{ $r['avg'] === null ? 'no ratings yet' : number_format($r['avg'], 1) . ' (' . $r['count'] . ')' }}</div>
        @endforeach
    </div>

    <ul class="rv-list">
        @forelse ($reviews as $rv)
            <li class="rv">
                <div class="rv-top">@include('partials.stars', ['value' => $rv->rating])<b>{{ $rv->reviewerName() }}</b>
                    <span>about {{ $rv->type === 'landlord' ? 'you' : ($rv->room?->room_name ?? 'a removed room') }}</span>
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
