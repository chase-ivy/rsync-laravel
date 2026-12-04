@extends('layouts.public', ['css' => 'resources/css/landlord-tenants.css'])

@section('title', 'Bills · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap" tabindex="-1">
    <div class="page-head"><div><h1>Tenant bills</h1><p class="summary">Record a utility charge and its due date. The tenant receives an in-app notification.</p></div></div>

    @if ($msg)<div class="flash {{ $isErr ? 'err' : '' }}" role="{{ $isErr ? 'alert' : 'status' }}">{{ $msg }}</div>@endif

    <section class="tg-room" style="padding:22px;margin-bottom:24px">
        <h2>Record a bill</h2>
        @if ($tenancies->isEmpty())
            <p>No active tenants in your rooms yet.</p>
        @else
            <form method="POST" action="{{ route('landlord.bills.store') }}" class="form-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:14px;align-items:end">
                @csrf
                <label>Tenant and room
                    <select name="tenancy_id" required>
                        <option value="">Choose an active tenant</option>
                        @foreach ($tenancies as $tenancy)
                            <option value="{{ $tenancy->tenant_id }}" @selected(old('tenancy_id') == $tenancy->tenant_id)>{{ $tenancy->user?->name ?? 'Tenant' }} · {{ $tenancy->room?->room_name ?? 'Room' }}</option>
                        @endforeach
                    </select>
                    @error('tenancy_id')<small class="error">{{ $message }}</small>@enderror
                </label>
                <label>Bill type
                    <select name="bill_type" required>
                        @foreach ($types as $type)<option value="{{ $type }}" @selected(old('bill_type') === $type)>{{ $type }}</option>@endforeach
                    </select>
                    @error('bill_type')<small class="error">{{ $message }}</small>@enderror
                </label>
                <label>Amount (₱)
                    <input name="amount" type="number" min="0.01" max="1000000" step="0.01" value="{{ old('amount') }}" required>
                    @error('amount')<small class="error">{{ $message }}</small>@enderror
                </label>
                <label>Due date
                    <input name="due_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('due_date') }}" required>
                    @error('due_date')<small class="error">{{ $message }}</small>@enderror
                </label>
                <label style="grid-column:1/-1">Note (optional)
                    <input name="description" maxlength="300" value="{{ old('description') }}" placeholder="Billing period or short details">
                    @error('description')<small class="error">{{ $message }}</small>@enderror
                </label>
                <button class="btn btn-dark" type="submit">Save bill and notify tenant</button>
            </form>
            <p class="summary" style="margin-top:12px">Rent due dates are calculated from the rental contract. Use this form for variable utility and other charges.</p>
        @endif
    </section>

    <section class="tg-room" style="padding:22px">
        <h2>Recorded bills</h2>
        @if ($bills->isEmpty())
            <p>No bills recorded yet.</p>
        @else
            <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse">
                <thead><tr><th style="text-align:left;padding:10px">Tenant / room</th><th style="text-align:left;padding:10px">Bill</th><th style="text-align:left;padding:10px">Amount</th><th style="text-align:left;padding:10px">Due</th><th style="text-align:left;padding:10px">Status</th><th style="padding:10px">Action</th></tr></thead>
                <tbody>
                @foreach ($bills as $bill)
                    <tr style="border-top:1px solid #e5e7eb">
                        <td style="padding:10px">{{ $bill->tenancy?->user?->name ?? 'Former tenant' }}<br><small>{{ $bill->tenancy?->room?->room_name ?? 'Room' }}</small></td>
                        <td style="padding:10px">{{ $bill->bill_type }}@if ($bill->description)<br><small>{{ $bill->description }}</small>@endif</td>
                        <td style="padding:10px">₱{{ number_format((float) $bill->amount, 2) }}</td>
                        <td style="padding:10px">{{ $bill->due_date->format('M j, Y') }}</td>
                        <td style="padding:10px">{{ $bill->status === 'Paid' ? 'Paid' : ($bill->due_date->isBefore(today()) ? 'Overdue' : 'Pending') }}</td>
                        <td style="padding:10px;text-align:center">
                            @if ($bill->status !== 'Paid')
                                <form method="POST" action="{{ route('landlord.bills.paid', $bill->bill_id) }}">@csrf<button type="submit" class="btn btn-line">Mark paid</button></form>
                            @else
                                <span>{{ $bill->paid_at?->format('M j, Y') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
            {{ $bills->links('partials.pagination') }}
        @endif
    </section>
</main>
@endsection
