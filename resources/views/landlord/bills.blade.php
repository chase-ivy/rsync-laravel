{{--
    Landlord: Bills. Rent bills (made by themselves from each contract) and the water, electricity, internet or
    other bills the landlord sends. Only bills of this landlord's own tenants (LandlordBillController).
    Desktop: the lists on the left, "Send a bill" on the right. Phones: one column, "Send a bill" folds open.
    Styles: resources/css/bills.css. Script: resources/js/landlord-bills.js (the page works without it).
--}}
@extends('layouts.public', ['css' => 'resources/css/bills.css', 'js' => 'resources/js/landlord-bills.js'])

@section('title', 'Bills · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@php
    $peso = fn ($v) => '₱' . number_format((float) $v, fmod((float) $v, 1.0) === 0.0 ? 0 : 2);
    $plural = fn (int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);
    $open = $reported->count() + $overdue->count() + $upcoming->count();
    $total = $open + $paid->count();
    $unpaidSum = $overdue->sum('amount') + $upcoming->sum('amount') + $reported->sum('amount');
    // "Due in 3 days" / "Due today" / "1 day late"
    $words = function ($b) use ($today) {
        $d = $b->daysLeft($today);

        return $d < 0 ? ($d === -1 ? '1 day late' : (-$d) . ' days late')
            : ($d === 0 ? 'Due today' : ($d === 1 ? 'Due tomorrow' : 'Due in ' . $d . ' days'));
    };
    $groups = [
        ['id' => 'reported', 'title' => 'Tenant says paid', 'lead' => 'Check that the money arrived, then confirm it.', 'items' => $reported],
        ['id' => 'overdue', 'title' => 'Late', 'lead' => null, 'items' => $overdue],
        ['id' => 'upcoming', 'title' => 'Coming up', 'lead' => null, 'items' => $upcoming],
        ['id' => 'paid', 'title' => 'Paid recently', 'lead' => null, 'items' => $paid],
    ];
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Bills</h1>
            <p class="summary">
                @if ($open)
                    <strong>{{ $peso($unpaidSum) }}</strong> not paid yet
                    @if ($overdue->count()) · <strong>{{ $plural($overdue->count(), 'bill', 'bills') }}</strong> late @endif
                    @if ($reported->count()) · <strong>{{ $reported->count() }}</strong> to confirm @endif
                @else
                    Rent and other bills of your tenants. Tenants get a reminder before each due date.
                @endif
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

    <div class="bl-layout">
        <div class="bl-lists">
            @if ($total === 0)
                <div class="empty">
                    <h2>No bills yet</h2>
                    <p>Rent bills appear here by themselves a week before each rent day. Water, electricity and other bills appear once you send them.</p>
                </div>
            @else
                @foreach ($groups as $g)
                    @continue ($g['items']->isEmpty() && $g['id'] !== 'upcoming')
                    <section class="bl-sec" id="bills-{{ $g['id'] }}" aria-labelledby="bl-{{ $g['id'] }}-h">
                        <div class="bl-sec-h">
                            <h2 id="bl-{{ $g['id'] }}-h">{{ $g['title'] }} <span class="n">{{ $g['items']->count() }}</span></h2>
                            @if ($g['lead'])<p>{{ $g['lead'] }}</p>@endif
                        </div>
                        @forelse ($g['items'] as $b)
                            @php
                                $tenantName = $b->tenancy?->user?->name ?? 'Former tenant';
                                $roomName = $b->tenancy?->room?->room_name ?? 'Room removed';
                            @endphp
                            <article class="bl bl-{{ $g['id'] }}" id="bill-{{ $b->bill_id }}" aria-labelledby="bill-{{ $b->bill_id }}-t">
                                <div class="bl-main">
                                    <h3 id="bill-{{ $b->bill_id }}-t"><span class="bl-what">{{ $b->title() }}</span> <span class="bl-amt">{{ $peso($b->amount) }}</span></h3>
                                    <p class="bl-meta"><b>{{ $tenantName }}</b> · {{ $roomName }}</p>
                                    <p class="bl-due">
                                        @if ($b->status === 'paid')
                                            <span class="st ok">Paid</span> {{ $b->paid_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y') }}
                                        @elseif ($b->status === 'reported')
                                            <span class="st info">Tenant says paid</span> {{ $b->reported_at?->copy()->setTimezone('Asia/Manila')->format('M j') }} · due {{ $b->due_date?->format('M j') }}
                                        @else
                                            <span class="st {{ $b->daysLeft($today) < 0 ? 'late' : ($b->daysLeft($today) <= 1 ? 'due' : 'off') }}">{{ $words($b) }}</span> {{ $b->due_date?->format('D, M j, Y') }}
                                        @endif
                                    </p>
                                </div>
                                @if ($b->status !== 'paid')
                                    <div class="bl-act">
                                        <form method="POST" action="{{ route('landlord.bills.paid', $b->bill_id) }}">
                                            @csrf
                                            <button type="submit" class="btn {{ $b->status === 'reported' ? 'btn-dark' : 'btn-line' }}"><i class="bx bx-check" aria-hidden="true"></i>{{ $b->status === 'reported' ? 'Confirm paid' : 'Mark as paid' }}<span class="sr">: {{ $b->title() }}, {{ $tenantName }}</span></button>
                                        </form>
                                        @if ($b->type !== 'rent')
                                            <form method="POST" action="{{ route('landlord.bills.delete', $b->bill_id) }}" data-confirm="Remove the {{ $b->title() }} bill of {{ $tenantName }}? They will no longer see it.">
                                                @csrf
                                                <button type="submit" class="btn-quiet"><i class="bx bx-trash" aria-hidden="true"></i>Remove<span class="sr"> the {{ $b->title() }} bill of {{ $tenantName }}</span></button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </article>
                        @empty
                            <p class="bl-none">Nothing coming up.</p>
                        @endforelse
                    </section>
                @endforeach
            @endif
        </div>

        <aside class="bl-side" aria-label="Send a bill">
            <details class="bl-add" id="send" open data-send>
                <summary><span><i class="bx bx-plus" aria-hidden="true"></i>Send a bill</span><i class="bx bx-chevron-down bl-chev" aria-hidden="true"></i></summary>
                @if ($tenancies->isEmpty())
                    <p class="bl-none">You have no current tenants to bill yet. Rent bills appear here by themselves once a tenant moves in.</p>
                @else
                    <form method="POST" action="{{ route('landlord.bills.store') }}" class="bl-form">
                        @csrf
                        <p class="hint">For water, electricity, internet or anything else. The tenant gets a notice right away. Rent bills are made by themselves from each contract.</p>
                        <div class="field">
                            <label for="b-tenant">Tenant</label>
                            <select id="b-tenant" name="tenancy_id" required>
                                @foreach ($tenancies as $t)
                                    <option value="{{ $t->tenant_id }}" @selected((int) old('tenancy_id') === (int) $t->tenant_id)>{{ $t->user?->name ?? 'Tenant' }} · {{ $t->room?->room_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="b-type">Bill for</label>
                            <select id="b-type" name="type" required data-bill-type>
                                @foreach ($types as $key => $label)
                                    <option value="{{ $key }}" @selected(old('type') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="b-label">Note <span class="opt" data-label-opt>(optional)</span></label>
                            <input id="b-label" type="text" name="label" maxlength="60" value="{{ old('label') }}" placeholder="For example: November water" aria-describedby="b-label-hint">
                            <p class="hint" id="b-label-hint">Needed when the bill is for Other, for example Parking.</p>
                        </div>
                        <div class="bl-row2">
                            <div class="field">
                                <label for="b-amount">Amount</label>
                                <div class="money"><span aria-hidden="true">₱</span><input id="b-amount" class="input" type="number" name="amount" min="1" max="1000000" step="0.01" required inputmode="decimal" value="{{ old('amount') }}"></div>
                            </div>
                            <div class="field">
                                <label for="b-due">Due date</label>
                                <input id="b-due" type="date" name="due_date" required min="{{ $today->toDateString() }}" max="{{ $today->copy()->addYear()->toDateString() }}" value="{{ old('due_date') }}">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-dark bl-send"><i class="bx bx-send" aria-hidden="true"></i>Send bill</button>
                    </form>
                @endif
            </details>
            <p class="bl-help"><i class="bx bx-bell" aria-hidden="true"></i><span>Tenants are reminded a week before, the day before and on the due day. You get a notice when bills come due, when they are late and when a tenant says they paid.</span></p>
        </aside>
    </div>
</main>
<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    @include('partials.legal-links')
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>
@endsection
