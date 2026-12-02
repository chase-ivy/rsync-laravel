{{--
    The Apply window (room lists, map pop-ups and the room page). Only for logged-in tenants; resources/js/apply.js
    opens it and fills in the room. Styles: resources/css/apply-dialog.css (imported by the page stylesheets).

    It shows the tenant's REAL details that the landlord of this room will see (informed consent), with a link
    to change them. If the email is not verified yet, or name / birthday / contact number are missing,
    the window explains that instead of showing the form (the server checks the same rules again).
--}}
@php
    /** @var \App\Models\User $me */
    $me = auth()->user();
    $verified = $me->hasVerifiedEmail();
    $complete = $me->hasCompleteProfile();
    $age = $me->ageYears();
    $facebook = preg_match('~^https?://~i', (string) $me->social_media_url) ? $me->social_media_url : null;
    $today = now();
    $stays = \App\Models\RoomApplication::STAY_LENGTHS;
    $prefs = \App\Models\RoomApplication::CONTACT_PREFS;
    if (! $facebook) {
        unset($prefs['messenger']);   // Messenger needs a Facebook link the landlord can open
    }
    $prefIcons = ['call' => 'bx-phone', 'text' => 'bx-message-rounded', 'email' => 'bx-envelope', 'messenger' => 'bxl-messenger'];
