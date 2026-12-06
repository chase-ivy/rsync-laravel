@extends('tenant.layout')

@section('title', 'Payments · RSYNC')

@php
    $peso = fn ($v) => '₱' . number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2);
    $first = $bookings->first();
    $today = now('Asia/Manila')->startOfDay();
    // The words on screen; the database keeps Pending / Verified.
    $word = ['Verified' => 'Confirmed', 'Pending' => 'Waiting for confirmation', 'Rejected' => 'Not accepted'];
    $chip = ['Verified' => 'av', 'Pending' => 'wait', 'Rejected' => 'off'];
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
            <form class="card form-card" id="payment-form" method="POST" action="{{ route('tenant.payments.store') }}" aria-labelledby="pf-h" data-confirm="Send this payment to the RSYNC team to check?">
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
                <div class="field">
                    <label for="p-method">How did you pay?</label>
                    <select id="p-method" name="method" required aria-describedby="p-help">
                        <option value="" disabled @selected(! old('method'))>Choose a payment method</option>
                        @foreach (\App\Models\Payment::METHODS as $key => $m)
                            <option value="{{ $key }}" @selected(old('method') === $key) data-help="{{ $m['help'] }}">{{ $m['label'] }}</option>
                        @endforeach
                    </select>
                    <small id="p-help">Pick a method to see what to do.</small>
                </div>
                <div class="field">
                    <label for="p-ref">Reference number <span class="muted">(needed for GCash and bank transfer)</span></label>
                    <input id="p-ref" type="text" name="reference" maxlength="60" placeholder="e.g. 5012 345 678" value="{{ old('reference') }}" autocomplete="off">
                </div>
                <script>
                    (function () {
                        var s = document.getElementById('p-method'), h = document.getElementById('p-help');
                        function show() { var o = s.options[s.selectedIndex]; h.textContent = o && o.dataset.help ? o.dataset.help : 'Pick a method to see what to do.'; }
                        s.addEventListener('change', show); show();
                    })();
                </script>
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
                            @if ($p->method)<small class="muted">{{ \App\Models\Payment::METHODS[$p->method]['label'] ?? '' }}@if ($p->reference) · Ref. {{ $p->reference }}@endif</small>@endif
                            @if ($p->status === 'Rejected' && $p->note)<small class="muted">Reason: {{ $p->note }}</small>@endif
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
