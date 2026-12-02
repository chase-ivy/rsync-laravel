@extends('layouts.public', ['css' => 'resources/css/bills.css', 'js' => 'resources/js/landlord-bills.js'])

@section('title', 'Bills · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@php
    $peso = fn ($v) => '₱' . number_format((float) $v, 2);
    $total = $reported->count() + $overdue->count() + $upcoming->count() + $paid->count();
    // "Due in 3 days" / "Due today" / "Overdue by 2 days"
    $words = function ($b) use ($today) {
        $d = $b->daysLeft($today);

        return $d < 0 ? ($d === -1 ? 'Overdue by 1 day' : 'Overdue by ' . (-$d) . ' days')
            : ($d === 0 ? 'Due today' : ($d === 1 ? 'Due tomorrow' : 'Due in ' . $d . ' days'));
    };
    $groups = [
        ['id' => 'reported', 'title' => 'Tenant says paid: please confirm', 'items' => $reported, 'empty' => null],
        ['id' => 'overdue', 'title' => 'Overdue', 'items' => $overdue, 'empty' => null],
        ['id' => 'upcoming', 'title' => 'Coming up', 'items' => $upcoming, 'empty' => 'No unpaid bills coming up.'],
        ['id' => 'paid', 'title' => 'Paid recently', 'items' => $paid, 'empty' => null],
    ];
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Bills</h1>
            <p class="summary">Rent and utility bills of your tenants. Tenants are reminded before each due date, and you are told when bills come due and when a tenant says they paid.</p>
        </div>
    </div>

    @if ($msg)
        <div class="flash {{ $isErr ? 'err' : '' }}" role="{{ $isErr ? 'alert' : 'status' }}" data-flash>
            <i class="bx {{ $isErr ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i>
            <p>{{ $msg }}</p>
            <button type="button" class="flash-x" data-flash-close aria-label="Dismiss message"><i class="bx bx-x" aria-hidden="true"></i></button>
        </div>
    @endif

    {{-- Send a bill (water, electricity, internet, other). Rent bills are made automatically from each contract. --}}
    <details class="bl-add c-card" @if ($isErr || $total === 0) open @endif>
        <summary><i class="bx bx-plus" aria-hidden="true"></i>Send a bill</summary>
        @if ($tenancies->isEmpty())
            <p class="bl-none">You have no current tenants to bill yet. Rent bills appear here by themselves once a tenant moves in.</p>
        @else
            <form method="POST" action="{{ route('landlord.bills.store') }}" class="bl-form">
                @csrf
                <div class="field">
                    <label for="b-tenant">Tenant</label>
                    <select id="b-tenant" name="tenancy_id" required>
                        @foreach ($tenancies as $t)
                            <option value="{{ $t->tenant_id }}" @selected((int) old('tenancy_id') === (int) $t->tenant_id)>{{ $t->room?->room_name }} · {{ $t->user?->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="b-type">Bill for</label>
                    <select id="b-type" name="type" required>
                        @foreach ($types as $key => $label)
                            <option value="{{ $key }}" @selected(old('type') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="b-label">Note <span class="bl-opt">(needed for Other, e.g. “Parking”)</span></label>
                    <input id="b-label" type="text" name="label" maxlength="60" value="{{ old('label') }}" placeholder="e.g. November water">
                </div>
                <div class="field">
                    <label for="b-amount">Amount (₱)</label>
                    <input id="b-amount" type="number" name="amount" min="1" step="0.01" required inputmode="decimal" value="{{ old('amount') }}">
                </div>
                <div class="field">
                    <label for="b-due">Due date</label>
                    <input id="b-due" type="date" name="due_date" required min="{{ $today->toDateString() }}" value="{{ old('due_date') }}">
                </div>
                <button type="submit" class="btn btn-dark">Send bill</button>
            </form>
        @endif
    </details>

    @if ($total === 0)
        <div class="empty">
            <h2>No bills yet</h2>
            <p>Rent bills are made automatically about a week before each rent day. Water, electricity and other bills appear once you send them.</p>
        </div>
    @else
        @foreach ($groups as $g)
            @continue ($g['items']->isEmpty() && ! $g['empty'])
            <section class="bl-sec" aria-labelledby="bl-{{ $g['id'] }}-h">
                <h2 id="bl-{{ $g['id'] }}-h">{{ $g['title'] }} <span class="n">{{ $g['items']->count() }}</span></h2>
                @forelse ($g['items'] as $b)
                    <article class="bl bl-{{ $g['id'] }}" id="bill-{{ $b->bill_id }}">
                        <div class="bl-main">
                            <h3>{{ $b->title() }} <span class="bl-amt">{{ $peso($b->amount) }}</span></h3>
                            <p class="bl-meta">{{ $b->tenancy?->user?->name ?? 'Former tenant' }} · {{ $b->tenancy?->room?->room_name }}</p>
                            <p class="bl-due">
                                @if ($b->status === 'paid')
                                    Paid {{ $b->paid_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y') }}
                                @else
                                    {{ $b->due_date?->format('D, M j, Y') }} · {{ $b->status === 'reported' ? 'Reported paid ' . $b->reported_at?->copy()->setTimezone('Asia/Manila')->format('M j') : $words($b) }}
                                @endif
                            </p>
                        </div>
                        @if ($b->status !== 'paid')
                        <div class="bl-act">
                            <form method="POST" action="{{ route('landlord.bills.paid', $b->bill_id) }}">
                                @csrf
                                <button type="submit" class="btn btn-green btn-sm">{{ $b->status === 'reported' ? 'Confirm paid' : 'Mark as paid' }}</button>
                            </form>
                            @if ($b->type !== 'rent')
                            <form method="POST" action="{{ route('landlord.bills.delete', $b->bill_id) }}" data-confirm="Remove this {{ $b->title() }} bill?">
                                @csrf
                                <button type="submit" class="btn btn-line btn-sm">Remove</button>
                            </form>
                            @endif
                        </div>
                        @endif
                    </article>
                @empty
                    <p class="bl-none">{{ $g['empty'] }}</p>
                @endforelse
            </section>
        @endforeach
    @endif
</main>
@endsection
