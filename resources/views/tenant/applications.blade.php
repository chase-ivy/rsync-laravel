@extends('tenant.layout')

@section('title', 'Applications · RSYNC')

@section('page')
    <div class="sec-head">
        <h2>Applications</h2>
        <p>Rooms you have applied for, newest first.</p>
    </div>

    @if ($applications->isEmpty())
        <div class="card empty">
            <i class="bx bx-file" aria-hidden="true"></i>
            <p>No applications yet. <a href="{{ route('rooms.index') }}">Apply for a room</a> to get started.</p>
        </div>
    @else
        <div class="app-grid">
        @foreach ($applications as $app)
            @php
                // A contract was made from it: no viewing or cancelling any more, the messages are only to read.
                $became = in_array((int) $app->application_id, $archivedApps, true);
                $open = $app->isActive() && ! $became;
                $plans = array_filter([
                    $app->move_in_date ? 'Move in ' . $app->move_in_date->format('M j, Y') : null,
                    $app->stayWords(),
                    $app->contactPrefWord() ? 'Prefers ' . strtolower($app->contactPrefWord()) : null,
                ]);
                $when = $app->viewingWords();
                $pickData = 'data-t-pick="' . $app->application_id . '" data-room-name="' . e($app->room_name) . '"'
                    . ($app->hasViewing() ? ' data-date="' . $app->viewing_at->format('Y-m-d') . '" data-time="' . $app->viewing_at->format('H:i') . '" data-current="' . e($when) . '"' : '');
            @endphp
            <article class="card room-card" id="application-{{ $app->application_id }}">
                <div class="room-card-media">
                    @if ($app->cover_image)
                        <img src="{{ \App\Support\RoomPhotos::url($app->cover_image) }}" alt="" class="room-card-img" loading="lazy" decoding="async" width="400" height="250" onerror="this.remove()">
                    @endif
                    <i class="bx bx-image" aria-hidden="true"></i>
                </div>
                <div class="room-card-body">
                    <div class="room-card-head">
                        <h3 class="room-card-name">{{ $app->room_name }}</h3>
                        <div class="room-card-status {{ strtolower((string) $app->status) }}">{{ \App\Models\RoomApplication::statusWord($app->status) }}</div>
                    </div>
                    <div class="room-card-price">₱{{ number_format($app->price) }}<span>/month</span></div>
                    <div class="room-card-info">
                        <p class="room-card-desc">{{ $app->description }}</p>
                        <strong>Applied:</strong> {{ $app->applied_at?->format('M d, Y \a\t h:i A') ?? '—' }}
                        @if ($open && $plans)<p class="app-plans">{{ implode(' · ', $plans) }}</p>@endif
                    </div>

                    @if ($open)
                        {{-- Seeing the room: who proposed which time, and what the tenant can do now. --}}
                        @if (! $app->hasViewing())
                            <div class="tv tv-none">
                                <p class="tv-title">No viewing time yet</p>
                                <p class="tv-sub">Ask to see the room before you decide.</p>
                                <div class="tv-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Ask to see the room<span class="sr-only"> {{ $app->room_name }}</span></button></div>
                            </div>
                        @elseif ($app->viewingIsPast())
                            <div class="tv tv-past">
                                <p class="tv-title">{{ $app->viewing_status === 'confirmed' ? 'Viewing was on ' : 'Time passed: ' }}{{ $when }}</p>
                                <div class="tv-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Ask for another time<span class="sr-only"> for {{ $app->room_name }}</span></button></div>
                            </div>
                        @elseif ($app->viewing_status === 'confirmed')
                            <div class="tv tv-ok">
                                <p class="tv-title"><i class="bx bx-calendar-check" aria-hidden="true"></i>Viewing set: {{ $when }}</p>
                                <p class="tv-sub">At the room{{ $app->address ? ', ' . $app->address : '' }}.</p>
                                <div class="tv-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Change time<span class="sr-only"> for {{ $app->room_name }}</span></button></div>
                            </div>
                        @elseif ($app->viewingWaitsFor('tenant'))
                            <div class="tv tv-ask">
                                <p class="tv-title"><i class="bx bx-calendar-event" aria-hidden="true"></i>The landlord suggests: {{ $when }}</p>
                                <p class="tv-sub">Accept this time, or pick another one.</p>
                                <div class="tv-do">
                                    <form method="POST" action="{{ route('tenant.applications.viewing.accept', $app->application_id) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-ink btn-sm">Accept this time<span class="sr-only"> for {{ $app->room_name }}</span></button>
                                    </form>
                                    <button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Pick another time<span class="sr-only"> for {{ $app->room_name }}</span></button>
                                </div>
                            </div>
                        @else
                            <div class="tv tv-wait">
                                <p class="tv-title"><i class="bx bx-time-five" aria-hidden="true"></i>You asked to see the room: {{ $when }}</p>
                                <p class="tv-sub">Waiting for the landlord to confirm.</p>
                                <div class="tv-do"><button type="button" class="btn btn-line btn-sm" {!! $pickData !!}>Change time<span class="sr-only"> for {{ $app->room_name }}</span></button></div>
                            </div>
                        @endif
                    @endif

                    @if ($app->status === 'Pending')
                        <div class="room-card-note">Waiting for the landlord's answer. They can see your contact details.</div>
                    @elseif ($became)
                        <div class="room-card-note ok">You rent this room now. To write to the landlord, use Message landlord on My room.</div>
                    @elseif ($app->status === 'Verified')
                        <div class="room-card-note ok">The landlord verified your application. They will contact you about the next steps.</div>
                    @elseif ($app->status === 'Rejected')
                        <div class="room-card-note bad">The landlord rejected this application. Your contact details are hidden from them. Try another room.</div>
                    @elseif ($app->status === 'Cancelled')
                        <div class="room-card-note off">You cancelled this application. Your contact details are hidden from the landlord.</div>
                    @endif

                    {{-- Messages with the landlord: open while the application is; afterwards (closed, or it became
                         a contract: then the conversation goes on from My room) only to read the history. --}}
                    @php $chatOpen = $open; @endphp
                    @if ($chatOpen || in_array((int) $app->application_id, $withMessages, true))
                        <div class="app-chat">
                            @include('partials.chat-button', [
                                'chatApp' => $app->application_id, 'chatName' => $app->landlord_name ?: 'The landlord', 'chatRoom' => $app->room_name,
                                'chatUnread' => (int) ($unreadMessages[$app->application_id] ?? 0),
                                'chatLabel' => $chatOpen ? 'Message landlord' : 'Read messages', 'chatSr' => 'about ' . $app->room_name,
                                'chatClass' => $chatOpen ? 'btn btn-ink btn-sm' : 'btn btn-line btn-sm',
                            ])
                        </div>
                    @endif

                    @if ($open)
                        <form method="POST" action="{{ route('tenant.applications.cancel', $app->application_id) }}" class="app-cancel" data-cancel-form data-room-name="{{ $app->room_name }}">
                            @csrf
                            <button type="submit" class="btn-quiet">Cancel application<span class="sr-only"> for {{ $app->room_name }}</span></button>
                        </form>
                    @endif
                </div>
            </article>
        @endforeach
        </div>
    @endif
