@extends('layouts.public', ['css' => 'resources/css/tenant-dashboard.css', 'js' => 'resources/js/tenant-dashboard.js'])

@section('title', 'My room · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Archivo:wdth,wght@62..125,100..900&family=Syne:wght@800'])
@endsection

@push('head')
@vite('resources/css/chat.css')
{{-- Hide the other sections right away (before the page script loads) so the page does not jump. --}}
<script>document.documentElement.classList.add('js');try{if(localStorage.getItem('rsync-side-collapsed')==='1')document.documentElement.classList.add('side-collapsed');}catch(e){}</script>
@endpush

@section('content')
@php
    $me = auth()->user();
    $now = now('Asia/Manila');
    $hour = (int) $now->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::of($me->name)->explode(' ')->first();
    $openRequests = $maintenance->whereIn('status', ['Pending', 'In Progress'])->count();
    $latestRequest = $maintenance->firstWhere('status', 'In Progress') ?? $maintenance->firstWhere('status', 'Pending') ?? $maintenance->first();
    $lastPayment = $payments->first();
    $latestApp = $applications->first();
    $pendingApps = $applications->where('status', 'Pending')->count();
    $badge = ['Pending' => 'badge-pend', 'In Progress' => 'badge-prog', 'Completed' => 'badge-av', 'Verified' => 'badge-av', 'Rejected' => 'badge-bad', 'Cancelled' => 'badge-off'];
    $peso = fn ($v) => '₱' . number_format((float) $v, 2);
    $firstBooking = $bookings->first();
@endphp

{{-- "Updates" card: under the room card, or in the side column when there is no room to show. --}}
@php $glanceInSide = $bookings->isEmpty(); @endphp
@section('glance')
                <div class="card glance">
                    <h3 class="card-title">Updates</h3>
                    <div class="glance-rows">
                    <a class="glance-row" href="#maintenance" data-panel-link="maintenance">
                        <i class="bx bx-wrench" aria-hidden="true"></i>
                        <span class="glance-text">
                            <strong>Repairs</strong>
                            <span>{{ $latestRequest ? \Illuminate\Support\Str::limit($latestRequest->description, 42) : 'No requests sent' }}</span>
                        </span>
                        @if ($latestRequest)<span class="badge {{ $badge[$latestRequest->status] ?? '' }}">{{ $latestRequest->status }}</span>@endif
                    </a>
                    <a class="glance-row" href="#payments" data-panel-link="payments">
                        <i class="bx bx-wallet" aria-hidden="true"></i>
                        <span class="glance-text">
                            <strong>Payments</strong>
                            <span>{{ $lastPayment ? 'Last: ' . $peso($lastPayment->amount) . ' on ' . $lastPayment->date?->format('M j') : 'No payments recorded' }}</span>
                        </span>
                        @if ($lastPayment)<span class="badge {{ $badge[$lastPayment->status] ?? '' }}">{{ $lastPayment->status }}</span>@endif
                    </a>
                    <a class="glance-row" href="#applications" data-panel-link="applications">
                        <i class="bx bx-file" aria-hidden="true"></i>
                        <span class="glance-text">
                            <strong>Applications</strong>
                            <span>{{ $latestApp ? $latestApp->room_name . ($latestApp->isActive() && $latestApp->viewing_status === 'confirmed' && ! $latestApp->viewingIsPast() ? ' · viewing ' . $latestApp->viewing_at->format('M j, g:i A') : '') : 'None sent' }}</span>
                        </span>
                        @if ($latestApp)<span class="badge {{ $badge[$latestApp->status] ?? '' }}">{{ \App\Models\RoomApplication::statusWord($latestApp->status) }}</span>@endif
                    </a>
                    </div>
                </div>
@endsection

<a class="skip" href="#main">Skip to content</a>

{{-- Phones and tablets: a slim top bar. The Menu button slides the menu in from the left. --}}
<header class="topbar">
    <a class="wordmark" href="#overview" data-panel-link="overview" aria-label="RSYNC, my room">RS<em>Y</em>NC</a>
    <button type="button" class="menu-btn" data-menu-open aria-controls="td-menu" aria-expanded="false">
        <i class="bx bx-menu" aria-hidden="true"></i><span>Menu</span>
        @if ($openRequests + $pendingApps)<b class="count" aria-label="{{ $openRequests + $pendingApps }} to check">{{ $openRequests + $pendingApps }}</b>@endif
    </button>
