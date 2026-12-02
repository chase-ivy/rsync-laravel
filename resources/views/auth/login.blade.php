@extends('layouts.auth')

@section('title', 'Log in')
@section('page', 'login')

{{-- Left side: just a picture. To change it, put your own image in public/brand/
     named login.jpg (or .jpeg / .png / .webp). Until then the old photo is used. --}}
@php
    $loginPhoto = null;
    foreach (['jpg', 'jpeg', 'png', 'webp'] as $ext) {
        if (is_file(public_path("brand/login.$ext"))) {
            $loginPhoto = asset("brand/login.$ext") . '?v=' . filemtime(public_path("brand/login.$ext"));
            break;
        }
    }

    // The three spots on the picture. A number is only shown when it says something (3 or more);
    // otherwise that spot gets a plain, true line about RSYNC instead. Never a made-up number.
    $rooms = (int) ($stats['rooms'] ?? 0);
    $areas = (int) ($stats['areas'] ?? 0);
    $posterStats = [
        $rooms >= 3
            ? ['num' => $rooms, 'text' => 'rooms with a free slot right now']
            : ['line' => 'Boarding houses and bed spaces in Baguio'],
        $rooms > 0 && $stats['lowest'] !== null
            ? ['num' => '₱' . number_format($stats['lowest'], 0), 'text' => 'lowest rent per person a month']
            : ['line' => 'Set a viewing time with the landlord'],
        $areas >= 3
            ? ['num' => $areas, 'text' => 'barangays around Baguio']
            : ['line' => 'Pay and track rent in one place'],
    ];
@endphp
@if ($loginPhoto)
    @section('photo', $loginPhoto)
@else
    {{-- Start the default photo (set in auth.css) together with the CSS instead of after it. --}}
    @push('head')
<link rel="preload" as="image" href="https://images.unsplash.com/photo-1505691938895-1758d7feb511?auto=format&amp;w=1600&amp;q=80" media="(min-width: 861px)">
    @endpush
@endif
@section('photo_only', '1')

{{-- On the picture: a big headline and three spots (live numbers or plain lines). --}}
@section('photo_extra')
    <div class="photo-poster">
        <p class="poster-title">Back up the hill, back <span>home.</span></p>
        <ul class="photo-stats" aria-label="About RSYNC right now">
            @foreach ($posterStats as $s)
                @if (isset($s['num']))
                <li><b>{{ $s['num'] }}</b><span>{{ $s['text'] }}</span></li>
                @else
                <li class="is-line"><span>{{ $s['line'] }}</span></li>
                @endif
            @endforeach
        </ul>
    </div>
@endsection

@section('content')
<main class="signin">
    <div class="signin-top">
        <a href="{{ route('home') }}" class="box-logo" aria-label="RSYNC home">RS<span>Y</span>NC</a>
        <a href="{{ route('home') }}" class="back-link">Back to home</a>
    </div>

    <form method="POST" action="{{ route('login.attempt') }}" class="signin-form">
        @csrf
        <h1>Log in</h1>
        <p class="sub">Log in to see your room, rent and messages.</p>

        @if ($resetMsg)<div class="ok" role="status"><i class="bx bx-check-circle" aria-hidden="true"></i>{{ $resetMsg }}</div>@endif

        @if ($loginError)
        <div class="login-error" id="login-error" role="alert" @if ($lockSeconds) data-lock-seconds="{{ $lockSeconds }}" @endif>
            <i class="bx bx-error-circle" aria-hidden="true"></i>
            <p>{{ $loginError }}</p>
        </div>
        @endif

        <div class="field">
            <label for="email">Email</label>
            <div class="inp-wrap">
                <input type="email" id="email" name="email" value="{{ $email }}" autocomplete="email" placeholder="you@example.com" required
                    @if ($loginError) aria-invalid="true" aria-describedby="login-error" @endif>
                <i class="bx bx-envelope" aria-hidden="true"></i>
            </div>
        </div>

        <div class="field">
            <label for="pw">Password</label>
            <div class="inp-wrap">
                <input type="password" id="pw" name="password" placeholder="Your password" autocomplete="current-password" required
                    @if ($loginError) aria-invalid="true" aria-describedby="login-error" autofocus @endif>
                <button type="button" class="pw-toggle" onclick="togglePw(this)" aria-label="Show password" aria-pressed="false" aria-controls="pw">
                    <i class="bx bx-show" aria-hidden="true"></i>
                </button>
            </div>
        </div>

        <div class="login-row">
            <label class="keep"><input type="checkbox" name="remember" value="1" @checked(old('remember', request('remember')))> Keep me logged in</label>
            <a class="forgot-link" href="{{ route('password.request') }}">Forgot password?</a>
        </div>

        <button type="submit" class="btn-main" name="login">Log in</button>

        <p class="foot">Don't have an account? <a href="{{ route('register') }}">Create one</a></p>
    </form>
</main>
@endsection
