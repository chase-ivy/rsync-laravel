@extends('admin.layout')

@section('title', 'Landlord plans · RSYNC')

{{-- RSYNC's own relationship with landlords: plan and status only. No amounts, nothing about their tenants. --}}
@php
    $P = \App\Models\Subscription::class;
    $fmt = fn ($d) => $d?->copy()->setTimezone('Asia/Manila')->format('M j, Y');
@endphp

@section('page')
<div class="page-head">
    <div>
        <h1>Landlord plans</h1>
        <p class="adm-sub">Which plan each landlord is on, and when it renews. Active plans:
            @foreach ($P::PLANS as $key => $plan){{ $plan['name'] }} {{ (int) ($planCounts[$key] ?? 0) }}@if (! $loop->last), @endif @endforeach.</p>
    </div>
</div>
<section class="adm-card" aria-labelledby="s-h">
    <div class="adm-card-h"><h2 id="s-h">Landlords and sublessors</h2><small>{{ $owners->total() }} in all</small></div>
    <form class="adm-filter" method="GET" action="{{ route('admin.subscriptions') }}" role="search" aria-label="Find a landlord">
        <div class="field"><label for="s_q">Name or email</label><input id="s_q" type="search" name="q" value="{{ $q }}" maxlength="100"></div>
        <button class="btn btn-dark" type="submit">Find</button>
        @if ($q !== '')<a class="btn btn-line" href="{{ route('admin.subscriptions') }}">Clear</a>@endif
    </form>
    @if ($owners->isEmpty())
        <p class="adm-empty">No landlords match.</p>
    @else
    <div class="adm-table-wrap">
        <table class="adm-table">
            <caption class="sr">Landlord plans</caption>
            <thead><tr><th scope="col">Landlord</th><th scope="col">Plan</th><th scope="col">Status</th><th scope="col">Trial ends</th><th scope="col">Renews or ends</th><th scope="col">Rooms public</th></tr></thead>
            <tbody>
            @foreach ($owners as $o)
                @php $s = $subs[$o->user_id] ?? null; @endphp
                <tr>
                    <td data-label="Landlord">{{ $o->name }}<span class="t-sub">{{ $o->email }} · {{ ucfirst($o->role) }}</span></td>
                    <td data-label="Plan">{{ $s ? $s->name() : 'No plan chosen' }}@if ($s?->pending_plan)<span class="t-sub">Changes to {{ $P::PLANS[$s->pending_plan]['name'] ?? $s->pending_plan }} on {{ $fmt($s->renews_at) }}</span>@endif<span class="t-sub">{{ $s ? ucfirst((string) $s->billing) : '' }}</span></td>
                    <td data-label="Status">@if (! $s)<span class="lbl">None</span>@elseif ($s->isActive())<span class="lbl ok">{{ $s->onTrial() ? 'Free trial' : 'Active' }}</span>@else<span class="lbl warn">{{ $s->status }}</span>@endif</td>
                    <td data-label="Trial ends">{{ $fmt($s?->trial_ends_at) ?? 'None' }}</td>
                    <td data-label="Renews or ends">{{ $s?->ends_at ? 'Ends ' . $fmt($s->ends_at) : ($s?->renews_at ? 'Renews ' . $fmt($s->renews_at) : 'None') }}</td>
                    <td data-label="Rooms public">{{ $o->canListRooms() ? 'Yes' : ($o->account_suspended_at ? 'No: suspended' : 'No: not approved') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $owners->links('partials.pagination') }}
    @endif
</section>
@endsection
