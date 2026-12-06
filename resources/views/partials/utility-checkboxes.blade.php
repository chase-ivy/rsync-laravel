{{--
    Utilities checklist for the Add / Edit room windows (water, electricity: monthly bills, not amenities).
    $prefix = "add" or "edit" (keeps the checkbox ids unique); $checked = keys to tick (Add room: none).
--}}
<fieldset class="field">
    <legend class="flabel">Utilities included in the rent <span class="opt">(tick the bills you pay for)</span></legend>
    <div class="checks" data-utilities-for="{{ $prefix }}">
        @foreach (\App\Models\Room::UTILITIES as $key => [$label, $icon])
            <label class="ck" for="{{ $prefix }}_ut_{{ $key }}">
                <input type="checkbox" name="utilities[]" value="{{ $key }}" id="{{ $prefix }}_ut_{{ $key }}" @checked(in_array($key, $checked ?? [], true))>
                <i class="bx {{ $icon }}" aria-hidden="true"></i>{{ $label }} included
            </label>
        @endforeach
    </div>
    <p class="hint">Leave a box empty when the tenant pays that bill. Tenants see which utilities are included and which they pay.</p>
</fieldset>
