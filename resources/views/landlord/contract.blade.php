@extends('layouts.public', ['css' => 'resources/css/landlord-dashboard.css', 'js' => 'resources/js/contract-format.js'])

@section('title', 'Contract format · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')

<main id="main" class="wrap" tabindex="-1">
    <div class="top-bar">
        <h1>Contract format</h1>
        <p class="c-intro">Every new tenant you add gets a contract with these terms. Contracts you already made keep their own terms; change one with "Edit contract" on the Tenants page.</p>
    </div>

    @if ($msg)<div class="toast {{ $isErr ? 'err' : '' }}">{{ $msg }}</div>@endif
    @if ($errors->any())<div class="toast err">Please check the fields marked below.</div>@endif
    @if ($standard)
        <div class="toast">The boxes now show the standard format. Click "Save contract format" to keep it.</div>
    @elseif (! $hasTemplate)
        <div class="toast">You are using the standard format. Change anything you like and save it as your own.</div>
    @endif

    <form method="POST" action="{{ route('landlord.contract.save') }}" class="c-card">
        @csrf
        @include('partials.contract-fields', ['terms' => $terms, 'suggest' => true, 'rents' => $rents])

        {{-- One main button; Preview is a plain button (UI review 7). --}}
        <div class="c-actions">
            <button type="submit" class="btn btn-dark">Save contract format</button>
            <a href="{{ route('landlord.contract.preview') }}" class="btn btn-line" target="_blank" rel="noopener">Preview contract<span class="sr"> (opens in a new tab)</span></a>
            <a href="{{ route('landlord.contract', ['standard' => 1]) }}" class="btn btn-ghost" data-confirm="Replace the boxes with the standard format? Nothing is saved until you click Save.">Reset to the standard format</a>
            <span class="c-live-count" data-live-count aria-live="polite"></span>
            @if ($savedAt)<span class="t-sub">Last saved {{ $savedAt->format('M j, Y g:i A') }}</span>@endif
        </div>
    </form>
</main>
@endsection
