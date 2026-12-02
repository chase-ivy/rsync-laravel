{{--
    "Pick another time" for a room viewing (landlord). Opened by data-v-pick buttons; resources/js/applicant-actions.js
    sends it to landlord.applications.viewing.propose. $slots = App\Support\ViewingTime::slots().
--}}
<dialog class="dlg small" id="viewingDialog" aria-labelledby="viewing-title" aria-describedby="viewing-who">
    <form method="dialog" id="viewingForm" novalidate>
        <div class="dlg-h"><div class="dlg-t">
            <h2 id="viewing-title">Pick another time</h2>
            <button type="button" class="btn btn-line" data-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
        </div></div>
        <div class="dlg-b">
            <input type="hidden" id="vw_app">
            <p class="lead" id="viewing-who"></p>
            <p class="form-err" role="alert" id="vw_err" hidden></p>
            <div class="row2">
                <div class="field">
                    <label for="vw_date">Day</label>
                    <input class="input" type="date" id="vw_date" required min="{{ now()->toDateString() }}" max="{{ now()->addDays(\App\Models\RoomApplication::VIEWING_DAYS_AHEAD)->toDateString() }}">
                </div>
                <div class="field">
                    <label for="vw_time">Time</label>
                    <select class="input" id="vw_time" required>
                        <option value="">Choose a time</option>
                        @foreach ($slots as $value => $words)
                            <option value="{{ $value }}">{{ $words }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="hint">They get an email and a notice, and can confirm this time or ask for another one.</p>
        </div>
        <div class="dlg-f">
            <button type="button" class="btn btn-line" data-close>Cancel</button>
            <button type="submit" class="btn btn-dark" id="vw_go">Send new time</button>
        </div>
    </form>
</dialog>
