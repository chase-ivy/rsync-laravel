@extends('admin.layout')

@section('title', 'Reports · RSYNC')

@php
    $link = fn (array $q) => route('admin.reports', array_filter($q));
@endphp

@section('page')
<div class="page-head">
    <div>
        <h1>Reports</h1>
        <p class="adm-sub">What tenants reported about a listing or a landlord. {{ $flagAt }} or more open reports about the same room are flagged.</p>
    </div>
</div>
@include('admin.partials-report-tabs')

<section class="adm-card" aria-labelledby="r-h">
    <div class="adm-card-h"><h2 id="r-h">Listings and landlords</h2><small>{{ $reports->total() }} shown</small></div>
    <nav aria-label="Show reports">
        <ul class="chips">
            @foreach ([null => 'All', 'open' => 'Open', 'Resolved' => 'Resolved'] as $key => $label)
                <li><a href="{{ $link(['status' => $key, 'type' => $type]) }}" @if ($status === ($key ?: null)) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
        </ul>
        <ul class="chips">
            @foreach ([null => 'Listings and landlords', 'listing' => 'Listings', 'landlord' => 'Landlords'] as $key => $label)
                <li><a href="{{ $link(['type' => $key, 'status' => $status]) }}" @if ($type === ($key ?: null)) aria-current="page" @endif>{{ $label }}</a></li>
            @endforeach
        </ul>
    </nav>
    @if ($reports->isEmpty())
        <p class="adm-empty">No reports.</p>
    @else
    <div class="adm-table-wrap">
        <table class="adm-table">
            <caption class="sr">Reports, open first</caption>
            <thead><tr><th scope="col">About</th><th scope="col">Reason</th><th scope="col">Details</th><th scope="col">Reported by</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
            <tbody>
            @foreach ($reports as $r)
                @php $open = $openCounts[$r->room_id . ':' . $r->type] ?? 0; @endphp
                <tr>
                    <td data-label="About">
                        @if ($r->type === 'landlord'){{ $r->room?->owner?->name ?? 'Landlord' }}<span class="t-sub">Landlord · room {{ $r->room?->room_name ?? 'removed' }}</span>
                        @else <a href="{{ route('rooms.show', $r->room_id) }}">{{ $r->room?->room_name ?? 'Removed room' }}</a><span class="t-sub">Listing</span>@endif
                        @if ($open >= $flagAt)<span class="lbl bad">Flagged: {{ $open }} open reports</span>@endif
                    </td>
                    <td data-label="Reason">{{ $r->subject }}</td>
                    <td data-label="Details" class="cell-text">{{ $r->message }}</td>
                    <td data-label="Reported by">{{ $r->user?->name ?? 'Former user' }}</td>
                    <td data-label="Date">{{ $r->created_at?->format('M j, Y') }}</td>
                    <td data-label="Status"><span class="lbl {{ $r->status === 'Resolved' ? 'ok' : 'warn' }}">{{ $r->status }}</span></td>
                    <td data-label="Action"><div class="act-stack">
                        @if ($r->status === 'Pending')
                            <form method="POST" action="{{ route('admin.reports.status', $r->report_id) }}">@csrf<input type="hidden" name="status" value="Reviewed"><button type="submit" class="btn btn-line">Mark reviewed<span class="sr"> report {{ $r->report_id }}</span></button></form>
                        @endif
                        @if ($r->status !== 'Resolved')
                            <form method="POST" action="{{ route('admin.reports.status', $r->report_id) }}">@csrf<input type="hidden" name="status" value="Resolved"><button type="submit" class="btn btn-line">Mark resolved<span class="sr"> report {{ $r->report_id }}</span></button></form>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $reports->links('partials.pagination') }}
    @endif
</section>
@endsection
