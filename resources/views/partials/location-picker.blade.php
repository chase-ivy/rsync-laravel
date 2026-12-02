{{--
    Pin picker used in the Add room and Edit room windows. resources/js/maps.js (createPicker) fills it in.
    $prefix = "add" or "edit" (keeps the ids unique).
--}}
<div class="field loc-picker" data-picker>
    <span class="flabel" id="{{ $prefix }}_pin_label">Pin on the map <span class="opt">(optional)</span></span>
    <p class="hint">Search a place or click the map to drop a pin. Rooms with a pin show on the map tenants search.</p>
    <label class="sublabel" for="{{ $prefix }}_pin_q">Search a place</label>
    <div class="pick-search">
        <input type="text" id="{{ $prefix }}_pin_q" class="input pick-q" placeholder="e.g. Session Road, Baguio" autocomplete="off">
        <button type="button" class="btn btn-line pick-go">Search</button>
    </div>
    <div class="pick-map" aria-labelledby="{{ $prefix }}_pin_label"></div>
    <input type="hidden" name="latitude" class="pick-lat">
    <input type="hidden" name="longitude" class="pick-lng">
    <div class="pick-foot">
        <span class="pick-hint" aria-live="polite">No pin set. This room won't appear on the map.</span>
        <span class="pick-actions">
            <button type="button" class="btn btn-line pick-locate"><i class="bx bx-current-location" aria-hidden="true"></i>Use my location</button>
            <button type="button" class="btn btn-line pick-clear">Remove pin</button>
        </span>
    </div>
</div>
