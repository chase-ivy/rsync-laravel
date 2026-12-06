{{--
    Landlord: Money (ported from feature/lease-admin-update, Zhoul09). Two tabs:
    - Tenant payments ($tab = payments): what tenants recorded; Confirm after checking your own records.
    - Transactions ($tab = transactions): records you keep; Record a transaction, Mark as paid.
    Filters (folded behind Filter), CSV and a printable page (Print or save as PDF). Only records of contracts in your own rooms (LandlordFinanceController).
    Rows are cards (no table), so nothing scrolls sideways on phones. Styles: resources/css/finance.css.
--}}
@extends('layouts.public', ['css' => 'resources/css/finance.css', 'js' => 'resources/js/public-nav.js'])

@section('title', ($tab === 'payments' ? 'Tenant payments' : 'Transactions') . ' · Money · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@php
    $isPay = $tab === 'payments';
    $route = $isPay ? 'landlord.finance' : 'landlord.transactions';
    $peso = fn ($v) => '₱' . number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2);
    $active = array_filter($filters, fn ($v) => $v !== '');
    $statusWords = $isPay ? ['Pending' => 'Waiting for you', 'Verified' => 'Confirmed'] : ['Pending' => 'Waiting', 'Completed' => 'Paid'];
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Money</h1>
            <p class="summary">Payments and records of the contracts in your rooms. Rent and utility bills with reminders are on the <a class="summary-link" href="{{ route('landlord.bills') }}">Bills</a> page.</p>
        </div>
    </div>

    <nav class="fin-seg" aria-label="Money">
        <a href="{{ route('landlord.finance') }}" @if ($isPay) aria-current="page" @endif>Tenant payments</a>
        <a href="{{ route('landlord.transactions') }}" @if (! $isPay) aria-current="page" @endif>Transactions</a>
    </nav>

    @if ($msg)
        <div class="flash {{ $isErr ? 'err' : '' }}" role="{{ $isErr ? 'alert' : 'status' }}">
            <i class="bx {{ $isErr ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i>
            <p>{{ $msg }}</p>
        </div>
    @endif

    <ul class="fin-tiles" aria-label="Totals for what is shown">
        @foreach ($tiles as [$label, $value])
            <li><span>{{ $label }}</span><b>{{ $value }}</b></li>
        @endforeach
    </ul>

    <div class="fin-layout">
        <div class="fin-main">
            <div class="fin-list-h">
                <h2>{{ $isPay ? 'Payments from tenants' : 'Your records' }} <span class="n">{{ $rows->total() }}</span></h2>
                <div class="fin-export">
                    <a href="{{ route($route . '.export.csv', $active) }}"><i class="bx bx-download" aria-hidden="true"></i>Download CSV</a>
                    <a href="{{ route($route . '.report', $active) }}" target="_blank" rel="noopener"><i class="bx bx-printer" aria-hidden="true"></i>Print or save as PDF<span class="sr"> (opens in a new tab)</span></a>
                </div>
            </div>
            @if ($isPay)
                <p class="fin-note">Confirm a payment after you checked your own receipt or bank record. RSYNC does not check transfers.</p>
            @endif

            {{-- UI review 6: the list comes first ("Waiting for you" on top); the filters fold behind a Filter button. --}}
            <details class="fin-fold" @if ($active) open @endif>
                <summary class="btn btn-line"><i class="bx bx-filter" aria-hidden="true"></i>Filter{{ $active ? ' (' . count($active) . ' on)' : '' }}</summary>
                <form class="fin-filter c-card" method="GET" action="{{ route($route) }}" role="search" aria-label="Filter {{ $isPay ? 'payments' : 'transactions' }}">
                <div class="field">
                    <label for="f_q">Search</label>
                    <input id="f_q" type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="{{ $isPay ? 'Tenant or room' : 'ID, tenant or room' }}">
                </div>
                @unless ($isPay)
                    <div class="field">
                        <label for="f_type">Type</label>
                        <select id="f_type" name="type">
                            <option value="">All types</option>
                            @foreach (\App\Models\Transaction::TYPES as $type)
                                <option value="{{ $type }}" @selected($filters['type'] === $type)>{{ $type }}</option>
                            @endforeach
                        </select>
                    </div>
                @endunless
                <div class="field">
                    <label for="f_status">Status</label>
                    <select id="f_status" name="status">
                        <option value="">All</option>
                        @foreach ($statusWords as $key => $word)
                            <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $word }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="f_from">From</label>
                    <input id="f_from" type="date" name="from" value="{{ $filters['from'] }}">
                </div>
                <div class="field">
                    <label for="f_to">To</label>
                    <input id="f_to" type="date" name="to" value="{{ $filters['to'] }}">
                </div>
                <div class="fin-filter-act">
                    <button type="submit" class="btn btn-dark">Show</button>
                    @if ($active)<a class="btn btn-line" href="{{ route($route) }}">Clear</a>@endif
                </div>
            </form>

            </details>
            <ul class="fin-list">
                @forelse ($rows as $r)
                    @php
                        $id = $isPay ? $r->payment_id : $r->transaction_id;
                        $who = $r->user?->name ?? 'Former tenant';
                        $pending = $r->status === 'Pending';
                    @endphp
                    <li class="fin-row {{ $pending ? 'is-pending' : '' }}">
                        <div class="fin-main-c">
                            <p class="fin-amt">{{ $peso($r->amount) }} <span class="fin-what">{{ $isPay ? 'payment' : $r->type }}</span></p>
                            <p class="fin-meta"><b>{{ $who }}</b> · {{ $r->tenancy?->room?->room_name ?? 'Room removed' }}</p>
                            <p class="fin-meta">{{ $r->date?->format('M j, Y') }} · {{ $isPay ? 'No. ' . $id : $id }}</p>
                        </div>
                        <div class="fin-side">
                            <span class="st {{ $pending ? 'due' : 'ok' }}">{{ $statusWords[$r->status] ?? $r->status }}</span>
                            @if ($pending)
                                <form method="POST" action="{{ $isPay ? route('landlord.payments.verify', $id) : route('landlord.transactions.paid', $id) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-dark">{{ $isPay ? 'Confirm' : 'Mark as paid' }}<span class="sr"> {{ $peso($r->amount) }} from {{ $who }}</span></button>
                                </form>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="fin-empty">{{ $active ? 'Nothing matches these filters.' : ($isPay ? 'No payments yet. When a tenant records a payment, it shows here.' : 'No records yet. Record one with the form.') }}</li>
                @endforelse
            </ul>
            {{ $rows->links('partials.pagination') }}
        </div>

        @unless ($isPay)
            <aside class="fin-side-col">
                <form class="c-card fin-add" method="POST" action="{{ route('landlord.transactions.store') }}" aria-labelledby="add-h">
                    @csrf
                    <h2 id="add-h">Record a transaction</h2>
                    @if ($tenancies->isEmpty())
                        <p class="c-hint">You need a current tenant first.</p>
                    @else
                        <div class="field">
                            <label for="t_tenancy">Tenant</label>
                            <select id="t_tenancy" name="tenancy_id" required>
                                <option value="">Choose</option>
                                @foreach ($tenancies as $t)
                                    <option value="{{ $t->tenant_id }}" @selected((string) old('tenancy_id') === (string) $t->tenant_id)>{{ $t->user?->name ?? 'Former user' }} · {{ $t->room?->room_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="t_type">Type</label>
                            <select id="t_type" name="type" required>
                                @foreach (\App\Models\Transaction::TYPES as $type)
                                    <option value="{{ $type }}" @selected(old('type') === $type)>{{ $type }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row2">
                            <div class="field">
                                <label for="t_amount">Amount (₱)</label>
                                <input id="t_amount" type="number" name="amount" min="1" max="1000000" step="0.01" inputmode="decimal" required value="{{ old('amount') }}">
                            </div>
                            <div class="field">
                                <label for="t_date">Date</label>
                                <input id="t_date" type="date" name="date" required value="{{ old('date', now('Asia/Manila')->toDateString()) }}" max="{{ now('Asia/Manila')->toDateString() }}">
                            </div>
                        </div>
                        <fieldset class="field">
                            <legend class="flabel">Status</legend>
                            <div class="fin-radios">
                                <label><input type="radio" name="status" value="Completed" @checked(old('status', 'Completed') === 'Completed')> Paid</label>
                                <label><input type="radio" name="status" value="Pending" @checked(old('status') === 'Pending')> Waiting</label>
                            </div>
                        </fieldset>
                        <button type="submit" class="btn btn-dark">Save record</button>
                    @endif
                </form>
            </aside>
        @endunless
    </div>
</main>
@endsection
