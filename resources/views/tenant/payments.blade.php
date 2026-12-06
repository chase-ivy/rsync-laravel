@extends('tenant.layout')

@section('title', 'Payments · RSYNC')

@php
    $peso = fn ($v) => '₱' . number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2);
    $several = $bookings->count() > 1;
    $today = now('Asia/Manila')->startOfDay();
    $first = fn ($t) => \App\Support\TenantRooms::landlordFirst($t);
    $byId = $bookings->keyBy('tenant_id');
    // One status set everywhere (UI review 10): Waiting (amber) and Confirmed (green). The database keeps Pending / Verified.
    $chip = ['Verified' => 'av', 'Pending' => 'wait'];
    $payWord = function ($p) use ($byId, $first, $bookings) {
        if ($p->status === 'Verified') {
            return 'Confirmed';
        }
        $t = $byId[$p->tenancy_id] ?? ($bookings->count() === 1 ? $bookings->first() : null);

        return $t ? 'Waiting for ' . $first($t) : 'Waiting';
    };
    $roomOf = fn ($tenancyId) => $byId[$tenancyId]?->room?->room_name;
@endphp

@section('page')
    <div class="page-head">
        <div>
            <h1>Payments</h1>
            @if ($picked)
                <p class="summary">{{ $picked->room->room_name }} · <strong>{{ $peso($picked->monthly_rent ?? $picked->room->price) }}</strong> a month ·
                    @if ($nextDue)
                        @php $in = (int) $today->diffInDays($nextDue->copy()->startOfDay(), false); @endphp
                        next due <strong>{{ $in <= 0 ? 'today' : ($in === 1 ? 'tomorrow' : $nextDue->format('D, M j')) }}</strong>
                    @else
                        no more rent is due under this contract
                    @endif
                </p>
            @elseif ($several)
                <p class="summary">Each room has its own rent and landlord. Pick a room, or see all of them here.</p>
            @else
                <p class="summary">Rent you have paid, and whether your landlord confirmed it.</p>
            @endif
        </div>
    </div>

    @include('tenant.partials.room-switch', ['rooms' => $bookings, 'route' => 'tenant.payments', 'allRooms' => true])

    @include('tenant.partials.flash')

    @if ($openBills->isNotEmpty() || $paidBills->isNotEmpty() || $bookings->isNotEmpty())
        @php
            $billPeso = fn ($v) => '₱' . number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2);
            $billWords = function ($b) use ($billToday) {
                $d = $b->daysLeft($billToday);

                return $d < 0 ? ($d === -1 ? '1 day late' : (-$d) . ' days late')
                    : ($d === 0 ? 'Due today' : ($d === 1 ? 'Due tomorrow' : 'Due in ' . $d . ' days'));
            };
            $billOwed = $openBills->where('status', 'unpaid')->sum('amount');
            $billsFrom = $picked ? $first($picked) : ($several ? 'your landlords' : 'your landlord');
        @endphp
        <section class="card bills-card" id="bills" aria-labelledby="bills-h" tabindex="-1">
            <div class="bills-h">
                <h2 id="bills-h">Bills from {{ $billsFrom }}</h2>
                @if ($billOwed > 0)<p class="bills-owed">To pay: <b>{{ $billPeso($billOwed) }}</b></p>@endif
            </div>
            @if ($openBills->isNotEmpty())
                <p class="card-lead">Paid a bill? Press I've paid so {{ $billsFrom }} can confirm it. You get a reminder before each due date.</p>
                <ul class="bills">
                    @foreach ($openBills as $b)
                        @php $late = $b->daysLeft($billToday) < 0; $stay = $byId[$b->tenancy_id] ?? null; @endphp
                        <li id="bill-{{ $b->bill_id }}" class="{{ $late && $b->status === 'unpaid' ? 'late' : '' }}">
                            <div class="bill-main">
                                <strong>{{ $b->title() }} <span class="amt">{{ $billPeso($b->amount) }}</span></strong>
                                <span class="bill-meta">
                                    @if ($several && ! $picked){{ $b->tenancy?->room?->room_name }} · @endif
                                    Due {{ $b->due_date?->format('D, M j') }}
                                </span>
                            </div>
                            @if ($b->status === 'reported')
                                <span class="chip wait">Waiting for {{ $first($stay) }}</span>
                            @else
                                <span class="chip {{ $late ? 'late' : ($b->daysLeft($billToday) <= 1 ? 'wait' : 'off') }}">{{ $billWords($b) }}</span>
                                <form method="POST" action="{{ route('tenant.bills.paid', $b->bill_id) }}" class="bill-pay">
                                    @csrf
                                    <button type="submit" class="btn btn-dark"><i class="bx bx-check" aria-hidden="true"></i>I've paid<span class="sr"> {{ $b->title() }}, {{ $billPeso($b->amount) }}</span></button>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted">No bills to pay right now. When {{ $billsFrom }} sends a bill, or rent is due soon, it shows here.</p>
            @endif
            @if ($paidBills->isNotEmpty())
                <h3 class="bills-sub">Paid bills</h3>
                <ul class="lines">
                    @foreach ($paidBills as $b)
                        <li>
                            <span>{{ $b->title() }}@if ($several && ! $picked) · {{ $b->tenancy?->room?->room_name }}@endif · {{ $b->paid_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y') }}</span>
                            <span class="amt">{{ $billPeso($b->amount) }}</span>
                            <span class="chip av">Confirmed</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    <div class="split2">
        @if ($bookings->isNotEmpty())
            @php $formRoom = $picked ?? ($several ? null : $bookings->first()); @endphp
            <form class="card form-card" id="payment-form" method="POST" action="{{ route('tenant.payments.store') }}" aria-labelledby="pf-h">
                @csrf
                <h2 id="pf-h">Record a payment</h2>
                @if ($formRoom)
                    <input type="hidden" name="tenancy_id" value="{{ $formRoom->tenant_id }}">
                    <p class="card-lead">@if ($several)For <span class="for-room">{{ $formRoom->room->room_name }}</span>. @endif Paid your rent? Record it here. {{ ucfirst($first($formRoom)) }} checks it, and then it shows as Confirmed.</p>
                @else
                    {{-- Phase B: no room chosen yet, so the form asks (the server checks the answer is one of the tenant's own rooms). --}}
                    <fieldset class="room-pick">
                        <legend>Which room is this for?</legend>
                        @foreach ($bookings as $b)
                            <label>
                                <input type="radio" name="tenancy_id" value="{{ $b->tenant_id }}" required @checked((string) old('tenancy_id') === (string) $b->tenant_id)>
                                <b>{{ $b->room->room_name }}</b>
                                <span class="s">{{ $peso($b->monthly_rent ?? $b->room->price) }} a month · {{ $first($b) }} checks it</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endif
                <div class="field">
                    <label for="p-amount">Amount</label>
                    <div class="money-in"><span aria-hidden="true">₱</span><input id="p-amount" type="number" name="amount" min="1" max="1000000" step="0.01" required inputmode="decimal" value="{{ old('amount', $formRoom?->monthly_rent ?: '') }}"></div>
                </div>
                <div class="field">
                    <label for="p-date">Date paid</label>
                    <input id="p-date" type="date" name="date" required min="2020-01-01" max="{{ now()->toDateString() }}" value="{{ old('date', now()->toDateString()) }}">
                </div>
                <button type="submit" class="btn btn-dark">Send payment</button>
            </form>
        @else
            <section class="card" aria-labelledby="pf-h">
                <h2 id="pf-h">Record a payment</h2>
                <p class="card-lead">You can record payments once you are renting a room.</p>
                <a class="btn btn-line" href="{{ route('rooms.index') }}"><i class="bx bx-search" aria-hidden="true"></i>Find a room</a>
            </section>
        @endif

        <section class="card" aria-labelledby="ph-h">
            <h2 id="ph-h">{{ $several && $picked ? $picked->room->room_name . ': payment history' : 'Payment history' }}</h2>
            @if ($payments->isNotEmpty())
                <ul class="lines">
                    @foreach ($payments as $p)
                        <li>
                            <span>{{ $p->date?->format('M j, Y') ?? 'Date not set' }}@if ($several && ! $picked && $roomOf($p->tenancy_id))<br><span class="room-name-tag">{{ $roomOf($p->tenancy_id) }}</span>@endif</span>
                            <span class="amt">{{ $peso($p->amount) }}</span>
                            <span class="chip {{ $chip[$p->status] ?? 'off' }}">{{ $payWord($p) }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="totals">
                    <span>Paid and confirmed: <b>{{ $peso($paidTotal) }}</b></span>
                    @if ($waitingTotal > 0)<span>Waiting: <b>{{ $peso($waitingTotal) }}</b></span>@endif
                </p>
            @else
                <p class="muted">Nothing recorded yet. Payments you send show up here.</p>
            @endif
        </section>
    </div>
@endsection
