@extends('tenant.layout')

@section('title', 'Bills & due dates · RSYNC')

@section('page')
    <div class="sec-head">
        <h2>Bills &amp; due dates</h2>
        <p>Check upcoming rent and utility charges for your active room.</p>
    </div>

    <div class="card requests">
        <h3 class="card-title">Next rent</h3>
        @forelse ($rentDue as $rent)
            <div class="req">
                <div class="req-top"><strong>{{ $rent->room_name }}</strong><span class="badge badge-pend">Rent</span></div>
                <p class="req-text">₱{{ number_format((float) $rent->amount, 2) }} due {{ $rent->due_date->format('M j, Y') }}</p>
            </div>
        @empty
            <p class="muted">No upcoming rent is due under your active contract.</p>
        @endforelse
    </div>

    <div class="card requests" style="margin-top:18px">
        <h3 class="card-title">Water, electricity &amp; other bills</h3>
        @if ($bills->isNotEmpty())
            <ul class="req-list">
                @foreach ($bills as $bill)
                    @php $overdue = $bill->status === 'Pending' && $bill->due_date->isBefore(today()); @endphp
                    <li class="req">
                        <div class="req-top"><strong>{{ $bill->bill_type }} · {{ $bill->tenancy?->room?->room_name ?? 'Room' }}</strong>
                            <span class="badge {{ $bill->status === 'Paid' ? 'badge-av' : ($overdue ? 'badge-bad' : 'badge-pend') }}">{{ $bill->status === 'Paid' ? 'Paid' : ($overdue ? 'Overdue' : 'Due') }}</span></div>
                        <p class="req-text">₱{{ number_format((float) $bill->amount, 2) }} · Due {{ $bill->due_date->format('M j, Y') }}</p>
                        @if ($bill->description)<p class="muted">{{ $bill->description }}</p>@endif
                        @if ($bill->status === 'Paid' && $bill->paid_at)<time class="req-date">Marked paid {{ $bill->paid_at->format('M j, Y') }}</time>@endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="muted">No utility bills have been added by your landlord yet.</p>
        @endif
    </div>
@endsection