</header>

<div class="scrim" data-menu-close></div>

{{-- The menu: fixed down the left side on laptops, a slide-in panel on phones and tablets. --}}
<aside class="side" id="td-menu" aria-label="Menu">
    <div class="side-top">
        <a class="wordmark" href="#overview" data-panel-link="overview" aria-label="RSYNC, my room">RS<em>Y</em>NC</a>
        {{-- Laptops: folds the menu to a slim strip of icons. Phones and tablets: slides the menu away. --}}
        <button type="button" class="side-toggle" data-side-toggle aria-controls="td-menu" aria-expanded="true" aria-label="Collapse menu" title="Collapse menu"><i class="bx bx-chevrons-left" aria-hidden="true"></i></button>
    </div>

    <nav class="tabs" aria-label="Dashboard sections">
        <a href="#overview" data-panel-link="overview" data-tip="My room"><i class="bx bx-door-open" aria-hidden="true"></i><span>My room</span></a>
        <a href="#payments" data-panel-link="payments" data-tip="Payments"><i class="bx bx-wallet" aria-hidden="true"></i><span>Payments</span></a>
        <a href="#maintenance" data-panel-link="maintenance" data-tip="Repairs"><i class="bx bx-wrench" aria-hidden="true"></i><span>Repairs</span>@if ($openRequests)<b class="count" aria-label="{{ $openRequests }} open">{{ $openRequests }}</b>@endif</a>
        <a href="#applications" data-panel-link="applications" data-tip="Applications"><i class="bx bx-file" aria-hidden="true"></i><span>Applications</span>@if ($pendingApps)<b class="count" aria-label="{{ $pendingApps }} waiting">{{ $pendingApps }}</b>@endif</a>
    </nav>

    <div class="acct" id="td-account">
        <div class="acct-me">
            @include('partials.avatar', ['u' => $me, 'size' => 36])
            <div><strong>{{ $me->name }}</strong><span>{{ $me->email }}</span></div>
        </div>
        <a href="{{ route('account') }}" data-tip="Account"><i class="bx bx-user" aria-hidden="true"></i><span>Account</span></a>
        <a href="{{ route('rooms.index') }}" data-tip="Browse Rooms"><i class="bx bx-search" aria-hidden="true"></i><span>Browse Rooms</span></a>
        <a href="{{ route('logout') }}" data-tip="Logout"><i class="bx bx-log-out" aria-hidden="true"></i><span>Logout</span></a>
    </div>
</aside>

@include('partials.verify-banner')

