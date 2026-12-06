@extends('layouts.auth')

@section('title', 'Log out')
@section('page', 'forgot')

{{-- GET /logout (old links): logging out needs a form with the CSRF token, so another site cannot log people out. --}}
@section('content')
<main id="main">
<form method="POST" action="{{ route('logout') }}" class="box">
    @csrf
    <div class="box-logo">RS<span>Y</span>NC</div>
    <h1>Log out?</h1>
    <p class="sub">You are logged in as {{ auth()->user()->email }}.</p>
    <button type="submit" class="btn-main">Log out</button>
    <div class="foot"><a href="{{ route(auth()->user()->homeRoute()) }}">Stay logged in</a></div>
</form>
</main>
@endsection
