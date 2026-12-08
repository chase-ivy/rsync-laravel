{{--
    Top bar of the public pages (home, rooms, one room, how it works). Styles: resources/css/public-nav.css,
    behaviour (account menu, phone Menu): resources/js/public-nav.js. Links: App\Support\PublicNav.
    Desktop: a row of tabs (icon above the word). Phones: the same tabs at the bottom, plus "Menu" for the rest.
    Optional: $skipTo = id of the page's main content (adds a "Skip to ..." link, the first Tab stop), $skipLabel.
    Landlords, sublessors and tenants also get the Notices bell after the account button (partials/notice-bell).
--}}
@php
    $user = auth()->user();
    $nav = \App\Support\PublicNav::for($user);
    $here = fn (array $l) => $l['current'] ? ' aria-current="page"' : '';
    // "3 waiting" / "2 requests" after a link, for screen readers; the number itself is shown in a small badge.
    $countWord = fn (array $l) => ($l['countWord'] ?? ['request', 'requests'])[$l['count'] === 1 ? 0 : 1];
@endphp
@isset($skipTo)
<a class="pn-skip" href="#{{ $skipTo }}">{{ $skipLabel ?? 'Skip to content' }}</a>
@endisset
<header class="pn" data-public-nav>
    <div class="pn-row">
        <a class="pn-logo" href="{{ route('home') }}" aria-label="RSYNC home">RS<span>Y</span>NC</a>

        <nav class="pn-tabs-top" aria-label="Main">
            @foreach ($nav['main'] as $l)
                @if (! empty($l['children']))
                    {{-- A tab with a drop-down (landlord Repairs: New / In progress / Done). Opens like the account menu. --}}
                    <div class="pn-drop">
                        <button type="button" class="pn-tl" data-pn-toggle aria-expanded="false" aria-controls="pn-drop-{{ $l['key'] }}"{!! $here($l) !!}>
                            <i class="bx {{ $l['icon'] }}" aria-hidden="true"></i><span>{{ $l['label'] }}<i class="bx bx-chevron-down pn-caret" aria-hidden="true"></i></span>
                        </button>
                        <div class="pn-pop pn-drop-pop" id="pn-drop-{{ $l['key'] }}" hidden>
                            @foreach ($l['children'] as $c)
                                <a href="{{ $c['url'] }}"{!! $here($c) !!}><i class="bx {{ $c['icon'] }}" aria-hidden="true"></i>{{ $c['short'] }}@isset($c['count'])<span class="pn-count">{{ $c['count'] }}<span class="pn-sr"> {{ $countWord($c) }}</span></span>@endisset</a>
                            @endforeach
                        </div>
                    </div>
                @else
                    <a class="pn-tl" href="{{ $l['url'] }}"{!! $here($l) !!}><i class="bx {{ $l['icon'] }}" aria-hidden="true"></i>{{ $l['label'] }}@isset($l['count'])<span class="pn-badge">{{ $l['count'] }}<span class="pn-sr"> {{ $countWord($l) }}</span></span>@endisset</a>
                @endif
            @endforeach
        </nav>

        <div class="pn-right">
            @if ($user)
                <div class="pn-acct">
                    <button type="button" class="pn-acct-btn" data-pn-toggle aria-expanded="false" aria-controls="pn-acct-menu">
                        @include('partials.avatar', ['u' => $user, 'size' => 32])
                        <span class="pn-name">{{ \App\Support\PublicNav::shortName($user) }}</span>
                        <i class="bx bx-chevron-down" aria-hidden="true"></i>
                    </button>
                    <div class="pn-pop" id="pn-acct-menu" hidden>
                        <div class="pn-who"><b>{{ $user->name }}</b><span>{{ \App\Support\PublicNav::roleWord($user) }} · {{ $user->email }}</span></div>
                        @foreach ($nav['extra'] as $l)
                            <a href="{{ $l['url'] }}"{!! $here($l) !!}><i class="bx {{ $l['icon'] }}" aria-hidden="true"></i>{{ $l['label'] }}@isset($l['count'])<span class="pn-count">{{ $l['count'] }}<span class="pn-sr"> {{ $countWord($l) }}</span></span>@endisset</a>
                        @endforeach
                        <a href="{{ route('account') }}"><i class="bx bx-user" aria-hidden="true"></i>Account</a>
                        <hr>
                        {{-- Log out is a form (POST with the CSRF token), so a link on another site cannot log people out. --}}
                        <form method="POST" action="{{ route('logout') }}" class="pn-logout">@csrf<button type="submit"><i class="bx bx-log-out" aria-hidden="true"></i>Log out</button></form>
                    </div>
                </div>
                @if (in_array($nav['role'], ['landlord', 'tenant'], true))
                    @include('partials.notice-bell', ['user' => $user])
                @endif
                <a class="pn-phone-ava" href="{{ route('account') }}" aria-label="Account">@include('partials.avatar', ['u' => $user, 'size' => 40])</a>
            @else
                <a class="pn-btn pn-line pn-desk" href="{{ route('login') }}">Log in</a>
                <a class="pn-btn pn-amber" href="{{ route('register') }}">Sign up</a>
            @endif
        </div>
    </div>

    {{-- Phones: four tabs at the bottom; the last one opens the Menu with every page. --}}
    <nav class="pn-tabs" aria-label="Main (phone)">
        @foreach ($nav['tabs'] as $l)
            <a class="pn-tab" href="{{ $l['url'] }}"{!! $here($l) !!}><i class="bx {{ $l['icon'] }}" aria-hidden="true"></i>{{ $l['short'] }}@isset($l['count'])<span class="pn-badge">{{ $l['count'] }}<span class="pn-sr"> {{ $countWord($l) }}</span></span>@endisset</a>
        @endforeach
        <button type="button" class="pn-tab" data-pn-toggle aria-expanded="false" aria-controls="pn-sheet"><i class="bx bx-menu" aria-hidden="true"></i>Menu</button>
    </nav>

    <div class="pn-sheet" id="pn-sheet" role="dialog" aria-modal="true" aria-label="Menu" hidden>
        <div class="pn-sheet-head">
            <a class="pn-logo" href="{{ route('home') }}" aria-label="RSYNC home">RS<span>Y</span>NC</a>
            <button type="button" class="pn-close" data-pn-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
        </div>
        <div class="pn-sheet-body">
            @if ($user)
                <div class="pn-me">@include('partials.avatar', ['u' => $user, 'size' => 44])<div><b>{{ $user->name }}</b><span>{{ \App\Support\PublicNav::roleWord($user) }}</span></div></div>
            @endif
            @foreach ($nav['list'] as $group)
                @if (! $loop->first)<div class="pn-sep"></div>@endif
                @foreach ($group as $l)
                    <a class="pn-rowlink" href="{{ $l['url'] }}"{!! $here($l) !!}><i class="bx {{ $l['icon'] }} pn-lead" aria-hidden="true"></i>{{ $l['label'] }}@isset($l['count'])<span class="pn-count">{{ $l['count'] }}<span class="pn-sr"> {{ $countWord($l) }}</span></span>@endisset<i class="bx bx-chevron-right" aria-hidden="true"></i></a>
                @endforeach
            @endforeach
        </div>
        <div class="pn-sheet-foot">
            @if ($user)
                <form method="POST" action="{{ route('logout') }}" class="pn-logout-sheet">@csrf<button type="submit" class="pn-btn pn-line"><i class="bx bx-log-out" aria-hidden="true"></i>Log out</button></form>
            @else
                <a class="pn-btn pn-line" href="{{ route('login') }}">Log in</a>
                <a class="pn-btn pn-dark" href="{{ route('register') }}">Sign up</a>
            @endif
        </div>
    </div>

    @if ($user)
        {{-- "Log out?" question. Cancel goes back to this person's own dashboard (admin, landlord or tenant); Log out sends the form above. Without JavaScript the Log out forms still work directly. --}}
        <dialog class="pn-confirm" data-pn-logout-dialog data-home="{{ route($user->homeRoute()) }}" aria-labelledby="pn-confirm-title">
            <h2 id="pn-confirm-title">Log out?</h2>
            <p>You are logged in as {{ $user->email }}.</p>
            <div class="pn-confirm-actions">
                <button type="button" class="pn-btn pn-line" data-pn-logout-cancel>Cancel</button>
                <button type="button" class="pn-btn pn-dark" data-pn-logout-yes>Log out</button>
            </div>
        </dialog>
    @endif
</header>
