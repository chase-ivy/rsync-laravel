{{--
    "About this room" box of the Add / Edit room windows: a plain prompt list, a starter the landlord can insert,
    and a live character count. $prefix = "add" or "edit"; $required = the Add window needs at least $min characters
    (the server checks it again); $value = the text to start with (Add room after an error: the old text).
--}}
@php $min = \App\Models\Room::DESCRIPTION_MIN; @endphp
<div class="field" data-desc-box>
    <label for="{{ $prefix }}_desc">About this room @if ($required)<span class="opt">(required, at least {{ $min }} characters)</span>@else<span class="opt">(tenants read this first)</span>@endif</label>
    <ul class="hint desc-tips" id="{{ $prefix }}_desc_tips">
        <li>The room: size, bed, window, furniture, floor.</li>
        <li>Who it suits: students, workers, couples, how many people.</li>
        <li>House rules: curfew, visitors, pets, quiet hours.</li>
        <li>What is nearby: school, jeepney route, market.</li>
    </ul>
    <textarea class="input" id="{{ $prefix }}_desc" name="description" maxlength="5000" rows="6" data-min="{{ $min }}" @if ($required) required minlength="{{ $min }}" @endif
              aria-describedby="{{ $prefix }}_desc_tips {{ $prefix }}_desc_count {{ $prefix }}_desc_err"
              data-msg-missing="Please describe the room so tenants know what to expect (at least {{ $min }} characters)."
              data-msg-short="Please write a little more: at least {{ $min }} characters about the room, the house rules and what is nearby."
              placeholder="e.g. Quiet 12 sqm room for one student, with a bed, study table and a window facing the garden. Visitors until 9 PM, no pets. 5 minutes by jeepney to SLU.">{{ $value ?? '' }}</textarea>
    <p class="hint" id="{{ $prefix }}_desc_count" data-desc-count aria-live="polite"></p>
    <p class="f-err" id="{{ $prefix }}_desc_err" hidden></p>
    <button type="button" class="btn-quiet plain" data-desc-starter>Insert a starter to fill in</button>
</div>
