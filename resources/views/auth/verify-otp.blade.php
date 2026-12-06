@extends('layouts.auth')

@section('title', 'Enter your code')
@section('page', 'forgot')

@section('content')
<main id="main">
<div class="box">
    <div class="box-logo">RS<span>Y</span>NC</div>
    <div class="icon-wrap"><i class="bx bx-envelope"></i></div>
    <h1>Enter your code</h1>
    {{-- The same words whether or not the email has an account (nobody can use this page to find out). --}}
    <p class="sub">If <strong>{{ $email }}</strong> has an RSYNC account, we sent a 6-digit code to it. The code expires in 10 minutes. Check your spam folder too.</p>

    @if ($devOtp)
        {{-- Only on your own PC while emails go to the log file (the old app's "DEV FALLBACK"). --}}
        <div class="ok"><i class="bx bx-code-alt"></i>DEV: your code is <strong>{{ $devOtp }}</strong></div>
    @endif
    @if ($error)<div class="err">{{ $error }}</div>@endif

    <form method="POST" action="{{ route('password.otp.check') }}">
        @csrf
        <div class="field">
            <label for="otp">6-digit code</label>
            <div class="inp-wrap">
                <input type="text" id="otp" name="otp" class="otp-input" inputmode="numeric" pattern="\d{6}" maxlength="6" placeholder="••••••" autocomplete="one-time-code" required autofocus>
            </div>
        </div>
        <button class="btn-main">Verify</button>
        <a href="{{ route('password.request') }}" class="btn-back">Send a new code</a>
    </form>
</div>
</main>
@endsection