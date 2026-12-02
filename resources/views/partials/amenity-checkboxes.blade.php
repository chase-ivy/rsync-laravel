{{--
    Amenities checklist for the Add / Edit room windows.
    $prefix = "add" or "edit" (keeps the checkbox ids unique); $checked = keys to tick (Add room: none).
--}}
<fieldset class="field">
    <legend class="flabel">Amenities <span class="opt">(tick all that apply)</span></legend>
    <div class="checks" data-amenities-for="{{ $prefix }}">
        @foreach (\App\Models\Room::AMENITIES as $key => [$label, $icon])
            <label class="ck" for="{{ $prefix }}_am_{{ $key }}">
                <input type="checkbox" name="amenities[]" value="{{ $key }}" id="{{ $prefix }}_am_{{ $key }}" @checked(in_array($key, $checked ?? [], true))>
                <i class="bx {{ $icon }}" aria-hidden="true"></i>{{ $label }}
            </label>
        @endforeach
    </div>
</fieldset>
