@extends('layouts.public', ['css' => 'resources/css/admin.css'])

@section('title', 'Ratings & feedback · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500'])
@endsection

@section('content')
@include('partials.admin-nav')

<div class="wrap">
    <div class="top-bar">
        <h1>Ratings &amp; feedback</h1>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <a href="{{ route('logout') }}" class="btn btn-dark">Sign out</a>
        </div>
    </div>

    @if ($msg)<div class="toast {{ $isErr ? 'err' : '' }}" role="status">{{ $msg }}</div>@endif

    <div class="card">
        <div class="card-header">
            <h2>All reviews</h2>
            <span class="card-sub">Website rating: {{ $site['avg'] === null ? 'none yet' : number_format($site['avg'], 1) . ' / 5 (' . $site['count'] . ')' }}. Remove a review only when it breaks the rules (insults, spam).</span>
        </div>
        <p style="padding:0 16px 12px">
            Show:
            <a href="{{ route('admin.feedback') }}">All</a> ·
            <a href="{{ route('admin.feedback', ['type' => 'room']) }}">Rooms</a> ·
            <a href="{{ route('admin.feedback', ['type' => 'landlord']) }}">Landlords</a> ·
            <a href="{{ route('admin.feedback', ['type' => 'site']) }}">Website</a>
        </p>
        <div class="tbl-wrap">
            <table>
                <thead><tr><th scope="col">About</th><th scope="col">Rating</th><th scope="col">Comment</th><th scope="col">By</th><th scope="col">Date</th><th scope="col">Action</th></tr></thead>
                <tbody>
                @forelse ($reviews as $r)
                    <tr>
                        <td>@if ($r->type === 'room'){{ $r->room?->room_name ?? 'Removed room' }}<div class="card-sub">Room</div>
                            @elseif ($r->type === 'landlord'){{ $r->landlord?->name ?? 'Former landlord' }}<div class="card-sub">Landlord</div>
                            @else The website @endif</td>
                        <td>{{ $r->rating }} / 5</td>
                        <td style="white-space:pre-line;overflow-wrap:anywhere">{{ $r->comment ?: 'No comment' }}</td>
                        <td>{{ $r->user?->name ?? 'Former user' }}</td>
                        <td>{{ $r->created_at?->format('M j, Y') }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.feedback.delete', $r->id) }}">
                                @csrf
                                @if ($type)<input type="hidden" name="type" value="{{ $type }}">@endif
                                <button type="submit" class="btn btn-ghost">Remove<span class="sr"> review by {{ $r->user?->name ?? 'former user' }}</span></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">No reviews yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $reviews->links('partials.pagination') }}
    </div>
</div>
@endsection
