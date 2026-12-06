@extends('layouts.public', ['css' => 'resources/css/feedback.css', 'js' => 'resources/js/public-nav.js'])

@section('title', 'Rate RSYNC · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
<main id="main" class="fb" tabindex="-1">
    <h1>Rate RSYNC</h1>
    <p class="lead">Tell us how the website works for you. Everyone can read what people say.</p>

    <section class="fb-card" aria-labelledby="fb-sum">
        <h2 id="fb-sum">What people say</h2>
        <div class="rate-sum">@include('partials.stars', ['value' => $summary['avg']])
            <span>{{ $summary['avg'] === null ? 'No ratings yet' : number_format($summary['avg'], 1) . ' out of 5 · ' . $summary['count'] . ($summary['count'] === 1 ? ' rating' : ' ratings') }}</span></div>
        <ul class="rv-list">@include('partials.review-list', ['reviews' => $reviews, 'emptyText' => 'No one has rated RSYNC yet. Be the first.'])</ul>
        {{ $reviews->links('partials.pagination') }}
    </section>

    <section class="fb-card" id="rate" aria-labelledby="fb-rate">
        <h2 id="fb-rate">Your rating</h2>
        @if ($msg)<p class="form-ok" role="status">{{ $msg }}</p>@endif
        @if ($err)<p class="form-bad" role="alert">{{ $err }}</p>@endif
        @if ($canRate)
            @include('partials.rate-form', ['type' => 'site', 'mine' => $mine, 'label' => 'RSYNC', 'id' => 'fs'])
        @elseif (auth()->check())
            <p class="price-hint">Admins do not rate the website.</p>
        @else
            <p class="price-hint">You can read everything without an account. To add your rating, <a href="{{ route('login') }}"><b>log in</b></a> or <a href="{{ route('register') }}"><b>sign up</b></a>.</p>
        @endif
    </section>
</main>
<footer>© 2026 RSYNC · Baguio City @include('partials.legal-links')</footer>
@endsection
