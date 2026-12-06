@extends('layouts.public', ['css' => 'resources/css/rooms.css', 'js' => 'resources/js/rooms.js'])

@section('title', 'Rooms · RSYNC')

@if ($hasPins)
@push('head')
@include('partials.leaflet')
@endpush
@endif

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;700'])
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
<main id="main">

<header class="page-hero">
    <div class="page-hero-inner">
        <div class="page-hero-text">
            <h1>All rooms</h1>
            <p>Boarding houses and bed spaces in Baguio City</p>
        </div>
        @include('partials.room-filters', ['action' => route('rooms.index')])
    </div>
</header>

@include('partials.room-browse', [
    'baseUrl' => route('rooms.index'),
])

</main>
@include('partials.public-footer')
@endsection
