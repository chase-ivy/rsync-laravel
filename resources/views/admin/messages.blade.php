@extends('layouts.public', ['css' => 'resources/css/admin.css'])

@section('title', 'Reported messages · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500'])
@endsection

@section('content')
@include('partials.admin-nav')

<div class="wrap">
    <div class="top-bar">
        <h1>Reported messages</h1>
        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
            <a href="{{ route('logout') }}" class="btn btn-dark">Sign out</a>
        </div>
    </div>

    @if ($msg)<div class="toast {{ $isErr ? 'err' : '' }}" role="status">{{ $msg }}</div>@endif

    <div class="card">
        <div class="card-header">
            <h2>Reports</h2>
            <span class="card-sub">Messages a tenant or landlord received and reported. Dismiss removes the report; the message stays.</span>
        </div>
        <div class="tbl-wrap">
            <table class="mr-table">
                <thead><tr><th scope="col">Message</th><th scope="col">Sent by</th><th scope="col">Reported by</th><th scope="col">Reason</th><th scope="col">Reported</th><th scope="col">Action</th></tr></thead>
                <tbody>
                @forelse ($reports as $r)
                    @php($m = $r->message)
                    <tr>
                        <td class="mr-body">
                            {{-- Plain text, escaped; line breaks kept by CSS. No links. --}}
                            <div class="mr-text">{{ $m?->body ?? 'Message removed' }}</div>
                            <div class="card-sub">
                                @if ($m?->application?->room){{ $m->application->room->room_name }} · @elseif ($m?->tenancy?->room){{ $m->tenancy->room->room_name }} (tenant) · @endif
                                Sent {{ $m?->created_at?->format('M j, Y, g:i A') ?? '—' }}
                            </div>
                        </td>
                        <td>{{ $m?->sender?->name ?? 'Former user' }}<div class="card-sub">{{ $m?->sender ? ucfirst($m->sender->role) : '' }}</div></td>
                        <td>{{ $r->reporter?->name ?? 'Former user' }}<div class="card-sub">{{ $r->reporter ? ucfirst($r->reporter->role) : '' }}</div></td>
                        <td>{{ $r->reason ?: 'No reason given' }}</td>
                        <td>{{ $r->created_at?->format('M j, Y, g:i A') ?? '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('admin.messages.dismiss', $r->id) }}">
                                @csrf
                                <button type="submit" class="btn btn-ghost">Dismiss<span class="sr"> report by {{ $r->reporter?->name ?? 'former user' }}</span></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">No reported messages. When someone reports a message they received, it shows here.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $reports->links('partials.pagination') }}
    </div>
</div>
@endsection
