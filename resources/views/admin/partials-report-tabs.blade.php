{{-- The two kinds of reports, as tabs above the list (Reports in the top bar opens the first). --}}
<nav aria-label="Kinds of reports">
    <ul class="chips">
        <li><a href="{{ route('admin.reports') }}" @if (request()->routeIs('admin.reports')) aria-current="page" @endif>Listings and landlords</a></li>
        <li><a href="{{ route('admin.messages') }}" @if (request()->routeIs('admin.messages')) aria-current="page" @endif>Messages</a></li>
    </ul>
</nav>
