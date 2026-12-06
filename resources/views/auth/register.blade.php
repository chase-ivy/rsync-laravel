@extends('layouts.auth')

@section('title', 'Register')
@section('page', 'register')

@section('hero')
    <h2>Find a room in Baguio</h2>
    <p>Rooms and bed spaces from landlords whose permits we checked.</p>
@endsection

@section('content')
<main id="main">
{{-- novalidate: auth.js shows our own messages under each field; the server checks everything again. --}}
<form method="POST" action="{{ route('register.store') }}" class="box" data-validate novalidate>
    @csrf
    <div class="box-logo">RS<span>Y</span>NC</div>
    <h1>Create account</h1>
    <p class="sub">Join RSYNC and manage your boarding experience. You can add your name and other details after verifying your email.</p>

    @if (!empty($error))
        <div class="err">{{ $error }}</div>
    @endif

    @php $bad = fn (string $f) => ($errorField ?? '') === $f ? ' invalid' : ''; @endphp
    <div class="field{{ $bad('email') }}">
        <label for="email">Email</label>
        <div class="inp-wrap">
            <input type="email" id="email" name="email" placeholder="name@gmail.com" required autocomplete="email" value="{{ request('email', '') }}">
            <i class="bx bx-envelope"></i>
        </div>
        <p class="f-msg" data-msg-for="email"></p>
    </div>

    <div class="field{{ $bad('password') }}">
        <label for="pw">Password</label>
        <div class="inp-wrap">
            <input type="password" id="pw" name="password" placeholder="••••••••" minlength="8" required autocomplete="new-password">
            <button type="button" class="pw-toggle" data-pw-toggle aria-label="Show password" aria-pressed="false" aria-controls="pw"><i class="bx bx-show" aria-hidden="true"></i></button>
        </div>
        <ul class="pw-rules" data-pw-rules aria-live="polite">
            <li data-rule="length"><i class="bx bx-circle"></i> At least 8 characters</li>
            <li data-rule="upper"><i class="bx bx-circle"></i> An uppercase letter (A–Z)</li>
            <li data-rule="lower"><i class="bx bx-circle"></i> A lowercase letter (a–z)</li>
            <li data-rule="number"><i class="bx bx-circle"></i> A number (0–9)</li>
        </ul>
        <p class="f-msg" data-msg-for="password"></p>
    </div>

    <div class="field">
        <label for="password_confirmation">Confirm password</label>
        <div class="inp-wrap">
            <input type="password" id="password_confirmation" name="password_confirmation" placeholder="••••••••" minlength="8" required autocomplete="new-password">
            <i class="bx bx-lock-alt"></i>
        </div>
        <p class="f-msg" data-msg-for="password_confirmation"></p>
    </div>

    @if ($lockedPlan)
    {{-- Came from a pricing button on the home page: plan and role are already chosen. --}}
    <div class="field">
        <label>Selected plan</label>
        <div class="inp-wrap plan-chip">{{ $lockedPlan }}</div>
        <input type="hidden" name="plan" value="{{ $lockedPlan }}">
        <input type="hidden" name="plan_locked" value="1">
    </div>
    <div class="field">
        <label>Signing up as</label>
        <div class="inp-wrap plan-chip">Someone who rents out rooms</div>
        <input type="hidden" name="role" value="landlord">
    </div>
    @else
    {{-- Two big choices (plain words) instead of a "Role" dropdown. Sublessors are landlords who rent out rooms
         they don't own: a smaller third choice under "I rent out rooms". Same field: role = tenant / landlord / sublessor. --}}
    <fieldset class="field role-field{{ $bad('role') }}">
        <legend>What do you want to do?</legend>
        <div class="role-choices">
            <label class="role-card">
                <input type="radio" name="role" value="tenant" required{{ $selectedRole === 'tenant' ? ' checked' : '' }}>
                <i class="bx bx-search role-ico" aria-hidden="true"></i>
                <span><b>I'm looking for a room</b><small>Find and rent a room or bed space</small></span>
            </label>
            <label class="role-card">
                <input type="radio" name="role" value="landlord"{{ $selectedRole === 'landlord' ? ' checked' : '' }}>
                <i class="bx bx-building-house role-ico" aria-hidden="true"></i>
                <span><b>I rent out rooms</b><small>List rooms, choose tenants, keep records</small></span>
            </label>
        </div>
        <label class="role-sub">
            <input type="radio" name="role" value="sublessor"{{ $selectedRole === 'sublessor' ? ' checked' : '' }}>
            <span>I rent out rooms I don't own (sublessor)</span>
        </label>
        <p class="f-msg" data-msg-for="role"></p>
    </fieldset>

    {{-- Shown only for Landlord / Sublessor (auth.js shows and hides it when the role changes). --}}
    @php $needsPlan = in_array($selectedRole, ['landlord', 'sublessor'], true); @endphp
    <div class="field{{ $bad('plan') }}" id="plan-field"{{ $needsPlan ? '' : ' hidden' }}>
        <label for="plan">Plan</label>
        <div class="inp-wrap">
            <select name="plan" id="plan" {{ $needsPlan ? 'required' : 'disabled' }}>
                <option value="" disabled {{ $selectedPlan === '' ? 'selected' : '' }}>Choose a plan</option>
                <option value="Starter"      {{ $selectedPlan === 'Starter' ? 'selected' : '' }}>Starter, free</option>
                <option value="Professional" {{ $selectedPlan === 'Professional' ? 'selected' : '' }}>Professional, ₱399 a month</option>
                <option value="Enterprise"   {{ $selectedPlan === 'Enterprise' ? 'selected' : '' }}>Enterprise, ₱699 a month</option>
            </select>
            <i class="bx bx-chevron-down"></i>
        </div>
        <p class="f-msg" data-msg-for="plan"></p>
    </div>
    @endif

    {{-- Data Privacy Act: required, never ticked in advance. What was agreed and when is saved on the account. --}}
    <div class="field consent{{ $bad('agree') }}">
        <label class="consent-row">
            <input type="checkbox" name="agree" value="1" required>
            <span>I have read and agree to the <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms and conditions<span class="sr"> (opens in a new tab)</span></a> and the <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacy notice<span class="sr"> (opens in a new tab)</span></a>.</span>
        </label>
        <p class="f-msg" data-msg-for="agree"></p>
    </div>

    <button class="btn-main" name="register">Create account</button>

    <div class="foot">Already have an account? <a href="{{ route('login') }}">Log in</a></div>
</form>
</main>
@endsection
