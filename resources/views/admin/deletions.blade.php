@extends('admin.layout')

@section('title', 'Deletion requests · RSYNC')

{{--
    People who asked to delete their account (Data Privacy Act). Delete = personal details and private files removed,
    records a landlord needs kept with the name replaced (App\Support\AccountEraser). Refuse = a reason they can read.
--}}
@php $fmt = fn ($d) => $d?->copy()->setTimezone('Asia/Manila')->format('M j, Y'); @endphp

@section('page')
<div class="page-head">
    <div>
        <h1>Deletion requests</h1>
        <p class="adm-sub">Answer within 15 days. Deleting removes the person's name, contact details, ID, documents and photos. Contracts, payments and bills stay with the name replaced, because the landlord must keep them.</p>
    </div>
</div>
<nav aria-label="Show requests">
    <ul class="chips">
        <li><a href="{{ route('admin.deletions') }}" @if ($show === 'pending') aria-current="page" @endif>Waiting</a></li>
        <li><a href="{{ route('admin.deletions', ['show' => 'done']) }}" @if ($show === 'done') aria-current="page" @endif>Handled</a></li>
    </ul>
</nav>
<section class="adm-card" aria-labelledby="d-h">
    <div class="adm-card-h"><h2 id="d-h">{{ $show === 'pending' ? 'Waiting for you' : 'Handled' }}</h2><small>{{ $requests->total() }}</small></div>
    @if ($requests->isEmpty())
        <p class="adm-empty">{{ $show === 'pending' ? 'Nobody is waiting.' : 'Nothing handled yet.' }}</p>
    @else
        <ul class="adm-items">
            @foreach ($requests as $d)
                <li class="adm-item" id="d{{ $d->id }}">
                    <div>
                        <h3>{{ $d->user?->name ?? 'Former user' }} · {{ ucfirst((string) $d->user?->role) }}</h3>
                        @unless ($d->user?->anonymised_at)<p>{{ $d->user?->email }}</p>@endunless
                        <p>{{ $d->reason ? 'Reason: ' . $d->reason : 'No reason given.' }}</p>
                        <p class="adm-meta">Asked {{ $fmt($d->requested_at) }}@if ($d->decided_at) · {{ $d->status }} {{ $fmt($d->decided_at) }}@if ($d->decider) by {{ $d->decider->name }}@endif @endif</p>
                        @if ($d->decision_note)<p class="adm-meta">Note: {{ $d->decision_note }}</p>@endif
                    </div>
                    @if ($d->status === \App\Models\AccountDeletionRequest::PENDING)
                        <div class="adm-do">
                            <details class="adm-open">
                                <summary>Delete account<span class="sr"> of {{ $d->user?->name }}</span></summary>
                                <form method="POST" action="{{ route('admin.deletions.approve', $d->id) }}">
                                    @csrf
                                    <p class="adm-meta">This cannot be undone. Name, contact details, ID, documents and photos are removed.</p>
                                    <button type="submit" class="btn btn-danger">Yes, delete it now</button>
                                </form>
                            </details>
                            <details class="adm-open">
                                <summary>Refuse<span class="sr"> request of {{ $d->user?->name }}</span></summary>
                                <form method="POST" action="{{ route('admin.deletions.refuse', $d->id) }}">
                                    @csrf
                                    <label for="note_{{ $d->id }}">Reason the person will read</label>
                                    <textarea id="note_{{ $d->id }}" name="note" rows="3" minlength="10" maxlength="500" required></textarea>
                                    <button type="submit" class="btn btn-dark">Refuse request</button>
                                </form>
                            </details>
                        </div>
                    @else
                        <div class="adm-do"><span class="lbl {{ $d->status === 'Done' ? 'ok' : 'warn' }}">{{ $d->status }}</span></div>
                    @endif
                </li>
            @endforeach
        </ul>
        {{ $requests->links('partials.pagination') }}
    @endif
</section>
@endsection