@endsection

@section('after')
{{-- Ask for a (different) day and time to see a room. The page script sets the form address. --}}
<dialog class="tdlg" id="tViewingDialog" aria-labelledby="tv-title" aria-describedby="tv-who" @if ($viewingReopen) data-reopen="{{ (int) $viewingReopen }}" @endif>
    <form method="POST" action="" id="tViewingForm" data-url-template="{{ route('tenant.applications.viewing.propose', 0) }}" novalidate>
        @csrf
        <div class="tdlg-h">
            <h2 id="tv-title">Pick a time to see the room</h2>
            <button type="button" class="btn btn-line btn-sm" data-tdlg-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
        </div>
        <div class="tdlg-b">
            <p id="tv-who"></p>
            <p class="tdlg-err" role="alert" id="tv_err" hidden></p>
            <div class="tdlg-row">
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
        <div class="tdlg-f">
            <button type="button" class="btn btn-line" data-tdlg-close>Cancel</button>
            <button type="submit" class="btn btn-ink">Send this time</button>
        </div>
    </form>
</dialog>

{{-- Cancel an application: Keep it has the focus. --}}
<dialog class="tdlg small" id="tCancelDialog" role="alertdialog" aria-labelledby="tc-title" aria-describedby="tc-body">
    <div class="tdlg-b">
        <h2 id="tc-title">Cancel your application?</h2>
        <p id="tc-body"></p>
    </div>
    <div class="tdlg-f">
        <button type="button" class="btn btn-line" data-tdlg-close autofocus>Keep it</button>
        <button type="button" class="btn btn-danger" id="tc_go">Cancel application</button>
    </div>
</dialog>
@endsection
