{{--
    Room filters (home page and /rooms). A plain GET form: works without JavaScript and the result is a link that can be shared.
    $action = where the form goes; $filters = App\Support\RoomFilters; $areas = [area => room count].
    Optional: $stacked = narrow version for the home page search card.
--}}
<form class="filters{{ ($stacked ?? false) ? ' filters--stacked' : '' }}" method="get" action="{{ $action }}" role="search" aria-label="Find a room" data-filters>
    <label class="f-field f-key">
        <span class="f-label">Keyword</span>
        <span class="f-box f-suggest"><i class="bx bx-search" aria-hidden="true"></i><input type="search" name="name" value="{{ $filters->name }}" placeholder="Room name or street" maxlength="100"
            autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="suggest-{{ $uid = substr(md5($action . ($stacked ?? '')), 0, 6) }}" data-suggest="{{ route('rooms.suggest') }}">
            <ul class="suggest" id="suggest-{{ $uid }}" role="listbox" aria-label="Suggestions" hidden></ul></span>
    </label>
    {{-- "Near a place" picked from the live search (kept when other filters change). --}}
    <input type="hidden" name="near" value="{{ $filters->near }}" data-near>
    <input type="hidden" name="near_lat" value="{{ $filters->nearLat }}" data-near>
    <input type="hidden" name="near_lng" value="{{ $filters->nearLng }}" data-near>

    <label class="f-field">
        <span class="f-label">Location</span>
        <span class="f-box"><i class="bx bx-map" aria-hidden="true"></i><select name="area" data-autosubmit>
            <option value="">Any location</option>
            @foreach ($areas as $area => $count)
                <option value="{{ $area }}" @selected($filters->area === $area)>{{ $area }} ({{ $count }})</option>
            @endforeach
        </select></span>
    </label>

    {{-- Budget: one plain "Up to ₱" box. A lowest price (?min=) still works from old links and stays in the
         form as a hidden field; its chip above the results (e.g. "₱1,000 – ₱3,000") removes it. --}}
    <label class="f-field f-budget">
        <span class="f-label">Monthly budget per person</span>
        <span class="f-box f-upto"><span class="f-upto-text" aria-hidden="true">Up to ₱</span><input type="number" name="max" value="{{ $filters->max }}" placeholder="any amount" min="0" step="100" inputmode="numeric" aria-label="Up to how many pesos a month, per person"></span>
    </label>
    @if ($filters->min !== null)
        <input type="hidden" name="min" value="{{ $filters->min }}">
    @endif

    <label class="f-field">
        <span class="f-label">Room type</span>
        <span class="f-box"><i class="bx bx-group" aria-hidden="true"></i><select name="type" data-autosubmit>
            <option value="">Any room type</option>
            @foreach (\App\Support\RoomFilters::TYPES as $key => [$label])
                <option value="{{ $key }}" @selected($filters->type === $key)>{{ $label }}</option>
            @endforeach
        </select></span>
    </label>

    <button type="submit" class="f-go"><i class="bx bx-search" aria-hidden="true"></i> Search</button>
</form>
