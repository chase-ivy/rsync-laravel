@extends('tenant.layout')

@section('title', 'My room · RSYNC')

@push('head')
{{-- Old links to one section of the former single dashboard (…/tenant/dashboard#applications, e.g. from an
     earlier notice) now open that page. The #hash never reaches the server, so it is handled here. --}}
<script>
(function () {
    var pages = {'#payments': '{{ route('tenant.payments') }}', '#maintenance': '{{ route('tenant.maintenance') }}', '#applications': '{{ route('tenant.applications') }}'};
    if (pages[location.hash]) location.replace(pages[location.hash] + location.search);
})();
</script>
@endpush

@section('page')
@php
    $me = auth()->user();
    $now = now('Asia/Manila');
    $hour = (int) $now->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
    $firstName = \Illuminate\Support\Str::of($me->name)->explode(' ')->first();
    $badge = ['Pending' => 'badge-pend', 'In Progress' => 'badge-prog', 'Completed' => 'badge-av', 'Verified' => 'badge-av', 'Rejected' => 'badge-bad', 'Cancelled' => 'badge-off'];
    $peso = fn ($v) => '₱' . number_format((float) $v, 2);
    $firstBooking = $bookings->first();
@endphp

    <div class="hello">
        <h1><span class="sr-only">Your Dashboard: </span>{{ $greeting }}, {{ $firstName }}</h1>
        <p>{{ $now->format('l, F j') }} in Baguio</p>
    </div>

    <h2 class="sr-only">My room</h2>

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

            {{-- "Updates" sits under the room card, or in the side column when there is no room to show. --}}
            @if ($bookings->isNotEmpty()) @include('tenant.partials.updates') @endif
        </div>

        <div class="ov-side">
            @if ($bookings->isEmpty()) @include('tenant.partials.updates') @endif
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
                    <a href="{{ route('tenant.payments') }}" class="btn btn-line">Record a payment</a>
                </div>
            </div>
            @endif
            <div class="card notices">
                <div class="card-head"><h3 class="card-title"><i class="bx bx-receipt" aria-hidden="true"></i>Upcoming utility bills</h3><a href="{{ route('tenant.bills') }}">All bills</a></div>
                @if ($dueBills->isNotEmpty())
                    <ul class="notice-list">
                        @foreach ($dueBills as $bill)
                            <li class="is-new"><a href="{{ route('tenant.bills') }}">{{ $bill->bill_type }} · ₱{{ number_format((float) $bill->amount, 2) }}</a><p>Due {{ $bill->due_date->format('M j, Y') }}@if ($bill->tenancy?->room) · {{ $bill->tenancy->room->room_name }}@endif</p></li>
                        @endforeach
                    </ul>
                @else
                    <p class="muted">No unpaid utility bills right now.</p>
                @endif
            </div>
        </div>
    </div>
@endsection
