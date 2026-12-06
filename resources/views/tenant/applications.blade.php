@extends('tenant.layout')

@section('title', 'Applications · RSYNC')

@php
    $chip = ['Pending' => 'wait', 'Verified' => 'av', 'Rejected' => 'oc', 'Cancelled' => 'off'];
@endphp

@section('page')
    <div class="page-head">
        <div>
            <h1>Applications</h1>
            <p class="summary">Rooms you applied for, newest first.</p>
        </div>
        <a class="btn btn-line" href="{{ route('rooms.index') }}"><i class="bx bx-search" aria-hidden="true"></i>Find a room</a>
    </div>

    @include('tenant.partials.flash')

    @if ($applications->isEmpty())
        <div class="empty">
            <h2>No applications yet</h2>
            <p>Apply for a room to get started. Your applications and viewing times show up here.</p>
            <a class="btn btn-dark" href="{{ route('rooms.index') }}"><i class="bx bx-search" aria-hidden="true"></i>Find a room</a>
        </div>
    @else
        <section class="card" aria-label="Your applications">
            <ul class="apps-list">
            @foreach ($applications as $app)
                @php
                    // A contract was made from it: no viewing or cancelling any more, the messages are only to read.
                    $became = in_array((int) $app->application_id, $archivedApps, true);
                    $open = $app->isActive() && ! $became;
                    $plans = array_filter([
                        $app->move_in_date ? 'Move in ' . $app->move_in_date->format('M j, Y') : null,
                        $app->stayWords(),
                        $app->peopleWords(),
                        $app->contactPrefWord() ? 'Prefers ' . strtolower($app->contactPrefWord()) : null,
                    ]);
                    $when = $app->viewingWords();
                    $pickData = 'data-t-pick="' . (int) $app->application_id . '" data-room-name="' . e($app->room_name) . '"'
                        . ($app->hasViewing() ? ' data-date="' . $app->viewing_at->format('Y-m-d') . '" data-time="' . $app->viewing_at->format('H:i') . '" data-current="' . e($when) . '"' : '');
                    $hId = 'application-' . $app->application_id . '-h';
                @endphp
                <li class="app" id="application-{{ $app->application_id }}" aria-labelledby="{{ $hId }}">
                    <span class="app-ph">
                        @if ($app->cover_image)
                            <img src="{{ \App\Support\RoomPhotos::url($app->cover_image) }}" alt="" loading="lazy" decoding="async" width="96" height="72" data-hide-broken>
                        @endif
                        <i class="bx bx-image" aria-hidden="true"></i>
                    </span>
                    <h2 id="{{ $hId }}">{{ $app->room_name }}</h2>
                    <span class="chip {{ $chip[$app->status] ?? 'off' }}">{{ \App\Models\RoomApplication::statusWord($app->status) }}</span>
                    <p class="app-meta">₱{{ number_format($app->price) }} / month · applied {{ $app->applied_at?->format('M j, Y \a\t g:i A') ?? 'earlier' }}</p>

                    <div class="app-body">
                        @if ($open && $plans)<p class="app-plans">{{ implode(' · ', $plans) }}</p>@endif

                        @if ($open)
                            {{-- Seeing the room: who proposed which time, and what the tenant can do now. --}}
                            @if (! $app->hasViewing())
                                <div class="vw vw-none">
                                    <i class="bx bx-calendar" aria-hidden="true"></i>
                                    <div class="vw-text"><p class="vw-title">No viewing time yet</p><p class="vw-sub">Ask to see the room before you decide.</p></div>
                                    <div class="vw-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Ask to see the room<span class="sr"> {{ $app->room_name }}</span></button></div>
                                </div>
                            @elseif ($app->viewingIsPast())
                                <div class="vw vw-wait">
                                    <i class="bx bx-time-five" aria-hidden="true"></i>
                                    <div class="vw-text"><p class="vw-title">{{ $app->viewing_status === 'confirmed' ? 'Viewing was on ' : 'Time passed: ' }}{{ $when }}</p></div>
                                    <div class="vw-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Ask for another time<span class="sr"> for {{ $app->room_name }}</span></button></div>
                                </div>
                            @elseif ($app->viewing_status === 'confirmed')
                                <div class="vw vw-ok">
                                    <i class="bx bx-calendar-check" aria-hidden="true"></i>
                                    <div class="vw-text"><p class="vw-title">Viewing set: {{ $when }}</p><p class="vw-sub">At the room{{ $app->address ? ', ' . $app->address : '' }}.</p></div>
                                    <div class="vw-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Change time<span class="sr"> for {{ $app->room_name }}</span></button></div>
                                </div>
                            @elseif ($app->viewingWaitsFor('tenant'))
                                <div class="vw vw-ask">
                                    <i class="bx bx-calendar-event" aria-hidden="true"></i>
                                    <div class="vw-text"><p class="vw-title">The landlord suggests: {{ $when }}</p><p class="vw-sub">Accept this time, or pick another one.</p></div>
                                    <div class="vw-do">
                                        <form method="POST" action="{{ route('tenant.applications.viewing.accept', $app->application_id) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-dark btn-sm">Accept this time<span class="sr"> for {{ $app->room_name }}</span></button>
                                        </form>
                                        <button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Pick another time<span class="sr"> for {{ $app->room_name }}</span></button>
                                    </div>
                                </div>
                            @else
                                <div class="vw vw-wait">
                                    <i class="bx bx-time-five" aria-hidden="true"></i>
                                    <div class="vw-text"><p class="vw-title">You asked to see the room: {{ $when }}</p><p class="vw-sub">Waiting for the landlord to confirm.</p></div>
                                    <div class="vw-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Change time<span class="sr"> for {{ $app->room_name }}</span></button></div>
                                </div>
                            @endif
                        @endif

                        @if ($app->status === 'Pending')
                            <p class="app-note">Waiting for the landlord's answer. They can see your contact details.</p>
                        @elseif ($became)
                            @php $became_t = $app->landlord_name ? explode(' ', trim($app->landlord_name))[0] : 'landlord'; @endphp
                            <p class="app-note ok">You rent this room now. To write to {{ $app->landlord_name ? $became_t : 'the landlord' }}, use Message {{ $became_t }} on My room.</p>
                        @elseif ($app->status === 'Verified')
                            <p class="app-note ok">The landlord verified your application. They will contact you about the next steps.</p>
                        @elseif ($app->status === 'Rejected')
                            <p class="app-note bad">The landlord rejected this application. Your contact details are hidden from them. Try another room.</p>
                        @elseif ($app->status === 'Cancelled')
                            <p class="app-note">You cancelled this application. Your contact details are hidden from the landlord.</p>
                        @endif

                        {{-- Messages with the landlord: open while the application is; afterwards (closed, or it became
                             a contract: then the conversation goes on from My room) only to read the history. --}}
                        @if ($open || in_array((int) $app->application_id, $withMessages, true))
                            <div class="app-acts">
                                @include('partials.chat-button', [
                                    'chatApp' => $app->application_id, 'chatName' => $app->landlord_name ?: 'The landlord', 'chatRoom' => $app->room_name,
                                    'chatUnread' => (int) ($unreadMessages[$app->application_id] ?? 0),
                                    'chatLabel' => $open ? ($app->landlord_name ? 'Message ' . (explode(' ', trim($app->landlord_name))[0] ?: 'landlord') : 'Message landlord') : 'Read messages', 'chatSr' => 'about ' . $app->room_name,
                                    'chatClass' => $open ? 'btn btn-dark btn-sm' : 'btn btn-line btn-sm',
                                ])
                                @if ($open)
                                    <form method="POST" action="{{ route('tenant.applications.cancel', $app->application_id) }}" data-cancel-form data-room-name="{{ $app->room_name }}">
                                        @csrf
                                        <button type="submit" class="btn-quiet">Cancel application<span class="sr"> for {{ $app->room_name }}</span></button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </div>
                </li>
            @endforeach
            </ul>
        </section>
    @endif
