@extends('tenant.layout')

@section('title', 'Payment · RSYNC')

@section('page')
@php
    $peso = fn ($v) => '₱' . number_format((float) $v, 2);
    $firstBooking = $bookings->first();
@endphp

    <div class="sec-head">
        <h2>Payment</h2>
        <p>Record rent you have paid. Your landlord or the admin confirms it.</p>
    </div>

    <div class="narrow">
        @if ($bookings->isEmpty())
            <div class="card empty">
                <i class="bx bx-wallet" aria-hidden="true"></i>
                <p>You can submit payments once you are renting a room.</p>
            </div>
        @else
            <form class="card form" method="POST" action="{{ route('tenant.payments.store') }}">
                @csrf
                <h3 class="card-title">Record a payment</h3>
                @if ($nextDue)
                    <p class="muted">{{ $firstBooking->room->room_name }}: {{ $peso($firstBooking->monthly_rent ?? $firstBooking->room->price) }} due {{ $nextDue->format('D, M j') }}.</p>
                @endif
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
            <p class="more"><a href="{{ route('tenant.payment-history') }}">See your payment history</a></p>
        @endif
    </div>
@endsection
