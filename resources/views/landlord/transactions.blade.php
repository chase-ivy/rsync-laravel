@extends('layouts.public', ['css' => 'resources/css/landlord-dashboard.css'])
@section('title', 'Transactions · RSYNC')
@section('fonts')@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500'])@endsection
@section('content')
@include('partials.public-nav')
<main class="wrap" style="max-width:1200px;margin:32px auto;padding:0 20px">
    <header style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap">
        <div><p class="eyebrow">LANDLORD OPERATIONS</p><h1>Transactions</h1><p>Records and exports include only contracts in rooms you own. Legacy rows without an unambiguous tenancy link are excluded for privacy.</p></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('landlord.finance') }}">Payments & reports</a><a href="{{ route('landlord.tenants') }}">Back to tenants</a></div>
    </header>
    @if ($msg)<div class="flash {{ str_starts_with($msg, 'err:') ? 'err' : '' }}">{{ str_starts_with($msg, 'err:') ? substr($msg, 4) : $msg }}</div>@endif
    <section class="summary-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;margin:22px 0">
        <article class="card"><small>Matching transactions</small><h2>{{ $transactions->total() }}</h2></article>
        <article class="card"><small>Matching total</small><h2>₱{{ number_format($totalAmount, 2) }}</h2></article>
        <article class="card"><small>Pending</small><h2>{{ $pendingCount }}</h2></article>
    </section>
    <section class="card" style="padding:20px;margin-bottom:20px">
        <h2>Record a transaction</h2>
        @if ($tenancies->isEmpty())<p>You need an active tenant contract before recording a transaction.</p>@else
        <form method="POST" action="{{ route('landlord.transactions.store') }}" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
            @csrf
            <label>Tenant / room<br><select name="tenancy_id" required><option value="">Choose current tenant</option>@foreach ($tenancies as $tenancy)<option value="{{ $tenancy->tenant_id }}">{{ $tenancy->user?->name }} · {{ $tenancy->room?->room_name }}</option>@endforeach</select></label>
            <label>Type<br><select name="type" required>@foreach (\App\Models\Transaction::TYPES as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach</select></label>
            <label>Amount (₱)<br><input type="number" name="amount" min="1" max="1000000" step="0.01" required></label>
            <label>Date<br><input type="date" name="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required></label>
            <label>Status<br><select name="status" required><option value="Pending">Pending</option><option value="Completed">Completed</option></select></label>
            <button class="btn btn-dark" type="submit">Save transaction</button>
        </form>@endif
    </section>
    <section class="card" style="padding:20px;margin-bottom:20px">
        <form method="GET" action="{{ route('landlord.transactions') }}" style="display:flex;gap:12px;flex-wrap:wrap;align-items:end">
            <label>Search<br><input type="search" name="q" value="{{ $filters['q'] }}" placeholder="ID, tenant, room or type"></label>
            <label>Type<br><select name="type"><option value="">All types</option>@foreach (\App\Models\Transaction::TYPES as $type)<option value="{{ $type }}" @selected($filters['type']===$type)>{{ $type }}</option>@endforeach</select></label>
            <label>Status<br><select name="status"><option value="">All statuses</option><option value="Pending" @selected($filters['status']==='Pending')>Pending</option><option value="Completed" @selected($filters['status']==='Completed')>Completed</option></select></label>
            <label>From<br><input type="date" name="from" value="{{ $filters['from'] }}"></label>
            <label>To<br><input type="date" name="to" value="{{ $filters['to'] }}"></label>
            <button class="btn btn-dark" type="submit">Filter</button><a class="btn btn-ghost" href="{{ route('landlord.transactions') }}">Clear</a>
        </form>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px">
            <a class="btn btn-ghost" href="{{ route('landlord.transactions.print', request()->query()) }}" target="_blank" rel="noopener">Print report</a>
            <a class="btn btn-ghost" href="{{ route('landlord.transactions.export.pdf', request()->query()) }}">Download PDF</a>
            <a class="btn btn-ghost" href="{{ route('landlord.transactions.export.csv', request()->query()) }}">Download CSV</a>
        </div>
    </section>
    <section class="card" style="padding:20px"><h2>Transaction history</h2><div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
        <thead><tr><th>ID</th><th>Tenant</th><th>Room</th><th>Type</th><th>Date</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead><tbody>
        @forelse ($transactions as $transaction)
            <tr><td>{{ $transaction->transaction_id }}</td><td>{{ $transaction->user?->name ?? 'Deleted user' }}</td><td>{{ $transaction->tenancy?->room?->room_name ?? '—' }}</td><td>{{ $transaction->type }}</td><td>{{ $transaction->date?->format('M j, Y') }}</td><td>₱{{ number_format((float) $transaction->amount, 2) }}</td><td>{{ $transaction->status }}</td><td>@if ($transaction->status === 'Pending')<form method="POST" action="{{ route('landlord.transactions.paid', $transaction->transaction_id) }}">@csrf<button class="btn btn-dark" type="submit">Mark as paid</button></form>@else<span>—</span>@endif</td></tr>
        @empty<tr><td colspan="8">No transaction records match these filters.</td></tr>@endforelse
        </tbody></table></div>{{ $transactions->links('partials.pagination') }}</section>
</main>
@endsection
