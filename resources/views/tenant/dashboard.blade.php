@extends('tenant.layout')

@section('title', 'My room · RSYNC')

{{-- Old links (notices saved before the tenant pages were split) end in #payments, #maintenance or #applications:
     go straight to the page they mean, keeping ?chat= (resources/js/tenant-dashboard.js does the same later). --}}
@section('head')
<script>(function(){var m={payments:@json(route('tenant.payments')),maintenance:@json(route('tenant.repairs')),repairs:@json(route('tenant.repairs')),applications:@json(route('tenant.applications'))};var h=location.hash.slice(1);if(Object.prototype.hasOwnProperty.call(m,h)){location.replace(m[h]+location.search);}})();</script>
@endsection

@php
    $me = auth()->user();
    $now = now('Asia/Manila');
    $firstName = \Illuminate\Support\Str::of($me->name)->trim()->explode(' ')->first();
    $peso = fn ($v) => '₱' . number_format((float) $v, 0);
    $chip = ['Pending' => 'wait', 'Verified' => 'av', 'Rejected' => 'oc', 'Cancelled' => 'off'];
@endphp

@section('page')
    <div class="hello">
        <h1>Hi, {{ $firstName }}</h1>
    </div>

    @include('tenant.partials.flash')

    <div class="home-grid">
        <div class="t-rooms">
        @forelse ($bookings as $b)
            @php
                $start = $b->start_date;
                $end = $b->end_date;
                $stay = $b->stayStatus($now);
                $days = (int) round(($end->getTimestamp() - $start->getTimestamp()) / 86400);
                // Before the stay starts: "Starts in 3 days"; during it: "30 days left" (never more than the whole stay).
                $left = min($days, max(0, (int) $now->copy()->startOfDay()->diffInDays($end->copy()->startOfDay(), false)));
                $stayNote = $stay['state'] === 'upcoming' ? $stay['words'] : $left . ' ' . ($left === 1 ? 'day' : 'days') . ' left';
                $room = $b->room;
                $landlord = $room->owner?->name ?? 'The landlord';
            @endphp
            <article class="rb t-room" aria-labelledby="room-{{ $b->tenant_id }}-h">
                <div class="rb-top">
                    @if ($room->cover_image)
                        <img src="{{ \App\Support\RoomPhotos::url($room->cover_image) }}" alt="" width="120" height="84" loading="lazy" decoding="async" onerror="this.replaceWith(Object.assign(document.createElement('span'),{className:'rb-nophoto',textContent:'No photo'}))">
                    @else
                        <span class="rb-nophoto">No photo</span>
                    @endif
                    <div class="rb-id">
                        <h2 id="room-{{ $b->tenant_id }}-h">{{ $room->room_name }}</h2>
                        @if ($room->address)<p class="addr"><i class="bx bx-map" aria-hidden="true"></i><span>{{ $room->address }}</span></p>@endif
                        <p class="addr"><i class="bx bx-star" aria-hidden="true"></i><span><a href="{{ route('rooms.show', $room->room_id) }}#reviews">Rate your room and landlord</a></span></p>
                    </div>
                    <span class="dot {{ $stay['state'] === 'upcoming' ? 'up' : 'av' }}">{{ $stay['state'] === 'upcoming' ? 'Starts soon' : 'Renting now' }}</span>
                </div>
                <dl class="rb-grid">
                    <div><dt>Rent</dt><dd><span class="price">{{ $peso($b->monthly_rent ?? $room->price) }} <span>/ month</span></span></dd></div>
                    <div><dt>Stay</dt><dd>{{ $start->format('M j, Y') }} to {{ $end->format('M j, Y') }}<span class="sub">{{ $stayNote }}</span></dd></div>
                    @php
                        // Payment status at a glance: the newest payment, and when the next rent is due.
                        $lastPay = $payments->sortByDesc(fn ($p) => ($p->date?->format('Y-m-d') ?? '') . str_pad((string) $p->payment_id, 10, '0', STR_PAD_LEFT))->first();
                        $payWord = ['Verified' => 'Paid and confirmed', 'Pending' => 'Waiting for confirmation', 'Rejected' => 'Not accepted, send it again'];
                        $payChip = ['Verified' => 'av', 'Pending' => 'wait', 'Rejected' => 'off'];
                    @endphp
                    <div><dt>Payment</dt><dd>
                        @if ($lastPay)<span class="chip {{ $payChip[$lastPay->status] ?? 'off' }}">{{ $payWord[$lastPay->status] ?? $lastPay->status }}</span>@else<span class="chip off">No payment yet</span>@endif
                        <span class="sub">@if ($nextDue)Next rent due {{ $nextDue->format('D, M j') }}@else No more rent is due @endif · <a href="{{ route('tenant.payments') }}">Payments</a></span>
                    </dd></div>
                    <div><dt>Sharing</dt><dd>{{ (int) $room->current_occupants }} of {{ (int) $room->max_occupants }}<span class="sub">people</span></dd></div>
                </dl>

                @if ($b->isAccepted())
                    <p class="t-ok"><i class="bx bx-check-circle" aria-hidden="true"></i>You accepted the contract on {{ $b->accepted_at->copy()->setTimezone('Asia/Manila')->format('M j, Y') }}</p>
                @else
                    <div class="t-due">
                        <i class="bx bx-error-circle" aria-hidden="true"></i>
                        <span>You have not accepted the contract yet.</span>
                        <a class="btn btn-line btn-sm" href="{{ route('contracts.show', $b->tenant_id) }}">Accept contract</a>
                    </div>
                @endif

                <div class="rb-foot">
                    {{-- The conversation with the landlord during the stay (the application's messages are linked inside). --}}
                    @include('partials.chat-button', [
                        'chatApp' => 't' . $b->tenant_id, 'chatName' => $landlord, 'chatRoom' => $room->room_name,
                        'chatUnread' => (int) ($unreadTenancy[$b->tenant_id] ?? 0),
                        'chatLabel' => 'Message landlord', 'chatSr' => 'about ' . $room->room_name,
                        'chatClass' => 'btn btn-dark',
                    ])
                    <a class="btn btn-line" href="{{ route('contracts.show', $b->tenant_id) }}"><i class="bx bx-file" aria-hidden="true"></i>View contract</a>
                    <a class="btn btn-line" href="{{ route('tenant.repairs') }}#repair-form"><i class="bx bx-wrench" aria-hidden="true"></i>Ask for a repair</a>
                </div>
            </article>
        @empty
            <section class="card t-none" aria-labelledby="none-h">
                <span class="t-none-ic" aria-hidden="true"><i class="bx bx-door-open"></i></span>
                <h2 id="none-h">You are not renting a room yet</h2>
                <p>Find a room you like and apply. When a landlord makes you a tenant, your room, rent and contract show up here.</p>
                <div class="t-acts">
                    <a class="btn btn-dark" href="{{ route('rooms.index') }}"><i class="bx bx-search" aria-hidden="true"></i>Find a room</a>
                </div>
                @if ($applications->isNotEmpty())
                    @php $waiting = $applications->filter(fn ($a) => $a->isActive())->count(); @endphp
                    <div class="app-sum-wrap">
                        <h3>Your applications <span class="muted">({{ $waiting }} open)</span></h3>
                        <ul class="app-sum">
                            @foreach ($applications->take(3) as $a)
                                <li>
                                    <b>{{ $a->room_name }}</b>
                                    <span class="chip {{ $chip[$a->status] ?? 'off' }}">{{ \App\Models\RoomApplication::statusWord($a->status) }}</span>
                                    <span>Applied {{ $a->applied_at?->format('M j, Y') ?? 'earlier' }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <a class="more-link" href="{{ route('tenant.applications') }}">See all applications</a>
                    </div>
                @endif
            </section>
        @endforelse
        </div>

        <section class="card todo" aria-labelledby="todo-h">
            <h2 id="todo-h">Needs your attention</h2>
            @if ($attention)
                <ul class="todo-list">
                    @foreach ($attention as $item)
                        <li class="{{ $item['tone'] }}" data-attention="{{ $item['key'] }}">
                            <span class="todo-ic" aria-hidden="true"><i class="bx {{ $item['icon'] }}"></i></span>
                            <div><h3>{{ $item['title'] }}</h3><p>{{ $item['text'] }}</p></div>
                            <a class="btn {{ $item['tone'] === 'due' ? 'btn-amber' : 'btn-line' }}" href="{{ $item['url'] }}">{{ $item['action'] }}</a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="all-set"><i class="bx bx-check-circle" aria-hidden="true"></i>You're all set. Nothing needs your attention right now.</p>
            @endif
        </section>
    </div>
@endsection

@section('after')
{{-- Messages with the landlord (a notice link ?chat=t12 opens it). --}}
@include('partials.chat-dialog', ['side' => 'tenant'])
@endsection
