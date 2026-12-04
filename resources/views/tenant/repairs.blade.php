@extends('tenant.layout')

@section('title', 'Your repairs · RSYNC')

@section('page')
@php
    $badge = ['Pending' => 'badge-pend', 'In Progress' => 'badge-prog', 'Completed' => 'badge-av', 'Rejected' => 'badge-bad'];
@endphp

    <div class="sec-head sec-bar">
        <div>
            <h2>Your repairs</h2>
            <p>Requests you sent and your landlord's replies, newest first.</p>
        </div>
        <a href="{{ route('tenant.maintenance') }}" class="btn btn-line"><i class="bx bx-plus" aria-hidden="true"></i>New request</a>
    </div>

    <div class="card requests">
        @if ($maintenance->isNotEmpty())
            <ul class="req-list">
                @foreach ($maintenance as $m)
                    <li class="req">
                        <div class="req-top">
                            <strong>{{ $m->room?->room_name ?? '—' }}</strong>
                            <span class="badge {{ $badge[$m->status] ?? '' }}">{{ $m->status }}</span>
                        </div>
                        <p class="req-text">{{ $m->description }}</p>
                        @if ($m->photo_path)<p><a class="btn btn-line btn-sm" href="{{ route('maintenance.photo', $m->request_id) }}" target="_blank" rel="noopener"><i class="bx bx-image" aria-hidden="true"></i>View attached photo</a></p>@endif
                        @if ($m->landlord_note)
                            <div class="reply"><strong>Landlord's reply:</strong> {{ $m->landlord_note }}</div>
                        @endif
                        <time class="req-date">Sent {{ $m->submitted_at?->format('M d, Y') ?? '—' }}</time>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="muted">No requests yet. Anything broken or leaking? <a href="{{ route('tenant.maintenance') }}">Report it</a>.</p>
        @endif
    </div>
@endsection
