@extends('layouts.public', ['css' => 'resources/css/landlord-tenants.css', 'js' => 'resources/js/landlord-tenants.js'])

@section('title', 'Tenants · RSYNC')

@push('head')
@vite('resources/css/chat.css')
@endpush

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@section('body_attrs')
data-url-remove="{{ route('landlord.tenants.remove') }}"
@endsection

@php
    $plural = fn (int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);
    // "Dec 1 – Jan 1, 2027", or with both years when they differ.
    $dates = function ($start, $end) {
        if (! $start || ! $end) {
            return trim(($start?->format('M j, Y') ?? '') . ' – ' . ($end?->format('M j, Y') ?? ''), ' –');
        }

        return ($start->year === $end->year ? $start->format('M j') : $start->format('M j, Y')) . ' – ' . $end->format('M j, Y');
    };
    $stayChip = ['upcoming' => 'info', 'active' => 'ok', 'ending' => 'due', 'ended' => 'late'];
    // Rent: the contract's payment status (Registered / Paid / On-Time / Delayed). Admins can no longer change it.
    $rentChip = ['Paid' => 'ok', 'On-Time' => 'ok', 'Delayed' => 'late', 'Registered' => 'off'];
    $rentWord = ['On-Time' => 'On time'];
    $tel = fn (?string $n) => 'tel:' . preg_replace('/[^0-9+]/', '', (string) $n);
    $peso = fn ($v) => '₱' . number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2);
    $roomCount = $groups->count();
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')

