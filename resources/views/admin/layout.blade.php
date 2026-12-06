{{--
    Every admin page (Phase A): the shared top bar (partials/public-nav with the admin tabs and counts), the email
    reminder, the one-time message, and the footer. Styles: resources/css/admin.css (builds on the landlord pages).
    A page fills: title and page. $msg / $isErr come from AdminQueues::flash() when the page has forms.
--}}
@extends('layouts.public', ['css' => 'resources/css/admin.css', 'js' => 'resources/js/public-nav.js'])

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap adm" tabindex="-1">
    @if (! empty($msg))
        <div class="flash {{ ! empty($isErr) ? 'err' : '' }}" role="{{ ! empty($isErr) ? 'alert' : 'status' }}">
            <i class="bx {{ ! empty($isErr) ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i>
            <p>{{ $msg }}</p>
        </div>
    @endif
    @yield('page')
</main>
<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    @include('partials.legal-links')
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>
@endsection
