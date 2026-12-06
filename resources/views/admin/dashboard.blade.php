@extends('admin.layout')

@section('title', 'Admin home · RSYNC')

{{--
    The admin's to-do home (adviser option 3A). Four count tiles (amber = needs work), then the oldest few items of
    each list with one button, then platform counts. Counts only: no peso amounts, nothing about tenants' rent,
    payments, contracts or repairs (Phase A).
--}}
@php
    $need = $counts['verifications'] + $counts['reports'] + $counts['deletions'];
    $fmt = fn ($d) => $d?->copy()->setTimezone('Asia/Manila')->format('M j');
    $docUrl = fn ($u, $key) => $key === 'business_permit' ? route('account.permit.show', $u->user_id) : route('account.documents.show', [$u->user_id, $key]);
@endphp

@section('page')
<div class="page-head">
    <div>
        <h1>{{ $greeting }}, {{ $firstName }}</h1>
        <p class="adm-sub">
            @if ($need === 0) Nothing needs you right now. @else {{ $need }} {{ $need === 1 ? 'thing needs' : 'things need' }} you. Oldest first in each list. @endif
        </p>
    </div>
</div>

<section aria-label="What needs you">
    <div class="adm-tiles">
        <a class="adm-tile {{ $counts['verifications'] ? 'is-due' : '' }}" href="{{ route('admin.verifications') }}">
            <b>{{ $counts['verifications'] }}</b><strong>Verifications</strong><span>Landlord documents to check</span>
        </a>
        <a class="adm-tile {{ $counts['reports'] ? 'is-due' : '' }}" href="{{ route('admin.reports') }}">
            <b>{{ $counts['reports'] }}</b><strong>Reports</strong><span>Listings, landlords and messages</span>
        </a>
        <a class="adm-tile {{ $counts['deletions'] ? 'is-due' : '' }}" href="{{ route('admin.deletions') }}">
            <b>{{ $counts['deletions'] }}</b><strong>Deletion requests</strong><span>People who asked to delete their account</span>
        </a>
        <a class="adm-tile" href="{{ route('admin.accounts', ['show' => 'suspended']) }}">
            <b>{{ $counts['suspended'] }}</b><strong>Suspended accounts</strong><span>Check if they can come back</span>
        </a>
    </div>
</section>

