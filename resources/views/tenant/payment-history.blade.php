@extends('tenant.layout')

@section('title', 'Payment history · RSYNC')

@section('page')
@php
    $peso = fn ($v) => '₱' . number_format((float) $v, 2);
@endphp

    <div class="sec-head sec-bar">
        <div>
            <h2>Payment history</h2>
            <p>Every payment you recorded, newest first.</p>
        </div>
        <a href="{{ route('tenant.payments') }}" class="btn btn-line"><i class="bx bx-plus" aria-hidden="true"></i>Record a payment</a>
    </div>

    <div class="card history">
        @if ($payments->isNotEmpty())
            <table class="pay-table">
                <thead><tr><th scope="col">Date paid</th><th scope="col">Amount</th><th scope="col">Status</th></tr></thead>
                <tbody>
                @foreach ($payments as $p)
                    <tr>
                        <td>{{ $p->date?->format('M d, Y') }}</td>
                        <td class="num">{{ $peso($p->amount) }}</td>
                        <td><span class="badge {{ $p->status === 'Verified' ? 'badge-av' : 'badge-pend' }}">{{ $p->status }}</span></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="pay-totals">
                <span>Paid and confirmed: <strong>{{ $peso($paidTotal) }}</strong></span>
                @if ($waitingTotal > 0)<span>Waiting for confirmation: <strong>{{ $peso($waitingTotal) }}</strong></span>@endif
            </p>
        @else
            <p class="muted">Nothing recorded yet. Payments you submit show up here.</p>
        @endif
    </div>
@endsection
