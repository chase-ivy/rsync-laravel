@extends('layouts.public', ['css' => 'resources/css/landlord-dashboard.css', 'js' => 'resources/js/landlord-applicants.js'])

@section('title', 'Applicants · RSYNC')

@push('head')
@vite('resources/css/chat.css')
@endpush

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

{{-- The same actions as the Applicants window of each room on the dashboard (same addresses and checks). --}}
@section('body_attrs')
data-url-verify="{{ route('landlord.applications.verify') }}"
data-url-reject="{{ route('landlord.applications.reject') }}"
data-url-assign="{{ route('landlord.tenants.assign') }}"
data-url-viewing-confirm="{{ route('landlord.applications.viewing.confirm') }}"
data-url-viewing-propose="{{ route('landlord.applications.viewing.propose') }}"
@endsection

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])
@include('partials.verify-banner')

<main id="main" class="wrap" tabindex="-1">
    <div class="top-bar">
        <h1>Applicants</h1>
        <span class="t-count">{{ $rows->count() }} application{{ $rows->count() === 1 ? '' : 's' }}@if ($waiting) · {{ $waiting }} waiting for your answer @endif @if ($unreadTotal) · {{ $unreadTotal }} new {{ $unreadTotal === 1 ? 'message' : 'messages' }} @endif</span>
    </div>
    <p class="ap-help">Everyone who applied to one of your rooms, newest first. Contact them or send a <b>Message</b>, confirm a time to see the room, then <b>Verify</b> the people you accept and <b>Assign to room</b> to start their contract.</p>
    <p class="form-err" role="alert" id="ap_err" hidden></p>
    @include('landlord.partials.inquiries', ['inquiries' => $inquiries])

    @if ($rows->isEmpty())
        <div class="empty"><p>No applications yet. When someone presses Apply on one of your rooms, they appear here.</p></div>
    @else
    {{-- Laptops: a table. Phones: the same applications as cards (landlord/partials/applicant-card). --}}
    <div class="tbl-wrap ap-wide" data-ap-root>
    <table class="ap-table">
        <thead><tr><th scope="col">Applicant</th><th scope="col">Room and plans</th><th scope="col">Room viewing</th><th scope="col">Applied</th><th scope="col">Status</th><th scope="col">What you can do</th></tr></thead>
        <tbody>
        @foreach ($rows as $r)
            @php
                $a = $r->app;
                $v = $r->view;
                $c = $v['contact'];
                $d = $v['details'];
                $chip = ['Pending' => 'badge-wait', 'Verified' => 'badge-av', 'Rejected' => 'badge-oc', 'Cancelled' => 'badge-off'][$v['status']] ?? 'badge-wait';
                $plans = $d ? array_filter([$d['move_in_words'] ? 'Move in ' . $d['move_in_words'] : null, $d['stay_words'], $d['people_words']]) : [];
            @endphp
            <tr id="app-{{ $v['application_id'] }}" data-application="{{ $v['application_id'] }}">
                <td>
                    <div class="t-person">
                        @include('partials.avatar', ['u' => $a->user, 'size' => 40, 'noPhoto' => ! in_array($a->status, ['Pending', 'Verified'], true)])
                        <div>
                            <strong>{{ $v['name'] }}</strong>
                            <div class="t-sub">
                                @if ($v['age'] !== null){{ $v['age'] }} years old @endif
                                @if ($c) · @if ($c['valid_id_url'])<a href="{{ $c['valid_id_url'] }}" target="_blank" rel="noopener">View valid ID<span class="sr"> of {{ $v['name'] }} (opens in a new tab)</span></a>@else No valid ID yet @endif @endif
                            </div>
                            @if ($c)
                                <div class="t-contact">
                                    @if ($c['phone'])<a href="{{ $c['tel'] }}">{{ $c['phone'] }}</a>@endif
                                    @if ($c['pref_word'])<span class="pref-tag">Prefers {{ strtolower($c['pref_word']) }}</span>@endif
                                    <br><a href="{{ $c['mailto'] }}">{{ $c['email'] }}</a>
                                    @if ($c['facebook'])<br><a href="{{ $c['facebook'] }}" target="_blank" rel="noopener nofollow">Facebook profile<span class="sr"> of {{ $v['name'] }} (opens in a new tab)</span></a>@endif
                                </div>
                            @else
                                <div class="t-sub">Contact hidden</div>
                            @endif
                        </div>
                    </div>
                </td>
                <td class="ap-plans">
                    <strong>{{ $a->room?->room_name }}</strong>
                    @if ($plans)<div class="t-sub">{{ implode(' · ', $plans) }}</div>@endif
                    @if ($d && $d['note'])<blockquote class="apc-note"><span class="sr">Note from {{ $v['name'] }}: </span>{{ $d['note'] }}</blockquote>@endif
                    @if (! $c && $v['hidden_reason'])<div class="t-sub">{{ $v['hidden_reason'] }}</div>@endif
                </td>
                <td class="ap-view">
                    @if ($c)
                        @include('landlord.partials.viewing-box', ['v' => $v, 'address' => $a->room?->address, 'compact' => true])
                    @else
                        <span class="t-sub">—</span>
                    @endif
                </td>
                <td>{{ $v['applied_words'] ?? '—' }}</td>
                <td><span class="badge {{ $chip }}">{{ $v['status_word'] }}</span></td>
                <td class="ap-actions">
                    @if ($v['chat']['open'])
                        @include('partials.chat-button', ['chatApp' => $a->application_id, 'chatName' => $v['name'], 'chatRoom' => $a->room?->room_name ?? '', 'chatUnread' => $v['chat']['unread'], 'chatLabel' => 'Message', 'chatSr' => $v['name'], 'chatClass' => 'btn btn-line'])
                    @endif
                    @if ($a->status === 'Pending')
                        <button type="button" class="btn btn-green" data-verify data-app="{{ $a->application_id }}" data-room="{{ $a->room_id }}" data-user="{{ $a->user_id }}" data-who="{{ $v['name'] }}">Verify<span class="sr"> {{ $v['name'] }}</span></button>
                        <button type="button" class="btn btn-red" data-reject data-app="{{ $a->application_id }}" data-room="{{ $a->room_id }}" data-who="{{ $v['name'] }}">Reject<span class="sr"> {{ $v['name'] }}</span></button>
                    @elseif ($r->can_assign)
                        <button type="button" class="btn btn-dark" data-assign data-room="{{ $a->room_id }}" data-user="{{ $a->user_id }}" data-who="{{ $v['name'] }}" data-room-name="{{ $a->room?->room_name }}">Assign to room</button>
                    @elseif ($r->reason)
                        <span class="t-sub">{{ $r->reason }}</span>
                    @else
                        <span class="t-sub">No action needed · Chat closed</span>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    </div>

    <ul class="ap-cards" data-ap-root>
        @foreach ($rows as $r)
            <li>@include('landlord.partials.applicant-card', ['v' => $r->view, 'u' => $r->app->user, 'roomName' => $r->app->room?->room_name, 'address' => $r->app->room?->address, 'canAssign' => $r->can_assign, 'reason' => $r->reason, 'idPrefix' => 'card-'])</li>
        @endforeach
    </ul>
    @endif
