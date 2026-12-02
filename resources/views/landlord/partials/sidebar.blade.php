<a class="ld-skip" href="#main">Skip to content</a>
<aside class="ld-sidebar" id="landlord-sidebar" aria-label="Landlord menu" data-public-nav>
    <div class="ld-brand-row">
        <a class="ld-brand" href="{{ route('landlord.dashboard') }}" aria-label="RSYNC, landlord dashboard">RS<span>Y</span>NC</a>
        <button type="button" class="ld-close" data-landlord-menu-close aria-label="Close menu"><i class="bx bx-x" aria-hidden="true"></i></button>
    </div>
    <div class="ld-side-label">Workspace</div>
    <nav class="ld-links" aria-label="Landlord pages">
        <a href="{{ route('landlord.dashboard') }}" @if(request()->routeIs('landlord.dashboard')) aria-current="page" @endif><i class="bx bx-door-open" aria-hidden="true"></i><span>My rooms</span></a>
        <a href="{{ route('landlord.applicants') }}" @if(request()->routeIs('landlord.applicants')) aria-current="page" @endif><i class="bx bx-user-check" aria-hidden="true"></i><span>Applicants</span></a>
        <a href="{{ route('landlord.tenants') }}" @if(request()->routeIs('landlord.tenants')) aria-current="page" @endif><i class="bx bx-group" aria-hidden="true"></i><span>Tenants</span></a>
        <a href="{{ route('landlord.maintenance') }}" @if(request()->routeIs('landlord.maintenance')) aria-current="page" @endif><i class="bx bx-wrench" aria-hidden="true"></i><span>Repairs</span></a>
    </nav>
    <div class="ld-side-label ld-more-label">More</div>
    <nav class="ld-links ld-more-links" aria-label="Other landlord pages">
        <a href="{{ route('landlord.contract') }}" @if(request()->routeIs('landlord.contract', 'landlord.contracts.*')) aria-current="page" @endif><i class="bx bx-file" aria-hidden="true"></i><span>Rental contract</span></a>
    </nav>
    <div class="ld-side-bottom">
        <div class="ld-user">
            @include('partials.avatar', ['u' => auth()->user(), 'size' => 40])
            <span><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->role) }}</small></span>
        </div>
        <div class="ld-account-links">
            <a href="{{ route('account') }}"><i class="bx bx-user" aria-hidden="true"></i>Account</a>
            @include('partials.notice-bell', ['user' => auth()->user()])
            <a href="{{ route('logout') }}"><i class="bx bx-log-out" aria-hidden="true"></i>Log out</a>
        </div>
    </div>
</aside>
<div class="ld-scrim" data-landlord-menu-close></div>
<div class="ld-mobilebar">
    <button type="button" class="ld-open" data-landlord-menu-open aria-controls="landlord-sidebar" aria-expanded="false"><i class="bx bx-menu" aria-hidden="true"></i>Menu</button>
    <span>{{ request()->routeIs('landlord.dashboard') ? 'My rooms' : (request()->routeIs('landlord.applicants') ? 'Applicants' : (request()->routeIs('landlord.tenants') ? 'Tenants' : (request()->routeIs('landlord.maintenance') ? 'Repairs' : 'Rental contract'))) }}</span>
</div>