@endsection

@section('after')
{{-- Ask for a (different) day and time to see a room. The page script sets the form address. --}}
<dialog class="dlg small" id="tViewingDialog" aria-labelledby="tv-title" aria-describedby="tv-who" @if ($viewingReopen) data-reopen="{{ (int) $viewingReopen }}" @endif>
    <form method="POST" action="" id="tViewingForm" data-url-template="{{ route('tenant.applications.viewing.propose', 0) }}" novalidate>
        @csrf
        <div class="dlg-h">
            <div class="dlg-t">
                <h2 id="tv-title">Pick a time to see the room</h2>
            </div>
        </div>
        <div class="dlg-b">
            <p class="dlg-who" id="tv-who"></p>
            <p class="dlg-err" role="alert" id="tv_err" hidden></p>
            <div class="row2">
                <div class="field">
                    <label for="tv_date">Day</label>
                    <input type="date" id="tv_date" name="viewing_date" required min="{{ now()->toDateString() }}" max="{{ now()->addDays(\App\Models\RoomApplication::VIEWING_DAYS_AHEAD)->toDateString() }}">
                </div>
                <div class="field">
                    <label for="tv_time">Time</label>
                    <select id="tv_time" name="viewing_time" required>
                        <option value="">Choose a time</option>
                        @foreach ($slots as $value => $words)
                            <option value="{{ $value }}">{{ $words }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="muted">The landlord gets an email and a notice, and confirms it or picks another time.</p>
        </div>
        <div class="dlg-f">
            <button type="button" class="btn btn-line" data-tdlg-close>Cancel</button>
            <button type="submit" class="btn btn-dark">Send this time</button>
        </div>
    </form>
</dialog>

{{-- Cancel an application: Keep it has the focus. --}}
<dialog class="dlg small confirm" id="tCancelDialog" role="alertdialog" aria-labelledby="tc-title" aria-describedby="tc-body">
    <div class="dlg-b">
        <h2 id="tc-title">Cancel your application?</h2>
        <p id="tc-body"></p>
    </div>
    <div class="dlg-f">
        <button type="button" class="btn btn-line" data-tdlg-close autofocus>Keep it</button>
        <button type="button" class="btn btn-danger" id="tc_go">Cancel application</button>
    </div>
</dialog>

{{-- Messages with the landlord of one application (a notice link ?chat=12 opens it). --}}
@include('partials.chat-dialog', ['side' => 'tenant'])
@endsection