@endphp
<dialog class="ad" id="applyDialog" aria-labelledby="ad-title" data-apply-dialog
        data-ready="{{ $verified && $complete ? '1' : '0' }}">
    <div class="ad-h">
        <h2 id="ad-title" data-ad-title>Apply for this room</h2>
        <button type="button" class="ad-btn ad-line" data-ad-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
    </div>

    @if (! $verified)
        <div class="ad-b ad-msg">
            <p><strong>Please verify your email first.</strong> We sent you a link when you signed up. Open it, then come back and press Apply again.</p>
        </div>
        <div class="ad-f">
            <button type="button" class="ad-btn ad-line" data-ad-close>Close</button>
            <a class="ad-btn ad-dark" href="{{ route('verification.notice') }}">Verify my email</a>
        </div>
    @elseif (! $complete)
        <div class="ad-b ad-msg">
            <p><strong>Please complete your details first.</strong> Before you apply, add your name, birthday and contact number on your Account page. The landlord needs them to contact you.</p>
        </div>
        <div class="ad-f">
            <button type="button" class="ad-btn ad-line" data-ad-close>Close</button>
            <a class="ad-btn ad-dark" href="{{ route('account') }}">Go to my Account page</a>
        </div>
    @else
    <form class="ad-form" data-ad-form novalidate>
        <input type="hidden" name="room_id" data-ad-room>
        <div class="ad-b" data-ad-body>
            <p class="ad-err" role="alert" data-ad-err hidden></p>

            <div class="ad-row">
                <div class="ad-field">
                    <label for="ad_move">When do you want to move in?</label>
                    <input class="ad-input" type="date" id="ad_move" name="move_in_date" required
                           min="{{ $today->toDateString() }}" max="{{ $today->copy()->addYear()->toDateString() }}"
                           aria-describedby="ad_move_err" data-msg-missing="Please choose your move-in date.">
                    <p class="ad-ferr" id="ad_move_err" hidden></p>
                </div>
                <div class="ad-field">
                    <label for="ad_stay">How long will you stay?</label>
                    <select class="ad-input" id="ad_stay" name="stay_length" required aria-describedby="ad_stay_err" data-msg-missing="Please choose how long you will stay.">
                        <option value="">Choose</option>
                        @foreach ($stays as $value => $words)
                            <option value="{{ $value }}">{{ $words }}</option>
                        @endforeach
                    </select>
                    <p class="ad-ferr" id="ad_stay_err" hidden></p>
                </div>
            </div>

            <div class="ad-row ad-row-people">
                <div class="ad-field">
                    <label for="ad_people">People, including you</label>
                    <div class="ad-stepper">
                        <button type="button" data-ad-step="-1" aria-label="One person fewer"><i class="bx bx-minus" aria-hidden="true"></i></button>
                        <input type="number" id="ad_people" name="people_count" value="1" min="1" max="{{ \App\Models\RoomApplication::MAX_PEOPLE }}" step="1" inputmode="numeric" required aria-describedby="ad_people_err">
                        <button type="button" data-ad-step="1" aria-label="One person more"><i class="bx bx-plus" aria-hidden="true"></i></button>
                    </div>
                    <p class="ad-ferr" id="ad_people_err" hidden></p>
                </div>
                <fieldset class="ad-field" aria-describedby="ad_pref_err">
                    <legend>Best way to reach you</legend>
                    <div class="ad-pills">
                        @foreach ($prefs as $value => $words)
                            <label class="ad-pill"><input type="radio" name="contact_pref" value="{{ $value }}"><i class="bx {{ $prefIcons[$value] }}" aria-hidden="true"></i>{{ $words }}</label>
                        @endforeach
                    </div>
                    <p class="ad-ferr" id="ad_pref_err" hidden></p>
                </fieldset>
            </div>

            <fieldset class="ad-field" aria-describedby="ad_view_hint ad_view_err">
                <legend>When can you come to see the room? <span class="ad-opt">(optional)</span></legend>
                <div class="ad-row ad-row-tight">
                    <div>
                        <label class="ad-sub" for="ad_vdate">Day</label>
                        <input class="ad-input" type="date" id="ad_vdate" name="viewing_date"
                               min="{{ $today->toDateString() }}" max="{{ $today->copy()->addDays(\App\Models\RoomApplication::VIEWING_DAYS_AHEAD)->toDateString() }}">
                    </div>
                    <div>
                        <label class="ad-sub" for="ad_vtime">Time</label>
                        <select class="ad-input" id="ad_vtime" name="viewing_time">
                            <option value="">Choose a time</option>
                            @foreach (\App\Support\ViewingTime::slots() as $value => $words)
                                <option value="{{ $value }}">{{ $words }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <p class="ad-hint" id="ad_view_hint">The landlord confirms it or picks another time. You get an email either way.</p>
                <p class="ad-ferr" id="ad_view_err" hidden></p>
            </fieldset>

            <div class="ad-field">
                <label for="ad_note">Note to the landlord <span class="ad-opt">(optional)</span></label>
                <textarea class="ad-input" id="ad_note" name="note" rows="3" maxlength="{{ \App\Models\RoomApplication::NOTE_MAX }}" aria-describedby="ad_note_hint ad_note_err"></textarea>
                <p class="ad-hint ad-hint-row" id="ad_note_hint"><span>For example: school or work, and anything the landlord should know. Don't write ID numbers here.</span><span class="ad-count" data-ad-count aria-hidden="true">0 / {{ \App\Models\RoomApplication::NOTE_MAX }}</span></p>
                <p class="ad-ferr" id="ad_note_err" hidden></p>
            </div>

            <div class="ad-consent">
                <i class="bx bx-lock-alt" aria-hidden="true"></i>
                <div>
                    <p><strong>Shared with the landlord of this room only:</strong></p>
                    <ul>
                        <li>Name: {{ $me->name }}</li>
                        @if ($age !== null)<li>Age: {{ $age }}</li>@endif
                        <li>Phone: {{ $me->contact_number }}</li>
                        <li>Email: {{ $me->email }}</li>
                        @if ($facebook)<li>Facebook: <span class="ad-break">{{ $facebook }}</span></li>@endif
                        @if ($me->photoUrl())<li>Your profile photo</li>@endif
                        @if ($me->valid_id)<li>Your valid ID (the landlord can open it)</li>@endif
                        <li>Your answers above</li>
                    </ul>
                    <p>They are hidden again if the landlord rejects your application or you cancel it. <a href="{{ route('account') }}">Change your details</a></p>
                </div>
            </div>
        </div>

        <div class="ad-b ad-done" data-ad-done hidden tabindex="-1" aria-labelledby="ad-done-title">
            <i class="bx bx-check-circle" aria-hidden="true"></i>
            <h3 id="ad-done-title">Application sent</h3>
            <p data-ad-done-text>The landlord can now see your details and will contact you. We will email you when they answer.</p>
            <p class="ad-hint" data-ad-going>Opening your applications…</p>
        </div>

        <div class="ad-f" data-ad-foot>
            <button type="button" class="ad-btn ad-line" data-ad-close>Cancel</button>
            <button type="submit" class="ad-btn ad-dark" data-ad-send>Send application</button>
        </div>
        <div class="ad-f" data-ad-done-foot hidden>
            <a class="ad-btn ad-dark" data-ad-go href="{{ route('tenant.dashboard') }}#applications">Go to my applications</a>
        </div>
    </form>
    @endif
</dialog>
