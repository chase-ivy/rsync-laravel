{{--
    The tenant's pages (My room, Payments, Repairs, Applications): the shared top bar with the tenant tabs and
    the Notices bell (partials/public-nav), the email reminder, the one-time message and the footer.
    Styles: resources/css/tenant-dashboard.css (builds on the landlord pages). Script: resources/js/tenant-dashboard.js.
    A page fills: title, content, and optionally head (extra <head> lines) and after (windows after <main>).
--}}
@extends('layouts.public', ['css' => 'resources/css/tenant-dashboard.css', 'js' => $js ?? 'resources/js/tenant-dashboard.js'])

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@push('head')
@vite('resources/css/chat.css')
@yield('head')
@endpush

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap" tabindex="-1">
    @yield('page')
</main>
<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    @include('partials.legal-links')
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>
@yield('after')
@endsection
