{{--
    The tenant's pages: My room, Payment, Payment history, Maintenance request, Your repairs, Applications.
    Each page shows only its own content; the left panel here links them (laptops: fixed down the left side,
    phones and tablets: a slide-in panel behind the Menu button).
    A page fills: title, page (its content) and optionally after (windows after <main>).
    Styles: resources/css/tenant-dashboard.css. Script: resources/js/tenant-dashboard.js.
--}}
@extends('layouts.public', ['css' => 'resources/css/tenant-dashboard.css', 'js' => 'resources/js/tenant-dashboard.js'])

@section('fonts')
@include('partials.fonts', ['family' => 'Archivo:wdth,wght@62..125,100..900&family=Syne:wght@800'])
@endsection

@push('head')
@vite('resources/css/chat.css')
{{-- Fold the menu right away (before the page script loads) so the page does not jump. --}}
<script>document.documentElement.classList.add('js');try{if(localStorage.getItem('rsync-side-collapsed')==='1')document.documentElement.classList.add('side-collapsed');}catch(e){}</script>
@endpush

@section('content')
@php
    $openRequests = $openRequests ?? 0;
    $pendingApps = $pendingApps ?? 0;
    $msg = $msg ?? null;
    $isErr = $isErr ?? false;
    $me = auth()->user();
    // The left panel: one link per page. A number shows what is waiting there.
    $menu = [
        ['route' => 'tenant.dashboard', 'label' => 'My room', 'icon' => 'bx-door-open'],
        ['route' => 'tenant.payments', 'label' => 'Payment', 'icon' => 'bx-wallet'],
        ['route' => 'tenant.payment-history', 'label' => 'Payment history', 'icon' => 'bx-receipt'],
        ['route' => 'tenant.bills', 'label' => 'Bills & due dates', 'icon' => 'bx-calendar'],
        ['route' => 'tenant.maintenance', 'label' => 'Maintenance request', 'icon' => 'bx-wrench'],
        ['route' => 'tenant.repairs', 'label' => 'Your repairs', 'icon' => 'bx-list-check', 'count' => $openRequests, 'word' => 'open'],
        ['route' => 'tenant.applications', 'label' => 'Applications', 'icon' => 'bx-file', 'count' => $pendingApps, 'word' => 'waiting'],
    ];
@endphp

<a class="skip" href="#main">Skip to content</a>

{{-- Phones and tablets: a slim top bar. The Menu button slides the menu in from the left. --}}
<header class="topbar">
    <a class="wordmark" href="{{ route('tenant.dashboard') }}" aria-label="RSYNC, my room">RS<em>Y</em>NC</a>
    <button type="button" class="menu-btn" data-menu-open aria-controls="td-menu" aria-expanded="false">
        <i class="bx bx-menu" aria-hidden="true"></i><span>Menu</span>
        @if ($openRequests + $pendingApps)<b class="count" aria-label="{{ $openRequests + $pendingApps }} to check">{{ $openRequests + $pendingApps }}</b>@endif
    </button>
</header>

<div class="scrim" data-menu-close></div>

{{-- The menu: fixed down the left side on laptops, a slide-in panel on phones and tablets. --}}
<aside class="side" id="td-menu" aria-label="Menu">
    <div class="side-top">
        <a class="wordmark" href="{{ route('tenant.dashboard') }}" aria-label="RSYNC, my room">RS<em>Y</em>NC</a>
        {{-- Laptops: folds the menu to a slim strip of icons. Phones and tablets: slides the menu away. --}}
        <button type="button" class="side-toggle" data-side-toggle aria-controls="td-menu" aria-expanded="true" aria-label="Collapse menu" title="Collapse menu"><i class="bx bx-chevrons-left" aria-hidden="true"></i></button>
    </div>

    <nav class="tabs" aria-label="Tenant pages">
        @foreach ($menu as $item)
            <a href="{{ route($item['route']) }}" data-tip="{{ $item['label'] }}" @if (request()->routeIs($item['route'])) aria-current="page" @endif>
                <i class="bx {{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['label'] }}</span>
                @if (! empty($item['count']))<b class="count" aria-label="{{ $item['count'] }} {{ $item['word'] }}">{{ $item['count'] }}</b>@endif
            </a>
        @endforeach
    </nav>

    <div class="acct" id="td-account">
        <div class="acct-me">
            @include('partials.avatar', ['u' => $me, 'size' => 36])
            <div><strong>{{ $me->name }}</strong><span>{{ $me->email }}</span></div>
        </div>
        <a href="{{ route('rooms.index') }}" data-tip="Find a room"><i class="bx bx-search" aria-hidden="true"></i><span>Find a room</span></a>
        <a href="{{ route('account') }}" data-tip="Account"><i class="bx bx-user" aria-hidden="true"></i><span>Account</span></a>
        <a href="{{ route('logout') }}" data-tip="Log out"><i class="bx bx-log-out" aria-hidden="true"></i><span>Log out</span></a>
    </div>
</aside>

@include('partials.verify-banner')

<main id="main" class="wrap">
    {{-- The one-time message a form leaves behind ("err:..." = red). --}}
    @if ($msg)<div class="toast {{ $isErr ? 'err' : '' }}">{{ $msg }}</div>@endif

    @yield('page')

    <footer class="foot">RS<em>Y</em>NC, boarding houses in Baguio City. © 2026</footer>
</main>

@yield('after')

{{-- Messages with the landlord: My room (the contract) and Applications. --}}
@include('partials.chat-dialog', ['side' => 'tenant'])
@endsection