<main id="main" class="wrap">
    <div class="hello">
        <h1><span class="sr-only">Your Dashboard: </span>{{ $greeting }}, {{ $firstName }}</h1>
        <p>{{ $now->format('l, F j') }} in Baguio</p>
    </div>

    @if ($msg)<div class="toast {{ $isErr ? 'err' : '' }}">{{ $msg }}</div>@endif

    {{-- ───────── My room ───────── --}}
    <section class="panel-sec" id="overview" data-panel="overview" aria-labelledby="h-overview">
        <h2 id="h-overview" class="sr-only">My room</h2>

        <div class="ov">
            <div class="ov-main">
                @forelse ($bookings as $b)
                    @php
                        $start = $b->start_date;
                        $end = $b->end_date;
                        $days = (int) round(($end->getTimestamp() - $start->getTimestamp()) / 86400);
                        $stay = $b->stayStatus($now);
                        // Before the stay starts: "Starts in 3 days"; during it: "12 days left of 31" (never more than the total).
                        $left = min($days, max(0, (int) $now->copy()->startOfDay()->diffInDays($end->copy()->startOfDay(), false)));
                        $stayNote = $stay['state'] === 'upcoming' ? $stay['words'] : $left . ' ' . ($left === 1 ? 'day' : 'days') . ' left of ' . $days;
                    @endphp
                    <article class="room-sum">
                        <div class="rs-head">
                            <div>
                                <h3>{{ $b->room->room_name }}</h3>
                                @if ($b->room->address)<p class="rs-addr"><i class="bx bx-map" aria-hidden="true"></i>{{ $b->room->address }}</p>@endif
                            </div>
                            <span class="rs-live">{{ $stay['state'] === 'upcoming' ? 'Starts soon' : 'Renting now' }}</span>
                        </div>

                        <dl class="rs-grid">
                            <div><dt>Rent</dt><dd>{{ $peso($b->monthly_rent ?? $b->room->price) }} <small>a month</small></dd></div>
                            <div class="rs-wide"><dt>Stay</dt><dd>{{ $start->format('M d, Y') }} to {{ $end->format('M d, Y') }} <small>{{ $stayNote }}</small></dd></div>
                            <div><dt>Sharing</dt><dd>{{ (int) $b->room->current_occupants }} of {{ (int) $b->room->max_occupants }} <small>occupants</small></dd></div>
                        </dl>

                        <div class="rs-foot">
                            @if ($b->isAccepted())
                                <span class="rs-ok"><i class="bx bx-check-circle" aria-hidden="true"></i>Contract accepted</span>
                                <a href="{{ route('contracts.show', $b->tenant_id) }}" class="btn btn-line btn-sm" target="_blank" rel="noopener"><i class="bx bx-file" aria-hidden="true"></i>View contract</a>
                            @else
                                <a href="{{ route('contracts.show', $b->tenant_id) }}" class="btn btn-sun" target="_blank" rel="noopener">Review and accept your contract</a>
                            @endif
                            {{-- The conversation with the landlord during the stay (the application's messages are linked inside). --}}
                            @include('partials.chat-button', [
                                'chatApp' => 't' . $b->tenant_id, 'chatName' => $b->room->owner?->name ?? 'The landlord', 'chatRoom' => $b->room->room_name,
                                'chatUnread' => (int) ($unreadTenancy[$b->tenant_id] ?? 0),
                                'chatLabel' => 'Message landlord', 'chatSr' => 'about ' . $b->room->room_name,
                                'chatClass' => 'btn btn-line',
                            ])
                        </div>
                    </article>
                @empty
                    <article class="room-sum">
                        <h3>No room yet</h3>
                        <p class="rs-lead">You are not renting a room yet. Browse rooms to find your next home.</p>
                        <div class="rs-foot">
                            <a href="{{ route('rooms.index') }}" class="btn btn-ink"><i class="bx bx-search" aria-hidden="true"></i>Find a room</a>
                        </div>
                    </article>
                @endforelse

                @unless ($glanceInSide) @yield('glance') @endunless
            </div>

            <div class="ov-side">
                @if ($glanceInSide) @yield('glance') @endif
                <div class="card notices {{ $unreadCount ? 'has-new' : '' }}">
                    <div class="card-head">
                        <h3 class="card-title"><i class="bx bx-bell" aria-hidden="true"></i>Notifications @if ($unreadCount)<span class="count" aria-label="{{ $unreadCount }} new">{{ $unreadCount }}</span>@endif</h3>
                        @if ($unreadCount)
                        <form method="POST" action="{{ route('tenant.notifications.read') }}">
                            @csrf
                            <button type="submit" class="btn btn-line btn-sm">Mark all as read</button>
                        </form>
                        @endif
                    </div>
                    @if ($notifications->isEmpty())
                        <p class="muted">No notifications yet.</p>
                    @else
                    <ul class="notice-list" id="notice-list" data-per-page="3">
                        @foreach ($notifications as $n)
                            <li class="{{ $n->read_at ? 'is-read' : 'is-new' }}">
                                <a href="{{ $n->data['url'] ?? route('contracts.show', (int) ($n->data['tenancy_id'] ?? 0)) }}">{{ $n->data['title'] ?? 'Contract notice' }}</a>@unless ($n->read_at)<span class="new-tag">New</span>@endunless
                                <p>{{ $n->data['message'] ?? '' }}</p>
                                <time datetime="{{ $n->created_at?->toIso8601String() }}">{{ $n->created_at?->format('M d, Y \a\t h:i A') }}</time>
                            </li>
                        @endforeach
                    </ul>
                    @if ($notifications->count() > 3)
                    {{-- Paging: 3 notices at a time (set up by the page script; without it the list simply scrolls). --}}
                    <div class="notice-pager" hidden>
                        <button type="button" class="btn btn-line btn-sm" data-notice-prev aria-controls="notice-list"><i class="bx bx-chevron-left" aria-hidden="true"></i>Newer</button>
                        <span class="notice-pos" aria-live="polite"></span>
                        <button type="button" class="btn btn-line btn-sm" data-notice-next aria-controls="notice-list">Older<i class="bx bx-chevron-right" aria-hidden="true"></i></button>
                    </div>
                    @endif
                    @endif
                </div>
                @if ($firstBooking)
                <div class="card rent">
                    <h3 class="card-title">Next rent</h3>
                    @if ($nextDue)
                        <p class="rent-line"><strong>{{ $peso($firstBooking->monthly_rent ?? $firstBooking->room->price) }}</strong> due {{ $nextDue->format('D, M j') }}</p>
                        @php $inDays = (int) $now->copy()->startOfDay()->diffInDays($nextDue, false); @endphp
                        <p class="rent-when">{{ $inDays <= 0 ? 'Due today' : ($inDays === 1 ? 'Tomorrow' : 'In ' . $inDays . ' days') }}</p>
                    @else
                        <p class="rent-line rent-none">No more rent is due under this contract.</p>
                    @endif
                    <div class="rent-foot">
                        <p>Paid and confirmed: <strong>{{ $peso($paidTotal) }}</strong>@if ($waitingTotal > 0)<br>Waiting for confirmation: <strong>{{ $peso($waitingTotal) }}</strong>@endif</p>
                        <a href="#payments" data-panel-link="payments" class="btn btn-line">Record a payment</a>
                    </div>
                </div>
                @endif
            </div>
        </div>

    </section>

    {{-- ───────── Payments ───────── --}}
    <section class="panel-sec" id="payments" data-panel="payments" aria-labelledby="h-payments">
        <div class="sec-head">
            <h2 id="h-payments">Payments</h2>
            <p>Record rent you have paid. Your landlord or the admin confirms it.</p>
        </div>
        {{-- Bills: rent and what the landlord sent (water, electricity, …). You get a notice a week before each is due. --}}
        @if ($openBills->isNotEmpty() || $paidBills->isNotEmpty())
        <div class="card bills" id="bills">
            <h3 class="card-title"><i class="bx bx-receipt" aria-hidden="true"></i>Bills</h3>
            @if ($openBills->isEmpty())
                <p class="muted">Nothing to pay right now.</p>
            @else
            <ul class="bill-list">
                @foreach ($openBills as $b)
                    @php
                        $left = $b->daysLeft(\Illuminate\Support\Carbon::parse($now->toDateString()));
                        $dueWords = $b->status === 'reported' ? 'Waiting for your landlord to confirm'
                            : ($left < 0 ? ($left === -1 ? 'Overdue by 1 day' : 'Overdue by ' . (-$left) . ' days')
                            : ($left === 0 ? 'Due today' : ($left === 1 ? 'Due tomorrow' : 'Due in ' . $left . ' days')));
                    @endphp
                    <li class="bill {{ $b->status === 'unpaid' && $left < 0 ? 'is-late' : '' }}" id="bill-{{ $b->bill_id }}">
                        <div class="bill-main">
                            <strong>{{ $b->title() }}</strong> <span class="bill-room">· {{ $b->tenancy?->room?->room_name }}</span>
                            <p class="bill-when">{{ $b->due_date?->format('D, M j, Y') }} · {{ $dueWords }}</p>
                        </div>
                        <div class="bill-side">
                            <span class="bill-amt">{{ $peso($b->amount) }}</span>
                            @if ($b->status === 'unpaid')
                                <form method="POST" action="{{ route('tenant.bills.paid', $b->bill_id) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-line btn-sm">I've paid</button>
                                </form>
                            @else
                                <span class="badge badge-pend">Waiting</span>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @endif
            @if ($paidBills->isNotEmpty())
                <p class="bill-paid-h">Paid recently</p>
                <ul class="bill-list bill-paid">
                    @foreach ($paidBills as $b)
                        <li class="bill">
                            <div class="bill-main"><strong>{{ $b->title() }}</strong> <span class="bill-room">· {{ $b->tenancy?->room?->room_name }}</span>
                                <p class="bill-when">Paid {{ $b->paid_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y') }}</p></div>
                            <div class="bill-side"><span class="bill-amt">{{ $peso($b->amount) }}</span><span class="badge badge-av">Paid</span></div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        @endif

        <div class="split">
            @if ($bookings->isEmpty())
                <div class="card empty">
                    <i class="bx bx-wallet" aria-hidden="true"></i>
                    <p>You can submit payments once you are renting a room.</p>
                </div>
            @else
                <form class="card form" method="POST" action="{{ route('tenant.payments.store') }}">
                    @csrf
                    <h3 class="card-title">Record a payment</h3>
                    <div class="field">
                        <label for="p-amount">Amount (₱)</label>
                        <input id="p-amount" type="number" name="amount" min="1" step="0.01" required inputmode="decimal" value="{{ old('amount', $firstBooking->monthly_rent ?: '') }}">
                    </div>
                    <div class="field">
                        <label for="p-date">Date paid</label>
                        <input id="p-date" type="date" name="date" required max="{{ now()->toDateString() }}" value="{{ old('date', now()->toDateString()) }}">
                    </div>
                    <button type="submit" class="btn btn-ink btn-block">Submit payment</button>
                </form>
            @endif

            <div class="card history">
                <h3 class="card-title">Payment history</h3>
                @if ($payments->isNotEmpty())
                    <table class="pay-table">
                        <thead><tr><th scope="col">Date paid</th><th scope="col">Amount</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                        @foreach ($payments as $p)
                            <tr>
                                <td>{{ $p->date?->format('M d, Y') }}</td>
                                <td class="num">{{ $peso($p->amount) }}</td>
                                <td><span class="badge {{ $p->status === 'Verified' ? 'badge-av' : 'badge-pend' }}">{{ $p->status }}</span></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="muted">Nothing recorded yet. Payments you submit show up here.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- ───────── Repairs (maintenance) ───────── --}}
    <section class="panel-sec" id="maintenance" data-panel="maintenance" aria-labelledby="h-maintenance">
        <div class="sec-head">
            <h2 id="h-maintenance">Repairs</h2>
            <p>Tell your landlord what needs fixing and follow their reply here.</p>
        </div>
        <div class="split">
            @if ($bookings->isEmpty())
                <div class="card empty">
                    <i class="bx bx-wrench" aria-hidden="true"></i>
                    <p>You can request maintenance once you are renting a room.</p>
                </div>
            @else
                <form class="card form" method="POST" action="{{ route('tenant.maintenance.store') }}">
                    @csrf
                    <h3 class="card-title">Report a problem</h3>
                    <div class="field">
                        <label for="m-room">Room</label>
                        <select id="m-room" name="room_id" required>
                            @foreach ($bookings as $b)
                                <option value="{{ $b->room_id }}" @selected(old('room_id') == $b->room_id)>{{ $b->room->room_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="m-desc">What needs fixing?</label>
                        <textarea id="m-desc" name="description" rows="4" maxlength="1000" required placeholder="e.g. The bathroom faucet is leaking">{{ old('description') }}</textarea>
                    </div>
                    <button type="submit" class="btn btn-ink btn-block">Send request</button>
                </form>
            @endif

            <div class="card requests">
                <h3 class="card-title">Your requests</h3>
                @if ($maintenance->isNotEmpty())
                    <ul class="req-list">
                        @foreach ($maintenance as $m)
                            <li class="req">
                                <div class="req-top">
                                    <strong>{{ $m->room?->room_name ?? '—' }}</strong>
                                    <span class="badge {{ $badge[$m->status] ?? '' }}">{{ $m->status }}</span>
                                </div>
                                <p class="req-text">{{ $m->description }}</p>
                                @if ($m->landlord_note)
                                    <div class="reply"><strong>Landlord's reply:</strong> {{ $m->landlord_note }}</div>
                                @endif
                                <time class="req-date">Sent {{ $m->submitted_at?->format('M d, Y') ?? '—' }}</time>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="muted">No requests yet. Anything broken or leaking? Report it on the left.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- ───────── Applications ───────── --}}
    <section class="panel-sec" id="applications" data-panel="applications" aria-labelledby="h-applications">
        <div class="sec-head">
            <h2 id="h-applications">Applications</h2>
            <p>Rooms you have applied for, newest first.</p>
        </div>
        @if ($applications->isEmpty())
            <div class="card empty">
                <i class="bx bx-file" aria-hidden="true"></i>
                <p>No applications yet. <a href="{{ route('rooms.index') }}">Apply for a room</a> to get started.</p>
            </div>
        @else
            <div class="app-grid">
            @foreach ($applications as $app)
                @php
                    // A contract was made from it: no viewing or cancelling any more, the messages are only to read.
                    $became = in_array((int) $app->application_id, $archivedApps, true);
                    $open = $app->isActive() && ! $became;
                    $plans = array_filter([
                        $app->move_in_date ? 'Move in ' . $app->move_in_date->format('M j, Y') : null,
                        $app->stayWords(),
                        $app->peopleWords(),
                        $app->contactPrefWord() ? 'Prefers ' . strtolower($app->contactPrefWord()) : null,
                    ]);
                    $when = $app->viewingWords();
                    $pickData = 'data-t-pick="' . $app->application_id . '" data-room-name="' . e($app->room_name) . '"'
                        . ($app->hasViewing() ? ' data-date="' . $app->viewing_at->format('Y-m-d') . '" data-time="' . $app->viewing_at->format('H:i') . '" data-current="' . e($when) . '"' : '');
                @endphp
                <article class="card room-card" id="application-{{ $app->application_id }}">
                    <div class="room-card-media">
                        @if ($app->cover_image)
                            <img src="{{ \App\Support\RoomPhotos::url($app->cover_image) }}" alt="" class="room-card-img" loading="lazy" decoding="async" width="400" height="250" onerror="this.remove()">
                        @endif
                        <i class="bx bx-image" aria-hidden="true"></i>
                    </div>
                    <div class="room-card-body">
                        <div class="room-card-head">
                            <h3 class="room-card-name">{{ $app->room_name }}</h3>
                            <div class="room-card-status {{ strtolower((string) $app->status) }}">{{ \App\Models\RoomApplication::statusWord($app->status) }}</div>
                        </div>
                        <div class="room-card-price">₱{{ number_format($app->price) }}<span>/month</span></div>
                        <div class="room-card-info">
                            <p class="room-card-desc">{{ $app->description }}</p>
                            <strong>Applied:</strong> {{ $app->applied_at?->format('M d, Y \a\t h:i A') ?? '—' }}
                            @if ($open && $plans)<p class="app-plans">{{ implode(' · ', $plans) }}</p>@endif
                        </div>

                        @if ($open)
                            {{-- Seeing the room: who proposed which time, and what the tenant can do now. --}}
                            @if (! $app->hasViewing())
                                <div class="tv tv-none">
                                    <p class="tv-title">No viewing time yet</p>
                                    <p class="tv-sub">Ask to see the room before you decide.</p>
                                    <div class="tv-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Ask to see the room<span class="sr-only"> {{ $app->room_name }}</span></button></div>
                                </div>
                            @elseif ($app->viewingIsPast())
                                <div class="tv tv-past">
                                    <p class="tv-title">{{ $app->viewing_status === 'confirmed' ? 'Viewing was on ' : 'Time passed: ' }}{{ $when }}</p>
                                    <div class="tv-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Ask for another time<span class="sr-only"> for {{ $app->room_name }}</span></button></div>
                                </div>
                            @elseif ($app->viewing_status === 'confirmed')
                                <div class="tv tv-ok">
                                    <p class="tv-title"><i class="bx bx-calendar-check" aria-hidden="true"></i>Viewing set: {{ $when }}</p>
                                    <p class="tv-sub">At the room{{ $app->address ? ', ' . $app->address : '' }}.</p>
                                    <div class="tv-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Change time<span class="sr-only"> for {{ $app->room_name }}</span></button></div>
                                </div>
                            @elseif ($app->viewingWaitsFor('tenant'))
                                <div class="tv tv-ask">
                                    <p class="tv-title"><i class="bx bx-calendar-event" aria-hidden="true"></i>The landlord suggests: {{ $when }}</p>
                                    <p class="tv-sub">Accept this time, or pick another one.</p>
                                    <div class="tv-do">
                                        <form method="POST" action="{{ route('tenant.applications.viewing.accept', $app->application_id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-ink btn-sm">Accept this time<span class="sr-only"> for {{ $app->room_name }}</span></button>
                                        </form>
                                        <button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Pick another time<span class="sr-only"> for {{ $app->room_name }}</span></button>
                                    </div>
                                </div>
                            @else
                                <div class="tv tv-wait">
                                    <p class="tv-title"><i class="bx bx-time-five" aria-hidden="true"></i>You asked to see the room: {{ $when }}</p>
                                    <p class="tv-sub">Waiting for the landlord to confirm.</p>
                                    <div class="tv-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Change time<span class="sr-only"> for {{ $app->room_name }}</span></button></div>
                                </div>
                            @endif
                        @endif

                        @if ($app->status === 'Pending')
                            <div class="room-card-note">Waiting for the landlord's answer. They can see your contact details.</div>
                        @elseif ($became)
                            <div class="room-card-note ok">You rent this room now. To write to the landlord, use Message landlord on My room.</div>
                        @elseif ($app->status === 'Verified')
                            <div class="room-card-note ok">The landlord verified your application. They will contact you about the next steps.</div>
                        @elseif ($app->status === 'Rejected')
                            <div class="room-card-note bad">The landlord rejected this application. Your contact details are hidden from them. Try another room.</div>
                        @elseif ($app->status === 'Cancelled')
                            <div class="room-card-note off">You cancelled this application. Your contact details are hidden from the landlord.</div>
                        @endif

                        {{-- Messages with the landlord: open while the application is; afterwards (closed, or it became
                             a contract: then the conversation goes on from My room) only to read the history. --}}
                        @php $chatOpen = $open; @endphp
                        @if ($chatOpen || in_array((int) $app->application_id, $withMessages, true))
                            <div class="app-chat">
                                @include('partials.chat-button', [
                                    'chatApp' => $app->application_id, 'chatName' => $app->landlord_name ?: 'The landlord', 'chatRoom' => $app->room_name,
                                    'chatUnread' => (int) ($unreadMessages[$app->application_id] ?? 0),
                                    'chatLabel' => $chatOpen ? 'Message landlord' : 'Read messages', 'chatSr' => 'about ' . $app->room_name,
                                    'chatClass' => $chatOpen ? 'btn btn-ink btn-sm' : 'btn btn-line btn-sm',
                                ])
                            </div>
                        @endif

                        @if ($open)
                            <form method="POST" action="{{ route('tenant.applications.cancel', $app->application_id) }}" class="app-cancel" data-cancel-form data-room-name="{{ $app->room_name }}">
                                @csrf
                                <button type="submit" class="btn-quiet">Cancel application<span class="sr-only"> for {{ $app->room_name }}</span></button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
            </div>
        @endif
    </section>

    <footer class="foot">RS<em>Y</em>NC, boarding houses in Baguio City. © 2026</footer>
</main>

{{-- Ask for a (different) day and time to see a room. The page script sets the form address. --}}
<dialog class="tdlg" id="tViewingDialog" aria-labelledby="tv-title" aria-describedby="tv-who" @if ($viewingReopen) data-reopen="{{ (int) $viewingReopen }}" @endif>
    <form method="POST" action="" id="tViewingForm" data-url-template="{{ route('tenant.applications.viewing.propose', 0) }}" novalidate>
        @csrf
        <div class="tdlg-h">
            <h2 id="tv-title">Pick a time to see the room</h2>
            <button type="button" class="btn btn-line btn-sm" data-tdlg-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
        </div>
        <div class="tdlg-b">
            <p id="tv-who"></p>
            <p class="tdlg-err" role="alert" id="tv_err" hidden></p>
            <div class="tdlg-row">
                <div class="field">
                    <label for="tv_date">Day</label>
                    <input type="date" id="tv_date" name="viewing_date" required min="{{ now()->toDateString() }}" max="{{ now()->addDays(\App\Models\RoomApplication::VIEWING_DAYS_AHEAD)->toDateString() }}">
                </div>
                <div class="field">
                    <label for="tv_time">Time</label>
                    <select id="tv_time" name="viewing_time" required>
                        <option value="">Choose a time</option>
                        @foreach ($slots as $value => $words)
                            <option value="{{ $value }}">{{ $words }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="muted">The landlord gets an email and a notice, and confirms it or picks another time.</p>
        </div>
        <div class="tdlg-f">
            <button type="button" class="btn btn-line" data-tdlg-close>Cancel</button>
            <button type="submit" class="btn btn-ink">Send this time</button>
        </div>
    </form>
</dialog>

{{-- Cancel an application: Keep it has the focus. --}}
<dialog class="tdlg small" id="tCancelDialog" role="alertdialog" aria-labelledby="tc-title" aria-describedby="tc-body">
    <div class="tdlg-b">
        <h2 id="tc-title">Cancel your application?</h2>
        <p id="tc-body"></p>
    </div>
    <div class="tdlg-f">
        <button type="button" class="btn btn-line" data-tdlg-close autofocus>Keep it</button>
        <button type="button" class="btn btn-danger" id="tc_go">Cancel application</button>
    </div>
</dialog>

{{-- Messages with the landlord of one application. --}}
@include('partials.chat-dialog', ['side' => 'tenant'])
@endsection