<div class="adm-grid">
    {{-- Verifications --}}
    <section class="adm-card" aria-labelledby="q-ver">
        <div class="adm-card-h"><h2 id="q-ver">Verifications</h2>@if ($verifications->isNotEmpty())<small>Oldest: {{ $verifications->first()->created_at?->diffForHumans(null, true) }}</small>@endif</div>
        @if ($verifications->isEmpty())
            <p class="adm-empty">No landlord is waiting for a check.</p>
        @else
            <ul class="adm-items">
                @foreach ($verifications as $u)
                    @php $missing = $u->missingRequiredDocuments(); @endphp
                    <li class="adm-item">
                        <div>
                            <h3>{{ $u->name }} · {{ ucfirst($u->role) }}</h3>
                            @if ($missing)
                                <p class="adm-miss">Missing: {{ implode(', ', $missing) }}</p>
                            @else
                                <p class="adm-ok">All required documents sent</p>
                            @endif
                            <p class="adm-meta">Signed up {{ $fmt($u->created_at) }}</p>
                        </div>
                        <div class="adm-do"><a class="btn btn-line" href="{{ route('admin.verifications') }}#u{{ $u->user_id }}">Check<span class="sr"> {{ $u->name }}</span></a></div>
                    </li>
                @endforeach
            </ul>
        @endif
        <a class="adm-more" href="{{ route('admin.verifications') }}">{{ $counts['verifications'] > 1 ? 'See all ' . $counts['verifications'] . ' verifications' : 'Open Verifications' }}</a>
        @if ($approvedWithoutDocs)
            <p class="adm-meta">{{ $approvedWithoutDocs }} {{ $approvedWithoutDocs === 1 ? 'landlord was' : 'landlords were' }} approved before document checks started. They are listed on Verifications.</p>
        @endif
    </section>

    {{-- Reports: listings and landlords, then messages --}}
    <section class="adm-card" aria-labelledby="q-rep">
        <div class="adm-card-h"><h2 id="q-rep">Reports</h2><small>Oldest first</small></div>
        @if ($reports->isEmpty() && $messageReports->isEmpty())
            <p class="adm-empty">No open reports.</p>
        @else
            <ul class="adm-items">
                @foreach ($messageReports as $r)
                    <li class="adm-item">
                        <div>
                            <h3>Message from {{ $r->message?->sender?->name ?? 'a former user' }}</h3>
                            <p class="adm-quote">{{ \Illuminate\Support\Str::limit((string) ($r->message?->body ?? 'Message removed'), 140) }}</p>
                            <p class="adm-meta">Reported by {{ $r->reporter?->name ?? 'a former user' }} · {{ $fmt($r->created_at) }}</p>
                        </div>
                        <div class="adm-do"><a class="btn btn-line" href="{{ route('admin.messages') }}">Open<span class="sr"> reported message</span></a></div>
                    </li>
                @endforeach
                @foreach ($reports as $r)
                    <li class="adm-item">
                        <div>
                            <h3>{{ $r->type === 'landlord' ? ($r->room?->owner?->name ?? 'Landlord') : ($r->room?->room_name ?? 'Removed room') }} · {{ $r->subject }}</h3>
                            <p>{{ \Illuminate\Support\Str::limit((string) $r->message, 140) }}</p>
                            <p class="adm-meta">{{ $r->type === 'landlord' ? 'Landlord' : 'Listing' }} · {{ $r->status }} · {{ $fmt($r->created_at) }}</p>
                        </div>
                        <div class="adm-do"><a class="btn btn-line" href="{{ route('admin.reports', ['status' => 'open']) }}">Open<span class="sr"> report {{ $r->report_id }}</span></a></div>
                    </li>
                @endforeach
            </ul>
        @endif
        <a class="adm-more" href="{{ route('admin.reports') }}">{{ $counts['reports'] > 1 ? 'See all ' . $counts['reports'] . ' reports' : 'Open Reports' }}</a>
    </section>

    {{-- Deletion requests --}}
    <section class="adm-card" aria-labelledby="q-del">
        <div class="adm-card-h"><h2 id="q-del">Deletion requests</h2><small>Answer within 15 days</small></div>
        @if ($deletions->isEmpty())
            <p class="adm-empty">Nobody asked to delete their account.</p>
        @else
            <ul class="adm-items">
                @foreach ($deletions as $d)
                    <li class="adm-item">
                        <div>
                            <h3>{{ $d->user?->name ?? 'Former user' }} · {{ ucfirst((string) $d->user?->role) }}</h3>
                            @if ($d->reason)<p>{{ \Illuminate\Support\Str::limit($d->reason, 140) }}</p>@endif
                            <p class="adm-meta">Asked {{ $fmt($d->requested_at) }}</p>
                        </div>
                        <div class="adm-do"><a class="btn btn-line" href="{{ route('admin.deletions') }}#d{{ $d->id }}">Review<span class="sr"> request of {{ $d->user?->name }}</span></a></div>
                    </li>
                @endforeach
            </ul>
        @endif
        <a class="adm-more" href="{{ route('admin.deletions') }}">{{ $counts['deletions'] > 1 ? 'See all ' . $counts['deletions'] . ' requests' : 'Open Deletion requests' }}</a>
    </section>

    {{-- Suspended accounts --}}
    <section class="adm-card" aria-labelledby="q-sus">
        <div class="adm-card-h"><h2 id="q-sus">Suspended accounts</h2></div>
        @if ($suspended->isEmpty())
            <p class="adm-empty">No suspended accounts.</p>
        @else
            <ul class="adm-items">
                @foreach ($suspended as $u)
                    <li class="adm-item">
                        <div>
                            <h3>{{ $u->name }} · {{ ucfirst($u->role) }}</h3>
                            <p>Suspended {{ $fmt($u->account_suspended_at) }}@if ($u->account_suspension_reason) for: {{ \Illuminate\Support\Str::limit($u->account_suspension_reason, 100) }}@endif</p>
                        </div>
                        <div class="adm-do"><a class="btn btn-line" href="{{ route('admin.accounts', ['show' => 'suspended', 'q' => $u->email]) }}">Review<span class="sr"> {{ $u->name }}</span></a></div>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($counts['suspended'])<a class="adm-more" href="{{ route('admin.accounts', ['show' => 'suspended']) }}">{{ $counts['suspended'] > 1 ? 'See all ' . $counts['suspended'] . ' suspended accounts' : 'Open Accounts' }}</a>@endif
    </section>
</div>

<section class="adm-card" aria-labelledby="q-plat">
    <div class="adm-card-h"><h2 id="q-plat">The platform at a glance</h2><small>Counts only</small></div>
    <ul class="adm-stats">
        <li><b>{{ $platform['tenants'] }}</b><span>Tenants</span></li>
        <li><b>{{ $platform['landlords'] }}</b><span>Landlords and sublessors</span></li>
        <li><b>{{ $platform['rooms_public'] }}</b><span>Rooms open to the public</span></li>
        <li><b>{{ $platform['rooms_all'] }}</b><span>Rooms in all</span></li>
        <li><b>{{ $platform['active_contracts'] }}</b><span>Running contracts</span></li>
    </ul>
    <p class="adm-meta adm-note">Rent and payments are between each landlord and their tenants. Admins do not see them.</p>
</section>
@endsection