</main>

{{-- Assign to room: contract dates, then the same request as "Assign" on the dashboard. --}}
<dialog class="dlg small" id="assignModal" aria-labelledby="assign-title" aria-describedby="assign-who">
    <form method="dialog" id="assignForm" novalidate>
        <div class="dlg-h"><div class="dlg-t">
            <h2 id="assign-title">Assign to room</h2>
            <button type="button" class="btn btn-line" data-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
        </div></div>
        <div class="dlg-b">
            <p class="lead" id="assign-who"></p>
            <p class="form-err" role="alert" id="as_err" hidden></p>
            <div class="row2">
                <div class="field"><label for="as_start">Contract start</label><input class="input" type="date" id="as_start" required></div>
                <div class="field"><label for="as_end">Contract end</label><input class="input" type="date" id="as_end" required></div>
            </div>
        </div>
        <div class="dlg-f">
            <button type="button" class="btn btn-line" data-close>Cancel</button>
            <button type="submit" class="btn btn-dark" id="as_go">Assign</button>
        </div>
    </form>
</dialog>

@include('landlord.partials.viewing-dialog')
@include('landlord.partials.confirm-dialog')
@include('partials.chat-dialog', ['side' => 'landlord'])

<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    @include('partials.legal-links')
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>
@endsection
