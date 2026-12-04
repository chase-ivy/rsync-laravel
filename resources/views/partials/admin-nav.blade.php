{{-- Top bar for every admin page. The current page's link is highlighted. --}}
<nav>
    <span>RS<em>Y</em>NC</span>
    <div class="nav-links">
        <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Platform overview</a>
        <a href="{{ route('admin.messages') }}" class="{{ request()->routeIs('admin.messages') ? 'active' : '' }}">Moderation</a>
    </div>
</nav>
@include('partials.verify-banner')