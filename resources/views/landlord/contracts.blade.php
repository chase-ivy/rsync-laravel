@extends('layouts.public', ['css' => 'resources/css/landlord-contracts.css', 'js' => 'resources/js/public-nav.js'])

@section('title', 'Contracts · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

{{-- Every contract of my rooms, current and past (ported from repair-reports/contracts, 20237789). --}}
@php
    $plural = fn (int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);
    $dates = function ($start, $end) {
        if (! $start || ! $end) {
            return trim(($start?->format('M j, Y') ?? '') . ' – ' . ($end?->format('M j, Y') ?? ''), ' –');
        }

        return ($start->year === $end->year ? $start->format('M j') : $start->format('M j, Y')) . ' – ' . $end->format('M j, Y');
    };
    $peso = fn ($v) => '₱' . number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2);
    // One block per room, like the Tenants page (newest contract first inside each block).
    $groups = $contracts->getCollection()->groupBy('room_id');
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')

<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Contracts</h1>
            <p class="summary">
                <strong>{{ $plural($counts['all'], 'contract', 'contracts') }}</strong>
                @if ($counts['all'])
                    · {{ $counts['active'] }} active · {{ $counts['terminated'] }} ended
                    @if ($counts['pending']) · {{ $plural($counts['pending'], 'contract', 'contracts') }} not accepted yet @endif
                @endif
            </p>
        </div>
        <a class="btn btn-line" href="{{ route('landlord.contract') }}"><i class="bx bx-edit" aria-hidden="true"></i>Contract format</a>
    </div>

    @if ($counts['all'] === 0)
        <div class="empty">
            <h2>No contracts yet</h2>
            <p>When you add a verified applicant to a room, their rental contract shows up here.</p>
            <a class="btn btn-dark" href="{{ route('landlord.dashboard') }}">Add tenants from My rooms</a>
        </div>
    @endif

    <div class="tg">
    @foreach ($groups as $roomId => $rows)
        @php $room = $rows->first()->room; @endphp
        <section class="tg-room" aria-labelledby="ct-room-{{ $roomId }}">
            <div class="tg-h">
                <h2 id="ct-room-{{ $roomId }}">{{ $room?->room_name ?? 'Room unavailable' }}</h2>
                @if ($room?->address)<p class="addr"><i class="bx bx-map" aria-hidden="true"></i><span>{{ $room->address }}</span></p>@endif
                <p class="tg-facts"><span>Contracts <b>{{ $rows->count() }}</b></span></p>
            </div>
            <ul class="tg-list">
            @foreach ($rows as $c)
                @php
                    $u = $c->user;
                    $name = $u?->name ?? 'Former tenant';
                    $ended = $c->status === 'Left';
                    $waitingToEnd = ! $ended && $c->termination_requested_at !== null;
                    $agreed = $waitingToEnd && \App\Support\Terminations::isAgreed($c);
                @endphp
                <li class="tg-row tc-row" id="contract-{{ $c->tenant_id }}">
                    <div class="tg-who">
                        @include('partials.avatar', ['u' => $u, 'size' => 44])
                        <div>
                            <b>{{ $name }}</b>
                            @if ($u?->email)<span class="mut">{{ $u->email }}</span>@endif
                        </div>
                    </div>
                    <div class="tg-cell">
                        <small>Contract period</small>
                        <span>{{ $dates($c->start_date, $c->end_date) }}</span>
                        @if ($ended)
                            <span class="st late">Ended</span>
                        @elseif ($waitingToEnd)
                            <span class="st due">{{ $agreed ? 'Ends early' : 'Asked to end early' }}</span>
                        @elseif ($c->status === 'Active')
                            <span class="st ok">Active</span>
                        @else
                            <span class="st off">{{ $c->status }}</span>
                        @endif
                    </div>
                    <div class="tg-cell">
                        <small>Rent</small>
                        <span>{{ $peso($c->monthly_rent ?? 0) }} a month</span>
                    </div>
                    <div class="tg-cell">
                        <small>Tenant acceptance</small>
                        @if ($c->isAccepted())
                            <span class="st ok" title="Accepted on {{ $c->acceptedAtText() }}">Accepted</span>
                        @else
                            <span class="st due" title="Waiting for the tenant to accept">Waiting for the tenant</span>
                        @endif
                    </div>
                    <div class="tg-act">
                        <a class="btn btn-dark" href="{{ route('contracts.show', $c->tenant_id) }}" target="_blank" rel="noopener"><i class="bx bx-file" aria-hidden="true"></i>View contract<span class="sr"> of {{ $name }} (opens in a new tab)</span></a>
                        @if ($c->status === 'Active')
                            <a class="btn btn-line" href="{{ route('landlord.contracts.edit', $c->tenant_id) }}"><i class="bx bx-edit" aria-hidden="true"></i>Edit<span class="sr"> contract of {{ $name }}</span></a>
                        @endif
                    </div>
                    @if (($ended && $c->terminated_at) || $waitingToEnd)
                        <p class="tc-end">
                            @if ($ended)
                                <b>Contract ended</b> on {{ $c->end_date?->format('M j, Y') }}@if ($c->terminated_by) ({{ $c->terminated_by === 'both' ? 'early, both agreed' : 'early, after the notice period' }})@endif
                            @elseif ($agreed)
                                <b>Ends early on {{ $c->termination_end_date?->format('M j, Y') }}</b>: both sides agreed.
                            @else
                                <b>{{ $c->termination_requested_by === 'tenant' ? $name . ' asked' : 'You asked' }} to end it on {{ $c->termination_end_date?->format('M j, Y') }}.</b>
                                <a href="{{ route('contracts.show', $c->tenant_id) }}#ending">{{ $c->termination_requested_by === 'tenant' ? 'Read and confirm' : 'See the request' }}</a>
                            @endif
                        </p>
                    @endif
                </li>
            @endforeach
            </ul>
        </section>
    @endforeach
    </div>

    @if ($contracts->hasPages())
        <div class="tc-pages">{{ $contracts->links('partials.pagination') }}</div>
    @endif
</main>

<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    @include('partials.legal-links')
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>
@endsection