<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Tenants</h1>
            <p class="summary">
                <strong>{{ $plural($tenantCount, 'tenant', 'tenants') }}</strong>@if ($tenantCount) in {{ $plural($roomCount, 'room', 'rooms') }}@endif
                @if ($endingSoon) · {{ $plural($endingSoon, 'contract ends', 'contracts end') }} soon @endif
                @if ($notAccepted) · {{ $plural($notAccepted, 'contract', 'contracts') }} not accepted yet @endif
            </p>
        </div>
    </div>

    @if ($msg)
        <div class="flash {{ $isErr ? 'err' : '' }}" role="{{ $isErr ? 'alert' : 'status' }}" data-flash>
            <i class="bx {{ $isErr ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i>
            <p>{{ $msg }}</p>
            <button type="button" class="flash-x" data-flash-close aria-label="Dismiss message"><i class="bx bx-x" aria-hidden="true"></i></button>
        </div>
    @endif

    @if ($tenantCount === 0)
        <div class="empty">
            <h2>No tenants yet</h2>
            <p>When you add a verified applicant to a room, they show up here with their contract and contact details.</p>
            <a class="btn btn-dark" href="{{ route('landlord.dashboard') }}">Add tenants from My rooms</a>
        </div>
    @endif

    <div class="tg">
    @foreach ($groups as $g)
        @php $room = $g->room; @endphp
        <section class="tg-room" aria-labelledby="tg-room-{{ $room->room_id }}">
            <div class="tg-h">
                <h2 id="tg-room-{{ $room->room_id }}">{{ $room->room_name }}</h2>
                @if ($room->address)<p class="addr"><i class="bx bx-map" aria-hidden="true"></i><span>{{ $room->address }}</span></p>@endif
                <p class="tg-facts"><span>Tenants <b>{{ $g->rows->count() }} of {{ max(1, (int) $room->max_occupants) }}</b></span><span>Rent <b>₱{{ number_format((int) $room->price) }}</b> / {{ $room->isWholeRoomPrice() ? 'room' : 'person' }}</span></p>
            </div>
            <ul class="tg-list">
            @foreach ($g->rows as $r)
                @php
                    $t = $r->t;
                    $u = $t->user;
                    $name = $u?->name ?? 'Former user';
                    $first = strtok($name, ' ') ?: $name;
                    $id = $t->tenant_id;
                    $pay = $t->payment_status ?: 'Registered';
                @endphp
                <li class="tg-row" id="tenancy-{{ $id }}">
                    <div class="tg-who">
                        @include('partials.avatar', ['u' => $u, 'size' => 44])
                        <div>
                            <b>{{ $name }}</b>
                            @if ($u?->contact_number)
                                <a class="tel" href="{{ $tel($u->contact_number) }}"><span class="sr">Call {{ $first }}: </span>{{ $u->contact_number }}</a>
                            @else
                                <span class="mut">No phone number yet</span>
                            @endif
                        </div>
                    </div>
                    <div class="tg-cell">
                        <small>Stay</small>
                        <span>{{ $dates($t->start_date, $t->end_date) }}</span>
                        <span class="st {{ $stayChip[$r->stay['state']] }}">{{ $r->stay['words'] }}</span>
                        @if ($t->termination_requested_at)
                            {{-- Ending early (App\Support\Terminations): who asked, and what is needed. --}}
                            <a class="tg-end" href="{{ route('contracts.show', $id) }}#ending">{{ \App\Support\Terminations::isAgreed($t) ? 'Ends early on ' . $t->termination_end_date?->format('M j') : ($t->termination_requested_by === 'tenant' ? 'Asked to end on ' . $t->termination_end_date?->format('M j') . ': confirm' : 'You asked to end on ' . $t->termination_end_date?->format('M j')) }}</a>
                        @endif
                    </div>
                    <div class="tg-cell">
                        <small>Rent</small>
                        <span>{{ $peso($t->monthly_rent ?? $room->perPersonRent()) }} a month</span>
                        <span class="st {{ $rentChip[$pay] ?? 'off' }}" title="Payment status">{{ $rentWord[$pay] ?? $pay }}</span>
                        <span class="tg-due">{{ $r->nextDue ? 'Next due ' . $r->nextDue->format('M j') : 'Nothing more due' }}</span>
                    </div>
                    <div class="tg-cell">
                        <small>Contract</small>
                        @if ($t->isAccepted())
                            <span class="st ok" title="Accepted on {{ $t->acceptedAtText() }}">Accepted</span>
                        @else
                            <span class="st due" title="Waiting for the tenant to accept">Waiting for {{ $first }}</span>
                        @endif
                        {{-- Phase B: the move-in checklist (the tenant sends it, the landlord acknowledges it). --}}
                        @php $ck = $t->checklist; @endphp
                        <a class="tg-end" href="{{ route('checklists.show', $id) }}">{{ match (true) {
                            $ck?->acknowledged_at !== null => 'Checklist: done',
                            $ck?->submitted_at !== null => 'Checklist: acknowledge it',
                            default => 'Checklist: not sent yet',
                        } }}<span class="sr"> for {{ $name }}</span></a>
                    </div>
                    <div class="tg-act">
                        @include('partials.chat-button', [
                            'chatApp' => 't' . $id, 'chatName' => $name, 'chatRoom' => $room->room_name, 'chatUnread' => $r->unread,
                            'chatLabel' => 'Message', 'chatSr' => $first, 'chatClass' => 'btn btn-dark',
                        ])
                        <div class="more" data-more>
                            <button type="button" class="btn btn-line" aria-expanded="false" aria-controls="more-{{ $id }}" data-more-btn>More<span class="sr"> for {{ $name }}</span><i class="bx bx-chevron-down" aria-hidden="true"></i></button>
                            <div class="menu" id="more-{{ $id }}" hidden>
                                <button type="button" data-info="pay-{{ $id }}" data-info-title="Payments from {{ $first }}"><i class="bx bx-wallet" aria-hidden="true"></i>Payments</button>
                                <a href="{{ route('contracts.show', $id) }}" target="_blank" rel="noopener"><i class="bx bx-file" aria-hidden="true"></i>View contract</a>
                                <a href="{{ route('landlord.contracts.edit', $id) }}"><i class="bx bx-edit" aria-hidden="true"></i>Edit contract</a>
                                <a href="{{ route('checklists.show', $id) }}"><i class="bx bx-list-check" aria-hidden="true"></i>Move-in checklist</a>
                                <button type="button" data-info="contact-{{ $id }}" data-info-title="Contact details of {{ $first }}"><i class="bx bx-phone" aria-hidden="true"></i>Contact details</button>
                                @if ($u?->valid_id)
                                    <a href="{{ route('account.valid-id.show', $u->user_id) }}" target="_blank" rel="noopener"><i class="bx bx-id-card" aria-hidden="true"></i>View valid ID</a>
                                @else
                                    <span class="menu-off"><i class="bx bx-id-card" aria-hidden="true"></i>Valid ID not uploaded</span>
                                @endif
                                @if ($u?->email)
                                    <a href="mailto:{{ $u->email }}"><i class="bx bx-envelope" aria-hidden="true"></i>Email {{ $first }}</a>
                                @endif
                                <hr>
                                <button type="button" class="danger" data-move-out="{{ $id }}" data-who="{{ $name }}" data-room-name="{{ $room->room_name }}"><i class="bx bx-log-out" aria-hidden="true"></i>Move out</button>
                            </div>
                        </div>
                    </div>

                    {{-- Filled into the small window by the page script (More → Payments / Contact details). --}}
                    <template id="tpl-pay-{{ $id }}">
                        @if ($r->payments->isEmpty())
                            <p class="mut">{{ $first }} has not recorded a payment for this stay yet.</p>
                        @else
                            <table class="pay-t">
                                <thead><tr><th scope="col">Date paid</th><th scope="col">Amount</th><th scope="col">Status</th></tr></thead>
                                <tbody>
                                @foreach ($r->payments as $p)
                                    <tr><td>{{ $p->date?->format('M j, Y') }}</td><td>₱{{ number_format((float) $p->amount, 2) }}</td><td><span class="st {{ $p->status === 'Verified' ? 'ok' : 'due' }}">{{ $p->status === 'Verified' ? 'Confirmed' : 'Waiting for you' }}</span></td></tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif
                        <p class="hint">Payment status on the contract: <b>{{ $rentWord[$pay] ?? $pay }}</b>. {{ $r->nextDue ? 'Next rent is due ' . $r->nextDue->format('M j, Y') . '.' : 'No more rent is due under this contract.' }} You confirm payments on the Money page.</p>
                    </template>
                    <template id="tpl-contact-{{ $id }}">
                        <dl class="kv">
                            <dt>Phone</dt>
                            <dd>@if ($u?->contact_number)<a class="tel" href="{{ $tel($u->contact_number) }}">{{ $u->contact_number }}</a>@else<span class="mut">Not filled in yet</span>@endif</dd>
                            <dt>Email</dt>
                            <dd>@if ($u?->email)<a class="tel" href="mailto:{{ $u->email }}">{{ $u->email }}</a>@else<span class="mut">None</span>@endif</dd>
                            <dt>Emergency contact</dt>
                            <dd>
                                @if ($u?->emergency_contact_number || $u?->emergency_contact_name)
                                    {{ $u->emergency_contact_name }}@if ($u->emergency_contact_relationship) ({{ $u->emergency_contact_relationship }})@endif
                                    @if ($u->emergency_contact_number)<br><a class="tel" href="{{ $tel($u->emergency_contact_number) }}">{{ $u->emergency_contact_number }}</a>@endif
                                @else
                                    <span class="mut">Not filled in yet</span>
                                @endif
                            </dd>
                            <dt>Social media</dt>
                            <dd>@if ($u?->social_media_url)<a class="tel" href="{{ $u->social_media_url }}" target="_blank" rel="noopener nofollow">Open profile<span class="sr"> of {{ $name }} (opens in a new tab)</span></a>@else<span class="mut">None</span>@endif</dd>
                        </dl>
                    </template>
                </li>
            @endforeach
            </ul>
        </section>
    @endforeach
    </div>

    @if ($emptyRooms->count() === 1)
        <p class="foot-note">{{ $emptyRooms[0]->room_name }} has no tenant yet. <a href="{{ route('landlord.dashboard') }}#room-{{ $emptyRooms[0]->room_id }}">Add a tenant from My rooms</a></p>
    @elseif ($emptyRooms->count() > 1)
        <p class="foot-note">{{ $emptyRooms->pluck('room_name')->join(', ', ' and ') }} have no tenant yet. <a href="{{ route('landlord.dashboard') }}">Add a tenant from My rooms</a></p>
    @endif
</main>

<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    @include('partials.legal-links')
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>

{{-- More → Payments / Contact details --}}
<dialog class="dlg small" id="infoDialog" aria-labelledby="info-title">
    <div class="dlg-h">
        <div class="dlg-t">
            <h2 id="info-title"></h2>
            <button type="button" class="btn btn-line" data-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
        </div>
    </div>
    <div class="dlg-b" id="info_body"></div>
</dialog>

@include('landlord.partials.confirm-dialog')
@include('partials.chat-dialog', ['side' => 'landlord'])
@endsection
