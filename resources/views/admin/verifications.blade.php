@extends('admin.layout')

@section('title', 'Verifications · RSYNC')

{{--
    Landlords' and sublessors' documents. Approve = their rooms become public; reject = hidden until they send again.
    Tenants are never here (Phase A): admins do not check tenants' IDs.
--}}
@php
    $fmt = fn ($d) => $d?->copy()->setTimezone('Asia/Manila')->format('M j, Y');
    $docUrl = fn ($u, $key) => $key === 'business_permit' ? route('account.permit.show', $u->user_id) : route('account.documents.show', [$u->user_id, $key]);
@endphp

@section('page')
<div class="page-head">
    <div>
        <h1>Verifications</h1>
        <p class="adm-sub">Check each landlord's permits. Their rooms are shown to the public only after you approve them.</p>
    </div>
</div>

<section class="adm-card" aria-labelledby="v-wait">
    <div class="adm-card-h"><h2 id="v-wait">Waiting for a check</h2><small>{{ $pending->total() }} {{ $pending->total() === 1 ? 'landlord' : 'landlords' }}, oldest first</small></div>
    <form class="adm-filter" method="GET" action="{{ route('admin.verifications') }}" role="search" aria-label="Find a landlord">
        <div class="field"><label for="v_q">Name or email</label><input id="v_q" type="search" name="q" value="{{ $q }}" maxlength="100"></div>
        <button class="btn btn-dark" type="submit">Find</button>
        @if ($q !== '')<a class="btn btn-line" href="{{ route('admin.verifications') }}">Clear</a>@endif
    </form>
    @if ($pending->isEmpty())
        <p class="adm-empty">{{ $q !== '' ? 'Nobody waiting matches that search.' : 'No landlord is waiting for a check.' }}</p>
    @else
        <ul class="adm-items">
            @foreach ($pending as $u)
                @php $missing = $u->missingRequiredDocuments(); @endphp
                <li class="adm-item" id="u{{ $u->user_id }}">
                    <div>
                        <h3>{{ $u->name }} · {{ ucfirst($u->role) }}</h3>
                        <p>{{ $u->email }} · signed up {{ $fmt($u->created_at) }}</p>
                        <ul class="adm-docs">
                            @foreach (\App\Models\User::OWNER_DOCUMENTS as $key => $doc)
                                @if ($u->{$key})
                                    <li><a href="{{ $docUrl($u, $key) }}" target="_blank" rel="noopener">{{ $doc['label'] }}<span class="sr"> of {{ $u->name }} (opens in a new tab)</span></a></li>
                                @endif
                            @endforeach
                        </ul>
                        @if ($missing)
                            <p class="adm-miss">Missing: {{ implode(', ', $missing) }}</p>
                        @else
                            <p class="adm-ok">All required documents sent</p>
                        @endif
                    </div>
                    <div class="adm-do">
                        <form method="POST" action="{{ route('admin.users.approve', $u->user_id) }}">@csrf<button type="submit" class="btn btn-green">Approve<span class="sr"> {{ $u->name }}</span></button></form>
                        <form method="POST" action="{{ route('admin.users.reject', $u->user_id) }}">@csrf<button type="submit" class="btn btn-line">Do not approve<span class="sr"> {{ $u->name }}</span></button></form>
                    </div>
                </li>
            @endforeach
        </ul>
        {{ $pending->links('partials.pagination') }}
    @endif
</section>

<section class="adm-card" aria-labelledby="v-old">
    <div class="adm-card-h"><h2 id="v-old">Approved before document checks</h2><small>{{ $grandfathered->count() }}</small></div>
    <p class="adm-lead">These landlords already listed rooms when document checks started, so they were approved without documents to keep their rooms up. Ask them to upload their permits. If they do not, take the approval back: their rooms are hidden until they send documents.</p>
    @if ($grandfathered->isEmpty())
        <p class="adm-empty">None.</p>
    @else
        <ul class="adm-items">
            @foreach ($grandfathered as $u)
                @php $missing = $u->missingRequiredDocuments(); @endphp
                <li class="adm-item">
                    <div>
                        <h3>{{ $u->name }} · {{ ucfirst($u->role) }}</h3>
                        <p>{{ $u->email }} · approved {{ $fmt($u->approved_without_documents_at) }}</p>
                        @if ($missing)<p class="adm-miss">Missing: {{ implode(', ', $missing) }}</p>@else<p class="adm-ok">All required documents sent</p>@endif
                    </div>
                    <div class="adm-do">
                        <form method="POST" action="{{ route('admin.users.reject', $u->user_id) }}">@csrf<button type="submit" class="btn btn-line">Take approval back<span class="sr"> from {{ $u->name }}</span></button></form>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
@endsection
