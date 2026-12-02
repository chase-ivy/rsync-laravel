{{--
    "Price is: per person / for the whole room" for the Add / Edit room windows.
    $prefix = "add" or "edit" (keeps the ids unique); $selected = the ticked key (Add room: per person,
    Edit room: set by the page script unless the form was sent back with old values).
--}}
@php $selected = $selected ?? null; @endphp
<fieldset class="field">
    <legend class="flabel">Price is</legend>
    <div class="radio-cards">
        @foreach (\App\Models\Room::PRICE_TYPES as $key => $label)
            @php [$title, $sub] = array_pad(explode(' (', rtrim($label, ')'), 2), 2, ''); @endphp
            <label class="rc" for="{{ $prefix }}_pt_{{ $key }}">
                <input type="radio" name="price_type" value="{{ $key }}" id="{{ $prefix }}_pt_{{ $key }}" required @checked($selected === $key)>
                <span>{{ $title }}<small>{{ ucfirst($sub) }}</small></span>
            </label>
        @endforeach
    </div>
    <p class="hint">A whole-room price is split by how many tenants can live there.</p>
</fieldset>
