@extends('layouts.auth')

@section('title', 'Log out')
@section('page', 'forgot')

{{-- Asks before ending the session. Cancel goes back to the person's own page. Logging out is a POST (see routes/web.php). --}}
@section('content')
<div class="box">
    <div class="box-logo">RS<span>Y</span>NC</div>
    <div class="icon-wrap"><i class="bx bx-log-out" aria-hidden="true"></i></div>
    <h2>Log out of RSYNC?</h2>
    <p class="sub">You will need to log in again to see your room, rent and messages.</p>

    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn-main">Yes, log out</button>
        <a href="{{ route($backRoute) }}" class="btn-back">← Cancel and go back</a>
    </form>
</div>
@endsection
