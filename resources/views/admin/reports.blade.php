@extends('layouts.public', ['css' => 'resources/css/admin.css'])

@section('title', 'Reports · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500'])
@endsection

@section('content')
@include('partials.admin-nav')

<div class="wrap">
    <div class="top-bar">
        <h1>Reported listings and landlords</h1>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <a href="{{ route('logout') }}" class="btn btn-dark">Sign out</a>
        </div>
    </div>

    @if ($msg)<div class="toast {{ $isErr ? 'err' : '' }}" role="status">{{ $msg }}</div>@endif

    <div class="card">
        <div class="card-header">
            <h2>Reports from tenants</h2>
            <span class="card-sub">{{ $flagAt }} or more open reports about the same room are flagged: look at that listing.</span>
        </div>
        <p style="padding:0 16px 12px">
            Show:
            <a href="{{ route('admin.reports') }}">All</a> ·
            <a href="{{ route('admin.reports', ['status' => 'open']) }}">Open</a> ·
            <a href="{{ route('admin.reports', ['status' => 'Resolved']) }}">Resolved</a> ·
            <a href="{{ route('admin.reports', ['type' => 'listing']) }}">Listings</a> ·
            <a href="{{ route('admin.reports', ['type' => 'landlord']) }}">Landlords</a>
        </p>
        <div class="tbl-wrap">
            <table>
                <thead><tr><th scope="col">About</th><th scope="col">Reason</th><th scope="col">Details</th><th scope="col">Reported by</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
                <tbody>
                @forelse ($reports as $r)
                    @php $open = $openCounts[$r->room_id . ':' . $r->type] ?? 0; @endphp
                    <tr>
                        <td>
                            @if ($r->type === 'landlord'){{ $r->room?->owner?->name ?? $r->room?->owner?->email ?? 'Landlord' }}<div class="card-sub">Landlord · room {{ $r->room?->room_name ?? 'removed' }}</div>
                            @else <a href="{{ route('rooms.show', $r->room_id) }}">{{ $r->room?->room_name ?? 'Removed room' }}</a><div class="card-sub">Listing</div>@endif
                            @if ($open >= $flagAt)<div><b>Flagged: {{ $open }} open reports</b></div>@endif
                        </td>
                        <td>{{ $r->subject }}</td>
                        <td style="white-space:pre-line;overflow-wrap:anywhere">{{ $r->message }}</td>
                        <td>{{ $r->user?->name ?? $r->user?->email ?? 'Former user' }}</td>
                        <td>{{ $r->created_at?->format('M j, Y') }}</td>
                        <td>{{ $r->status }}</td>
                        <td>
                            @if ($r->status === 'Pending')
                                <form method="POST" action="{{ route('admin.reports.status', $r->report_id) }}">@csrf<input type="hidden" name="status" value="Reviewed"><button type="submit" class="btn btn-ghost">Mark reviewed</button></form>
                            @endif
                            @if ($r->status !== 'Resolved')
                                <form method="POST" action="{{ route('admin.reports.status', $r->report_id) }}">@csrf<input type="hidden" name="status" value="Resolved"><button type="submit" class="btn btn-ghost">Mark resolved</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">No reports.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $reports->links('partials.pagination') }}
    </div>
</div>
@endsection
