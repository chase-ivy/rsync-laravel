{{--
    The viewing request of one OPEN application, for the landlord (Applicants window, Applicants page).
    $v = App\Support\ApplicantView::make(...)   $address = the room's address (optional)   $compact = table cell
    Buttons carry data-v-confirm / data-v-pick; resources/js/applicant-actions.js handles them.
--}}
@php
    $w = $v['viewing'];
    $compact = $compact ?? false;
    $first = strtok((string) $v['name'], ' ') ?: $v['name'];
    $pick = fn (string $label, string $class) => '<button type="button" class="btn ' . $class . '" data-v-pick="' . $v['application_id'] . '" data-who="' . e($v['name']) . '"'
        . ($w ? ' data-date="' . e($w['date']) . '" data-time="' . e($w['time']) . '" data-current="' . e($w['words']) . '"' : '')
        . '>' . e($label) . '<span class="sr"> for ' . e($v['name']) . '</span></button>';
@endphp
@if (! $w)
    <div class="vw vw-none">
        @unless ($compact)<i class="bx bx-calendar" aria-hidden="true"></i>@endunless
        <div class="vw-text">
            <p class="vw-sub">No viewing time asked for.</p>
        </div>
        <div class="vw-do">{!! $pick('Suggest a time', 'btn-line btn-sm') !!}</div>
    </div>
@elseif ($w['confirmed'] && ! $w['past'])
    <div class="vw vw-ok">
        @unless ($compact)<i class="bx bx-calendar-check" aria-hidden="true"></i>@endunless
        <div class="vw-text">
            <p class="vw-title">@if ($compact)<span class="vw-dot" aria-hidden="true"></span>{{ $w['words'] }}@else Viewing set: {{ $w['words'] }}@endif</p>
            <p class="vw-sub">@if ($compact)Confirmed @else At the room{{ filled($address ?? null) ? ', ' . $address : '' }}.@endif</p>
        </div>
        <div class="vw-do">{!! $pick('Change', 'link-btn vw-link') !!}</div>
    </div>
@elseif ($w['past'])
    <div class="vw vw-past">
        @unless ($compact)<i class="bx bx-calendar" aria-hidden="true"></i>@endunless
        <div class="vw-text">
            <p class="vw-title">{{ $w['words'] }}</p>
            <p class="vw-sub">{{ $w['confirmed'] ? 'Done' : 'This time has passed without a confirmation.' }}</p>
        </div>
        <div class="vw-do">{!! $pick($w['confirmed'] ? 'Set another viewing' : 'Pick another time', 'btn-line btn-sm') !!}</div>
    </div>
@elseif ($w['needs_answer'])
    <div class="vw vw-ask">
        @unless ($compact)<i class="bx bx-calendar-event" aria-hidden="true"></i>@endunless
        <div class="vw-text">
            <p class="vw-title">@unless ($compact){{ $w['status'] === 'changed' ? 'Asks for a new time: ' : 'Wants to see the room: ' }}@endunless{{ $w['words'] }}</p>
            <p class="vw-sub">{{ $w['status'] === 'changed' ? $first . ' asked for this new time' : $w['by_words'] }}</p>
        </div>
        <div class="vw-do">
            <button type="button" class="btn btn-dark btn-sm" data-v-confirm="{{ $v['application_id'] }}" data-who="{{ $v['name'] }}" data-when="{{ $w['words'] }}">Confirm<span class="sr"> {{ $w['words'] }} for {{ $v['name'] }}</span></button>
            {!! $pick($compact ? 'Other time' : 'Pick another time', 'btn-line btn-sm') !!}
        </div>
    </div>
@else
    {{-- The landlord suggested this time; the tenant has not answered yet. --}}
    <div class="vw vw-wait">
        @unless ($compact)<i class="bx bx-time-five" aria-hidden="true"></i>@endunless
        <div class="vw-text">
            <p class="vw-title">@unless ($compact)You suggested: @endunless{{ $w['words'] }}</p>
            <p class="vw-sub">Waiting for {{ $first }} to confirm</p>
        </div>
        <div class="vw-do">{!! $pick('Change', 'link-btn vw-link') !!}</div>
    </div>
@endif
