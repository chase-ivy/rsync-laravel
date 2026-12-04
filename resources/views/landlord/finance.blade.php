@extends('layouts.public', ['css' => 'resources/css/landlord-dashboard.css'])
@section('title', 'Payments & reports · RSYNC')
@section('fonts')@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500'])@endsection
@section('content')
@include('partials.public-nav')
<main class="wrap" style="max-width:1180px;margin:32px auto;padding:0 20px">
    <header style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap">
        <div><p class="eyebrow">LANDLORD OPERATIONS</p><h1>Payments & reports</h1><p>Only payment records for tenancies in rooms you own are shown here. Older records not linked to a specific tenancy are intentionally excluded.</p></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('landlord.transactions') }}">Transaction records & exports</a><a href="{{ route('landlord.tenants') }}">Back to tenants</a></div>
    </header>
    @if ($msg)<div class="flash {{ str_starts_with($msg, 'err:') ? 'err' : '' }}">{{ str_starts_with($msg, 'err:') ? substr($msg, 4) : $msg }}</div>@endif
    <section class="summary-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin:22px 0">
        <article class="card"><small>Matching payments</small><h2>{{ $payments->total() }}</h2></article>
        <article class="card"><small>Matching amount</small><h2>₱{{ number_format($totalAmount, 2) }}</h2></article>
        <article class="card"><small>Confirmed</small><h2>₱{{ number_format($verifiedAmount, 2) }}</h2></article>
        <article class="card"><small>Awaiting your review</small><h2>{{ $pendingCount }}</h2></article>
    </section>
    <section class="card" style="padding:20px;margin-bottom:20px">
        <form method="GET" action="{{ route('landlord.finance') }}" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
            <label>Search tenant or room<br><input type="search" name="q" value="{{ $filters['q'] }}" maxlength="100"></label>
            <label>Status<br><select name="status"><option value="">All</option><option value="Pending" @selected($filters['status']==='Pending')>Pending</option><option value="Verified" @selected($filters['status']==='Verified')>Confirmed</option></select></label>
            <label>From<br><input type="date" name="from" value="{{ $filters['from'] }}"></label>
            <label>To<br><input type="date" name="to" value="{{ $filters['to'] }}"></label>
            <button class="btn btn-dark" type="submit">Filter</button>
            <a class="btn btn-ghost" href="{{ route('landlord.finance') }}">Clear</a>
        </form>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px">
            <a class="btn btn-ghost" href="{{ route('landlord.finance.print', request()->query()) }}" target="_blank" rel="noopener">Print report</a>
            <a class="btn btn-ghost" href="{{ route('landlord.finance.export.pdf', request()->query()) }}">Download PDF</a>
            <a class="btn btn-ghost" href="{{ route('landlord.finance.export.csv', request()->query()) }}">Download CSV</a>
        </div>
    </section>
    <section class="card" style="padding:20px">
        <h2>Tenant payment records</h2>
        <p>Confirm a payment after checking your own receipt or records. Confirmation does not mean RSYNC has independently verified the transfer.</p>
        <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
            <thead><tr><th>Tenant</th><th>Room</th><th>Date paid</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            @forelse ($payments as $payment)
                <tr><td>{{ $payment->user?->name ?? 'Deleted user' }}<br><small>{{ $payment->user?->email }}</small></td><td>{{ $payment->tenancy?->room?->room_name ?? '—' }}</td><td>{{ $payment->date?->format('M j, Y') }}</td><td>₱{{ number_format((float) $payment->amount, 2) }}</td><td>{{ $payment->status === 'Verified' ? 'Confirmed' : 'Pending' }}</td><td>
                    @if ($payment->status === 'Pending')<form method="POST" action="{{ route('landlord.payments.verify', $payment->payment_id) }}">@csrf<button class="btn btn-dark" type="submit">Confirm</button></form>@else<span>—</span>@endif
                </td></tr>
            @empty<tr><td colspan="6">No payment records match these filters.</td></tr>@endforelse
            </tbody>
        </table></div>
        {{ $payments->links('partials.pagination') }}
    </section>
</main>
@endsection
