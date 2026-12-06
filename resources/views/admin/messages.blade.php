@extends('admin.layout')

@section('title', 'Reported messages · RSYNC')

@section('page')
<div class="page-head">
    <div>
        <h1>Reports</h1>
        <p class="adm-sub">Messages a tenant or landlord received and reported. You see only the reported message, not the whole chat.</p>
    </div>
</div>
@include('admin.partials-report-tabs')

<section class="adm-card" aria-labelledby="m-h">
    <div class="adm-card-h"><h2 id="m-h">Reported messages</h2><small>{{ $reports->total() }} open</small></div>
    <p class="adm-lead">Dismiss removes the report; the message stays in its conversation. To stop someone, suspend their account on Accounts.</p>
    @if ($reports->isEmpty())
        <p class="adm-empty">No reported messages. When someone reports a message they received, it shows here.</p>
    @else
    <div class="adm-table-wrap">
        <table class="adm-table">
            <caption class="sr">Reported messages, newest first</caption>
            <thead><tr><th scope="col">Message</th><th scope="col">Sent by</th><th scope="col">Reported by</th><th scope="col">Reason</th><th scope="col">Reported</th><th scope="col">Action</th></tr></thead>
            <tbody>
            @foreach ($reports as $r)
                @php($m = $r->message)
                <tr>
                    <td data-label="Message" class="cell-text">{{ $m?->body ?? 'Message removed' }}<span class="t-sub">@if ($m?->application?->room){{ $m->application->room->room_name }} · @elseif ($m?->tenancy?->room){{ $m->tenancy->room->room_name }} (tenant) · @endif Sent {{ $m?->created_at?->format('M j, Y, g:i A') ?? 'unknown' }}</span></td>
                    <td data-label="Sent by">{{ $m?->sender?->name ?? 'Former user' }}<span class="t-sub">{{ $m?->sender ? ucfirst($m->sender->role) : '' }}</span></td>
                    <td data-label="Reported by">{{ $r->reporter?->name ?? 'Former user' }}<span class="t-sub">{{ $r->reporter ? ucfirst($r->reporter->role) : '' }}</span></td>
                    <td data-label="Reason">{{ $r->reason ?: 'No reason given' }}</td>
                    <td data-label="Reported">{{ $r->created_at?->format('M j, Y, g:i A') ?? 'unknown' }}</td>
                    <td data-label="Action">
                        <form method="POST" action="{{ route('admin.messages.dismiss', $r->id) }}">@csrf<button type="submit" class="btn btn-line">Dismiss<span class="sr"> report by {{ $r->reporter?->name ?? 'former user' }}</span></button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $reports->links('partials.pagination') }}
    @endif
</section>
@endsection
