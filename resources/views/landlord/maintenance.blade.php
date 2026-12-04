@extends('layouts.public', ['css' => 'resources/css/maintenance.css', 'js' => 'resources/js/landlord-repairs.js'])

@section('title', 'Repairs · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

@php
    $MC = \App\Http\Controllers\MaintenanceController::class;
    $now = now();
    $plural = fn (int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);
    // "today, 8:10 AM", "yesterday, 8:10 AM", "Nov 28, 7:40 PM" (with the year when it is not this year)
    $when = function ($at) use ($now) {
        if (! $at) {
            return 'at an unknown time';
        }
        if ($at->isSameDay($now)) {
            return 'today, ' . $at->format('g:i A');
        }
        if ($at->isSameDay($now->copy()->subDay())) {
            return 'yesterday, ' . $at->format('g:i A');
        }

        return $at->format($at->year === $now->year ? 'M j, g:i A' : 'M j, Y, g:i A');
    };
    $dot = ['Pending' => 'new', 'In Progress' => 'ip', 'Completed' => 'ok'];
    $empty = ['Pending' => 'Nothing new.', 'In Progress' => 'Nothing in progress.', 'Completed' => 'Nothing done yet.'];
    $total = $counts->sum();
    $s = $shown;                                   // the list on this page: Pending, In Progress or Completed
    $n = (int) ($counts[$s] ?? 0);
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')
<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>Repairs: {{ $MC::WORDS[$s] }}</h1>
            <p class="summary">
                {{ (int) ($counts['Pending'] ?? 0) }} new · {{ (int) ($counts['In Progress'] ?? 0) }} in progress · {{ (int) ($counts['Completed'] ?? 0) }} done.
                Use the <strong>Repairs</strong> menu at the top to switch lists. Your reply shows on the tenant's dashboard.
            </p>
        </div>
    </div>

    @if ($msg)
        <div class="flash {{ $isErr ? 'err' : '' }}" role="{{ $isErr ? 'alert' : 'status' }}" data-flash>
            <i class="bx {{ $isErr ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i>
            <p>{{ $msg }}</p>
            <button type="button" class="flash-x" data-flash-close aria-label="Dismiss message"><i class="bx bx-x" aria-hidden="true"></i></button>
        </div>
    @endif

    @if ($total === 0)
        <div class="empty">
            <h2>No repair requests yet</h2>
            <p>When a tenant reports a problem in one of your rooms, it shows up here and you get a notice.</p>
            <a class="btn btn-line" href="{{ route('landlord.dashboard') }}">Back to My rooms</a>
        </div>
    @else
        <section class="rq-list-wrap" id="repairs-list" aria-labelledby="repairs-list-h">
            <h2 id="repairs-list-h" class="rq-list-h"><span class="dot {{ $dot[$s] }}">{{ $MC::WORDS[$s] }}</span> <span class="n">{{ $n }}<span class="sr"> {{ $n === 1 ? 'request' : 'requests' }}</span></span></h2>
            <div class="rq-list">
            @forelse ($items as $req)
                @php
                    $rid = $req->request_id;
                    $tenantName = $req->tenant?->name ?? 'Former tenant';
                    $waitDays = $req->submitted_at ? (int) $req->submitted_at->copy()->startOfDay()->diffInDays($now->copy()->startOfDay()) : 0;
                @endphp
                <article class="rq" id="repair-{{ $rid }}" aria-labelledby="repair-{{ $rid }}-t">
                    <h3 class="rq-t" id="repair-{{ $rid }}-t">{{ $req->description ?: 'No description' }}</h3>
                    <p class="rq-meta"><b>{{ $req->room?->room_name ?? 'Room removed' }}</b> · {{ $tenantName }}<br>
                        Sent {{ $when($req->submitted_at) }}@if ($s === 'Completed' && $req->resolved_at) · Done {{ $req->resolved_at->format($req->resolved_at->year === $now->year ? 'M j' : 'M j, Y') }}@endif</p>
                    @if ($s === 'Pending')
                        <p class="rq-age">{{ $waitDays === 0 ? 'Sent today' : 'Waiting ' . $plural($waitDays, 'day', 'days') }}</p>
                    @endif
                    @if ($req->landlord_note)
                        <div class="reply"><b>Your reply</b>{{ $req->landlord_note }}</div>
                    @endif
                    {{-- Only the buttons that make sense on this list: New can be started, In progress can be finished, Done can only be replied to. --}}
                    <div class="rq-act">
                        @if ($s === 'Pending')
                            <form method="POST" action="{{ route('landlord.maintenance.status') }}">
                                @csrf
                                <input type="hidden" name="request_id" value="{{ $rid }}">
                                <input type="hidden" name="status" value="In Progress">
                                <input type="hidden" name="filter" value="{{ $s }}">
                                <button type="submit" class="btn btn-dark"><i class="bx bx-wrench" aria-hidden="true"></i>Start work<span class="sr"> on: {{ \Illuminate\Support\Str::limit($req->description, 60) }}</span></button>
                            </form>
                        @elseif ($s === 'In Progress')
                            <form method="POST" action="{{ route('landlord.maintenance.status') }}">
                                @csrf
                                <input type="hidden" name="request_id" value="{{ $rid }}">
                                <input type="hidden" name="status" value="Completed">
                                <input type="hidden" name="filter" value="{{ $s }}">
                                <button type="submit" class="btn btn-dark"><i class="bx bx-check" aria-hidden="true"></i>Mark as done<span class="sr">: {{ \Illuminate\Support\Str::limit($req->description, 60) }}</span></button>
                            </form>
                        @endif
                        <button type="button" class="btn btn-line rq-wide" data-reply="{{ $rid }}" data-note="{{ $req->landlord_note }}" data-what="{{ \Illuminate\Support\Str::limit($req->description, 120) }}" data-tenant="{{ $tenantName }}">
                            <i class="bx bx-message-square-detail" aria-hidden="true"></i>{{ $req->landlord_note ? 'Edit reply' : 'Reply' }}<span class="sr"> to {{ $tenantName }}</span>
                        </button>
                    </div>
                </article>
            @empty
                <p class="col-empty">{{ $empty[$s] }}</p>
            @endforelse
            </div>
            @if ($s === 'Completed' && ! $allDone && $n > $items->count())
                <p class="col-more"><a href="{{ route('landlord.maintenance', ['status' => 'Completed', 'done' => 'all']) }}#repairs-list">Show older<span class="sr"> done requests ({{ $n - $items->count() }} more)</span></a></p>
            @endif
        </section>
    @endif
</main>
<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>

{{-- Reply to the tenant: saves the reply and keeps the status. --}}
<dialog class="dlg small" id="replyDialog" aria-labelledby="reply-title">
    <form method="POST" action="{{ route('landlord.maintenance.status') }}">
        @csrf
        <input type="hidden" name="request_id" id="reply_id">
        <input type="hidden" name="reply_only" value="1">
        <input type="hidden" name="filter" value="{{ $shown }}">
        <div class="dlg-h">
            <div class="dlg-t">
                <h2 id="reply-title">Reply</h2>
            </div>
        </div>
        <div class="dlg-b">
            <p class="reply-what" id="reply_what"></p>
            <label for="reply_note" class="reply-label">Your reply</label>
            <textarea id="reply_note" name="landlord_note" rows="4" maxlength="500" placeholder="For example: The plumber comes on Tuesday morning." aria-describedby="reply_hint"></textarea>
            <p class="hint" id="reply_hint">The tenant sees this on their dashboard and gets a notice. Up to 500 characters.</p>
        </div>
        <div class="dlg-f">
            <button type="button" class="btn btn-line" data-close>Cancel</button>
            <button type="submit" class="btn btn-dark">Save reply</button>
        </div>
    </form>
</dialog>
@endsection
