@extends('layouts.public', ['css' => 'resources/css/info.css', 'js' => 'resources/js/public-nav.js'])

@section('title', 'How it works · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@section('content')
@include('partials.public-nav')

<main class="info">
    <header class="info-head">
        <h1>How RSYNC works</h1>
        <p>Boarding houses and bed spaces in Baguio City. Searching is free.</p>
    </header>

    <section class="info-sec" aria-labelledby="h-tenants">
        <h2 id="h-tenants"><i class="bx bx-search" aria-hidden="true"></i> Looking for a room</h2>
        <ol class="steps">
            <li><span class="num" aria-hidden="true">1</span><div><h3>Find a room</h3><p>Search the map or the list. Choose an area, a room type, and how much you can pay a month.</p></div></li>
            <li><span class="num" aria-hidden="true">2</span><div><h3>Apply</h3><p>Make a free account and press <b>Apply</b> on the room. The landlord says yes or no, and you can see it under <b>Applications</b>.</p></div></li>
            <li><span class="num" aria-hidden="true">3</span><div><h3>Sign and move in</h3><p>Read your rental contract and accept it online. After that, record your rent payments and ask for repairs from <b>My room</b>.</p></div></li>
        </ol>
        <a class="info-btn dark" href="{{ route('rooms.index') }}">Find a room</a>
    </section>

    <section class="info-sec" id="landlords" aria-labelledby="h-landlords">
        <h2 id="h-landlords"><i class="bx bx-building-house" aria-hidden="true"></i> Renting out rooms</h2>
        <ol class="steps">
            <li><span class="num" aria-hidden="true">1</span><div><h3>Sign up and send your permits</h3><p>Choose <b>I rent out rooms</b> and a plan (Starter is free for one room). Then upload your business permit, fire safety certificate and sanitary permit on your Account page.</p></div></li>
            <li><span class="num" aria-hidden="true">2</span><div><h3>List your rooms</h3><p>Add photos, the price, what is included, and a pin on the map.</p></div></li>
            <li><span class="num" aria-hidden="true">3</span><div><h3>Choose tenants and keep records</h3><p>See who applied, give them a room with a contract, confirm rent payments and follow repair requests.</p></div></li>
        </ol>
        @guest
            <a class="info-btn amber" href="{{ route('register', ['role' => 'landlord']) }}">I rent out rooms: sign up</a>
            <a class="info-link" href="{{ route('home') }}#plans">See the plans and prices</a>
        @endguest
    </section>
</main>

@include('partials.public-footer')
@endsection
