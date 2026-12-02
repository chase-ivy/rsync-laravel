{{--
    One applicant as a card, for the landlord: the Applicants window of a room (rendered by the server and sent
    in the JSON as "card") and the phone layout of the Applicants page.
    $v = App\Support\ApplicantView::make(...)  (contact, answers and viewing are already null when the application is closed)
    $u = the tenant (User, for the photo)       $roomName = show the room (Applicants page)   $address = the room's address
    $canAssign, $reason = "Assign to room" for Verified applicants
--}}
@php
    $c = $v['contact'];
    $d = $v['details'];
    $chip = ['Pending' => 'wait', 'Verified' => 'av', 'Rejected' => 'oc', 'Cancelled' => 'off'][$v['status']] ?? 'wait';
    $pref = $c['pref'] ?? null;
    $facts = array_filter([
        $d && $d['move_in_words'] ? ['bx-calendar', 'Move in ' . $d['move_in_words']] : null,
        $d && $d['stay_words'] ? ['bx-time-five', $d['stay_words']] : null,
        $d && $d['people_words'] ? ['bx-user', $d['people_words']] : null,
    ]);
    $buttons = $c ? array_filter([
        'call' => $c['tel'] ? ['bx-phone', 'Call', $c['tel']] : null,
        'text' => $c['sms'] ? ['bx-message-rounded', 'Text', $c['sms']] : null,
        'email' => $c['mailto'] ? ['bx-envelope', 'Email', $c['mailto']] : null,
        'messenger' => $c['facebook'] ? ['bxl-facebook-circle', 'Facebook', $c['facebook']] : null,
    ]) : [];
@endphp
<article class="apc" id="{{ ($idPrefix ?? 'app-') . $v['application_id'] }}" aria-labelledby="{{ ($idPrefix ?? 'app-') . $v['application_id'] }}-name">
    <div class="apc-top">
        @include('partials.avatar', ['u' => $u, 'size' => 44, 'noPhoto' => ! $c])   {{-- closed application: initials only --}}
        <div class="apc-id">
            <h3 id="{{ ($idPrefix ?? 'app-') . $v['application_id'] }}-name">{{ $v['name'] }}</h3>
            <p class="apc-sub">
                @isset($roomName){{ $roomName }} · @endisset
                @if ($v['age'] !== null){{ $v['age'] }} years old · @endif
                Applied {{ $v['applied_words'] ?? '—' }}
                @if ($c)
                    · @if ($c['valid_id_url'])<a href="{{ $c['valid_id_url'] }}" target="_blank" rel="noopener">View valid ID<span class="sr"> of {{ $v['name'] }} (opens in a new tab)</span></a>@else No valid ID yet @endif
                @endif
            </p>
        </div>
        <span class="chip {{ $chip }}">{{ $v['status_word'] }}</span>
    </div>

    @if ($v['active'] && $c)
        @if ($facts || $pref)
            <ul class="apc-facts">
                @foreach ($facts as [$icon, $text])
                    <li><i class="bx {{ $icon }}" aria-hidden="true"></i>{{ $text }}</li>
                @endforeach
                @if ($pref)<li class="apc-pref"><i class="bx bx-star" aria-hidden="true"></i>Prefers {{ strtolower($c['pref_word']) }}</li>@endif
            </ul>
        @endif
        @if ($d['note'])
            <blockquote class="apc-note"><span class="sr">Note from {{ $v['name'] }}: </span>{{ $d['note'] }}</blockquote>
        @endif

        @include('landlord.partials.viewing-box', ['v' => $v, 'address' => $address ?? null])

        {{-- Laptops: the details as links. Phones: large buttons (the preferred one is dark). --}}
        <p class="apc-links">
            @if ($c['phone'])<a href="{{ $c['tel'] }}">{{ $c['phone'] }}</a>@endif
            @if ($c['email'])<span aria-hidden="true">·</span> <a href="{{ $c['mailto'] }}">{{ $c['email'] }}</a>@endif
            @if ($c['facebook'])<span aria-hidden="true">·</span> <a href="{{ $c['facebook'] }}" target="_blank" rel="noopener nofollow">Facebook<span class="sr"> profile of {{ $v['name'] }} (opens in a new tab)</span></a>@endif
        </p>
        <div class="apc-call" role="group" aria-label="Contact {{ $v['name'] }}">
            @foreach ($buttons as $key => [$icon, $label, $href])
                <a class="btn {{ $pref === $key ? 'btn-dark is-pref' : 'btn-line' }}" href="{{ $href }}" @if ($key === 'messenger') target="_blank" rel="noopener nofollow" @endif>
                    <i class="bx {{ $icon }}" aria-hidden="true"></i>{{ $label }}@if ($pref === $key)<span class="sr"> (preferred)</span>@endif
                </a>
            @endforeach
        </div>
    @elseif ($v['hidden_reason'])
        <p class="apc-hidden"><i class="bx bx-lock-alt" aria-hidden="true"></i>{{ $v['hidden_reason'] }}</p>
    @endif

    <div class="apc-do">
        @if ($v['chat']['open'])
            @include('partials.chat-button', ['chatApp' => $v['application_id'], 'chatName' => $v['name'], 'chatRoom' => $chatRoom ?? $roomName ?? '', 'chatUnread' => $v['chat']['unread'], 'chatLabel' => 'Message', 'chatSr' => $v['name'], 'chatClass' => 'btn btn-line btn-sm'])
        @endif
        @if ($v['status'] === 'Pending')
            <button type="button" class="btn btn-dark btn-sm" data-verify="{{ $v['application_id'] }}" data-app="{{ $v['application_id'] }}" data-room="{{ $v['room_id'] }}" data-user="{{ $v['user_id'] }}" data-who="{{ $v['name'] }}">Verify<span class="sr"> {{ $v['name'] }}</span></button>
            <button type="button" class="btn btn-line btn-sm" data-reject="{{ $v['application_id'] }}" data-app="{{ $v['application_id'] }}" data-room="{{ $v['room_id'] }}" data-who="{{ $v['name'] }}">Reject<span class="sr"> {{ $v['name'] }}</span></button>
        @elseif ($v['status'] === 'Verified')
            @if ($canAssign ?? false)
                <button type="button" class="btn btn-dark btn-sm" data-assign-user="{{ $v['user_id'] }}" data-assign-name="{{ $v['name'] }}" data-room="{{ $v['room_id'] }}" data-room-name="{{ $roomName ?? '' }}">Assign to room<span class="sr"> {{ $v['name'] }}</span></button>
            @else
                <span class="hint">{{ $reason ?? 'Cannot assign' }}</span>
            @endif
        @else
            <span class="hint">No action needed · Chat closed</span>
        @endif
    </div>
</article>
