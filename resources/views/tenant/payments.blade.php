@extends('tenant.layout')

@section('title', 'Payments · RSYNC')

@php
    $peso = fn ($v) => '₱' . number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2);
    $first = $bookings->first();
    $today = now('Asia/Manila')->startOfDay();
    // The words on screen; the database keeps Pending / Verified.
    $word = ['Verified' => 'Confirmed', 'Pending' => 'Waiting for confirmation'];
    $chip = ['Verified' => 'av', 'Pending' => 'wait'];
@endphp

@section('page')
    <div class="page-head">
        <div>
            <h1>Payments</h1>
            @if ($first)
                <p class="summary">{{ $first->room->room_name }} · <strong>{{ $peso($first->monthly_rent ?? $first->room->price) }}</strong> a month ·
                    @if ($nextDue)
                        @php $in = (int) $today->diffInDays($nextDue->copy()->startOfDay(), false); @endphp
                        next due <strong>{{ $in <= 0 ? 'today' : ($in === 1 ? 'tomorrow' : $nextDue->format('D, M j')) }}</strong>
                    @else
                        no more rent is due under this contract
                    @endif
                </p>
            @else
                <p class="summary">Rent you have paid, and whether it was confirmed.</p>
            @endif
        </div>
    </div>

    @include('tenant.partials.flash')

    <div class="split2">
        @if ($first)
            <form class="card form-card" id="payment-form" method="POST" action="{{ route('tenant.payments.store') }}" aria-labelledby="pf-h">
                @csrf
                <h2 id="pf-h">Record a payment</h2>
                <p class="card-lead">Paid your rent? Record it here. The RSYNC team checks it and marks it as confirmed.</p>
                <div class="field">
                    <label for="p-amount">Amount</label>
                    <div class="money-in"><span aria-hidden="true">₱</span><input id="p-amount" type="number" name="amount" min="1" max="1000000" step="0.01" required inputmode="decimal" value="{{ old('amount', $first->monthly_rent ?: '') }}"></div>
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
            <h2 id="ph-h">Payment history</h2>
            @if ($payments->isNotEmpty())
                <ul class="lines">
                    @foreach ($payments as $p)
                        <li>
                            <span>{{ $p->date?->format('M j, Y') ?? 'Date not set' }}</span>
                            <span class="amt">{{ $peso($p->amount) }}</span>
                            <span class="chip {{ $chip[$p->status] ?? 'off' }}">{{ $word[$p->status] ?? $p->status }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="totals">
                    <span>Paid and confirmed: <b>{{ $peso($paidTotal) }}</b></span>
                    @if ($waitingTotal > 0)<span>Waiting for confirmation: <b>{{ $peso($waitingTotal) }}</b></span>@endif
                </p>
            @else
                <p class="muted">Nothing recorded yet. Payments you send show up here.</p>
            @endif
        </section>
    </div>
@endsection
