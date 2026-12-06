@extends('layouts.public', ['css' => 'resources/css/account.css', 'js' => 'resources/js/account.js'])

@section('title', 'Account · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

{{--
    Account: one card with tabs (Profile, Personal details, Documents or Valid ID, Password).
    The tabs are links (?tab=details) so they work without JavaScript; resources/js/account.js switches them in
    place (arrow keys, Home, End) and also reads #details. After a form is sent, the tab of that form opens again:
    from its error bag when it has errors, otherwise from the "account_tab" the controller flashes.
--}}
@php
    $msg = session('msg');
    $isErr = $msg && str_starts_with($msg, 'err:');
    $msg = $isErr ? substr($msg, 4) : $msg;
    $pe = $errors->getBag('profile');
    $pw = $errors->getBag('password');
    $ph = $errors->getBag('photo');
    $pm = $errors->getBag('permit');
    $vi = $errors->getBag('validid');
    $verified = $user->hasVerifiedEmail();
    $isTenant = $user->role === 'tenant';
    $isOwner = $user->isOwner();
    $isAdmin = $user->role === 'admin';
    $rawName = $user->getRawOriginal('name');
    $docErrors = $pm->any() || collect(array_keys(\App\Models\User::OWNER_DOCUMENTS))->contains(fn ($k) => $errors->getBag('doc_' . $k)->any());

    // Missing required items, per tab ("1 missing" on the tab).
    $detailFields = ['name' => $rawName, 'birthday' => $user->birthday, 'contact_number' => $user->contact_number];
    if ($isTenant) {
        $detailFields += ['emergency_contact_name' => $user->emergency_contact_name, 'emergency_contact_relationship' => $user->emergency_contact_relationship, 'emergency_contact_number' => $user->emergency_contact_number];
    }
    $missingDocs = $isOwner ? $user->missingRequiredDocuments() : [];
    $missing = [
        'profile' => $verified ? 0 : 1,
        'details' => collect($detailFields)->filter(fn ($v) => blank($v))->count(),
        'documents' => count($missingDocs),
        'valid-id' => 0,   // a valid ID helps landlords, but it is not required
        'password' => 0,
    ];

    $tabs = ['profile' => ['Profile', 'bx-user-circle'], 'details' => ['Personal details', 'bx-id-card']];
    if ($isOwner) {
        $tabs['documents'] = ['Documents', 'bx-file'];
    } elseif ($isTenant) {
        $tabs['valid-id'] = ['Valid ID', 'bx-credit-card-front'];
    }
    $tabs['password'] = ['Password', 'bx-lock-alt'];
    // Phase A (Data Privacy Act): download my data, ask for the account to be deleted. Not for admins.
    if (! $isAdmin) {
        $tabs['data'] = ['Your data', 'bx-shield-quarter'];
    }
    $deletion = $isAdmin ? null : \App\Models\AccountDeletionRequest::where('user_id', $user->user_id)->latest('id')->first();

    // Which tab is open: the one whose form has errors, the one just sent, the one asked for, or Profile.
    $errTab = match (true) {
        $pe->any() => 'details',
        $ph->any() => 'profile',
        $vi->any() => 'valid-id',
        $docErrors => 'documents',
        $pw->any() => 'password',
        default => null,
    };
    $asked = request()->query('tab');
    $tab = collect([$errTab, session('account_tab'), is_string($asked) ? $asked : null])->first(fn ($t) => $t && isset($tabs[$t])) ?? 'profile';

    $fe = fn ($bag, $field) => $bag->has($field) ? ' aria-invalid="true" aria-describedby="err-' . $field . '"' : '';
    $lock = fn (string $what) => '<div class="locked"><i class="bx bx-lock" aria-hidden="true"></i><p>Verify your email to ' . e($what) . '. The link is on the Profile tab.</p></div>';
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main'])

<main id="main" class="wrap acc" tabindex="-1">
    <div class="page-head acc-head">
        <div>
            <h1>Account</h1>
            <p class="summary">{{ $user->name }} · {{ ucfirst($user->role) }}</p>
        </div>
    </div>

    @if ($msg)
        <div class="flash {{ $isErr ? 'err' : '' }}" role="{{ $isErr ? 'alert' : 'status' }}" data-flash>
            <i class="bx {{ $isErr ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i>
            <p>{{ $msg }}</p>
            <button type="button" class="flash-x" data-flash-close aria-label="Dismiss message"><i class="bx bx-x" aria-hidden="true"></i></button>
        </div>
    @endif
    @if (session('status'))
        <div class="flash" role="status"><i class="bx bx-check-circle" aria-hidden="true"></i><p>{{ session('status') }}</p></div>
    @endif
    @if ($verified && ! $user->hasCompleteProfile())
        <div class="flash warn" role="status">
            <i class="bx bx-info-circle" aria-hidden="true"></i>
            <p>Please complete your details{{ $isTenant ? ' before applying for a room' : '' }}. <a href="{{ route('account', ['tab' => 'details']) }}" data-tab-link="details">Open Personal details</a></p>
        </div>
    @endif

    <div class="tabs-card" data-tabs>
        <div class="st-tabs" role="tablist" aria-label="Account sections" style="--tabs:{{ count($tabs) }}">
            @foreach ($tabs as $key => [$label, $icon])
                @php $on = $key === $tab; $n = $missing[$key] ?? 0; @endphp
                <a class="st-tab" role="tab" id="tab-{{ $key }}" href="{{ route('account', ['tab' => $key]) }}" data-tab="{{ $key }}"
                   aria-controls="panel-{{ $key }}" aria-selected="{{ $on ? 'true' : 'false' }}" tabindex="{{ $on ? '0' : '-1' }}">
                    <i class="bx {{ $icon }}" aria-hidden="true"></i><span class="st-label">{{ $label }}</span>
                    @if ($n)<small class="tab-miss"><span>{{ $key === 'profile' ? 'Not verified' : $n . ' missing' }}</span></small>@endif
                </a>
            @endforeach
        </div>

        {{-- ── Profile: picture, name, email ── --}}
        <section class="tab-body" role="tabpanel" id="panel-profile" aria-labelledby="tab-profile" tabindex="0" @if ($tab !== 'profile') hidden @endif>
            <h2 class="sr">Profile</h2>
            <div class="who">
                @include('partials.avatar', ['u' => $user, 'size' => 72])
                <div>
                    <b class="who-name">{{ $user->name }}</b>
                    <p class="who-sub">{{ ucfirst($user->role) }}@if ($user->created_at) · member since {{ $user->created_at->format('M j, Y') }}@endif</p>
                    @if ($verified)
                        <div class="who-acts">
                            <form method="POST" action="{{ route('account.photo') }}" enctype="multipart/form-data" class="file-form" data-file-form>
                                @csrf
                                <label class="btn btn-line file-btn">
                                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required class="file-in"{!! $fe($ph, 'photo') !!}>
                                    <i class="bx bx-camera" aria-hidden="true"></i>{{ $user->profile_photo ? 'Change picture' : 'Upload picture' }}
                                </label>
                                <span class="file-name" data-file-name aria-live="polite"></span>
                                <button type="submit" class="btn btn-dark" data-file-save>Save picture</button>
                            </form>
                            @if ($user->profile_photo)
                                <form method="POST" action="{{ route('account.photo.remove') }}">
                                    @csrf
                                    <button type="submit" class="btn-quiet">Remove picture</button>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
            @if ($ph->has('photo'))<p class="f-err" id="err-photo">{{ $ph->first('photo') }}</p>@endif
            @if ($verified)
                <p class="hint">
                    {{ $isTenant ? 'A clear photo of your face, so your landlord can recognize you.' : ($isAdmin ? 'A clear photo of your face, so people can recognize you.' : 'A clear photo of your face, so your tenants and the RSYNC team can recognize you.') }}
                    JPG, PNG or WEBP, up to 5 MB.
                </p>
            @endif

            <dl class="kv">
                <dt>Email</dt>
                <dd>
                    <span class="kv-mail">{{ $user->email }}</span>
                    @if ($verified)
                        <span class="pill ok"><i class="bx bx-check-circle" aria-hidden="true"></i>Verified</span>
                        <span class="kv-note">Verified on {{ $user->email_verified_at->format('M j, Y') }}. Your email is your account ID, so it can't be changed.</span>
                    @else
                        <span class="pill warn"><i class="bx bx-error-circle" aria-hidden="true"></i>Not verified</span>
                        <span class="kv-note warn-note">We sent a link to this address. Open it to verify your email. After that you can fill in your details, apply for rooms and send requests.</span>
                        <span class="kv-note">No email? Check your Spam folder, or send a new link. Your email is your account ID, so it can't be changed.</span>
                        <form method="POST" action="{{ route('verification.send') }}" class="kv-form">
                            @csrf
                            <button type="submit" class="btn btn-amber"><i class="bx bx-send" aria-hidden="true"></i>Resend verification link</button>
                        </form>
                    @endif
                </dd>
            </dl>
        </section>

        {{-- ── Personal details (+ emergency contact and social media for tenants) ── --}}
        <section class="tab-body" role="tabpanel" id="panel-details" aria-labelledby="tab-details" tabindex="0" @if ($tab !== 'details') hidden @endif>
            <h2>Personal details</h2>
            @if (! $verified)
                {!! $lock('fill in your name, birthday and contact number' . ($isTenant ? ', and your emergency contact' : '')) !!}
            @else
            <form method="POST" action="{{ route('account.profile') }}" novalidate>
                @csrf
                <div class="field">
                    <label for="name">Full name</label>
                    <input type="text" id="name" name="name" minlength="2" maxlength="100" required autocomplete="name" placeholder="For example: Juan Dela Cruz" value="{{ old('name', $rawName) }}"{!! $fe($pe, 'name') !!}>
                    @if ($pe->has('name'))<p class="f-err" id="err-name">{{ $pe->first('name') }}</p>@endif
                </div>
                <div class="row2">
                    <div class="field">
                        <label for="birthday">Birthday</label>
                        <input type="date" id="birthday" name="birthday" required max="{{ now()->subDay()->toDateString() }}" autocomplete="bday" value="{{ old('birthday', $user->birthday?->toDateString()) }}"{!! $fe($pe, 'birthday') !!}>
                        @if ($pe->has('birthday'))<p class="f-err" id="err-birthday">{{ $pe->first('birthday') }}</p>@endif
                        @if ($user->birthday)<p class="hint">Age: {{ $user->ageYears() }}</p>@endif
                    </div>
                    <div class="field">
                        <label for="contact_number">Contact number</label>
                        <input type="tel" id="contact_number" name="contact_number" required autocomplete="tel" placeholder="09171234567" value="{{ old('contact_number', $user->contact_number) }}"{!! $fe($pe, 'contact_number') !!}>
                        @if ($pe->has('contact_number'))<p class="f-err" id="err-contact_number">{{ $pe->first('contact_number') }}</p>@endif
                    </div>
                </div>

                @if ($isTenant)
                <h3 class="subhead">Emergency contact <span>(parent or guardian)</span></h3>
                <div class="row2">
                    <div class="field">
                        <label for="emergency_contact_name">Name</label>
                        <input type="text" id="emergency_contact_name" name="emergency_contact_name" minlength="2" maxlength="100" required value="{{ old('emergency_contact_name', $user->emergency_contact_name) }}"{!! $fe($pe, 'emergency_contact_name') !!}>
                        @if ($pe->has('emergency_contact_name'))<p class="f-err" id="err-emergency_contact_name">{{ $pe->first('emergency_contact_name') }}</p>@endif
                    </div>
                    <div class="field">
                        <label for="emergency_contact_relationship">Relationship</label>
                        @php $rel = old('emergency_contact_relationship', $user->emergency_contact_relationship); @endphp
                        <select id="emergency_contact_relationship" name="emergency_contact_relationship" required{!! $fe($pe, 'emergency_contact_relationship') !!}>
                            <option value="" disabled {{ $rel ? '' : 'selected' }}>Choose…</option>
                            @foreach (\App\Models\User::RELATIONSHIPS as $r)
                                <option value="{{ $r }}" {{ $rel === $r ? 'selected' : '' }}>{{ $r }}</option>
                            @endforeach
                        </select>
                        @if ($pe->has('emergency_contact_relationship'))<p class="f-err" id="err-emergency_contact_relationship">{{ $pe->first('emergency_contact_relationship') }}</p>@endif
                    </div>
                </div>
                <div class="field">
                    <label for="emergency_contact_number">Emergency contact number</label>
                    <input type="tel" id="emergency_contact_number" name="emergency_contact_number" required placeholder="09181234567" value="{{ old('emergency_contact_number', $user->emergency_contact_number) }}"{!! $fe($pe, 'emergency_contact_number') !!}>
                    @if ($pe->has('emergency_contact_number'))<p class="f-err" id="err-emergency_contact_number">{{ $pe->first('emergency_contact_number') }}</p>@endif
                </div>
                <div class="field">
                    <label for="social_media_url">Social media link <span class="opt">(optional, for example your Facebook profile)</span></label>
                    <input type="url" id="social_media_url" name="social_media_url" maxlength="255" placeholder="https://facebook.com/your.name" value="{{ old('social_media_url', $user->social_media_url) }}"{!! $fe($pe, 'social_media_url') !!}>
                    @if ($pe->has('social_media_url'))<p class="f-err" id="err-social_media_url">{{ $pe->first('social_media_url') }}</p>@endif
                </div>
                @endif

                <div class="form-foot">
                    <button type="submit" class="btn btn-dark">Save details</button>
                </div>
            </form>
            @endif
        </section>

        @if ($isOwner)
        {{-- ── Verification documents (landlords and sublessors). The business permit is the first one. ── --}}
        @php $permit = $user->permitStatus(); @endphp
        <section class="tab-body" role="tabpanel" id="panel-documents" aria-labelledby="tab-documents" tabindex="0" @if ($tab !== 'documents') hidden @endif>
            <h2>Verification documents</h2>
            @if (! $verified)
                {!! $lock('upload your business permit and other documents') !!}
            @else
            @php
                [$boxClass, $boxIcon, $boxTitle, $boxText] = match ($permit) {
                    'approved' => ['ok', 'bx-check-circle', 'Approved.', 'Your documents were checked and approved.'],
                    'pending' => ['warn', 'bx-time-five', 'Waiting for review.', 'The RSYNC team checks your permits to confirm you can rent out rooms.'],
                    'rejected' => ['bad', 'bx-x-circle', 'Not accepted.', 'Your documents could not be accepted. Please upload clearer or updated copies.'],
                    default => ['warn', 'bx-error-circle', 'Not uploaded.', 'Upload clear photos or PDFs of the permits of your boarding house. The RSYNC team checks them to confirm that you can legally rent out rooms. Start with your business permit.'],
                };
            @endphp
            <div class="status-box {{ $boxClass }}">
                <i class="bx {{ $boxIcon }}" aria-hidden="true"></i>
                <p><b>{{ $boxTitle }}</b> {{ $boxText }}@if ($missingDocs) Still needed: {{ implode(', ', $missingDocs) }}.@endif</p>
            </div>

            @if ($user->canListRooms())
            <p class="status-box warn" id="reupload-warning"><i class="bx bx-error" aria-hidden="true"></i><span><b>Before you upload a new file:</b> your approval goes back to "Waiting for review", and tenants cannot see or apply to your rooms until an admin checks the new file.</span></p>
            @endif

            <ul class="docs">
            @foreach (\App\Models\User::OWNER_DOCUMENTS as $key => $doc)
                @php
                    $file = $user->{$key};
                    $bag = $key === 'business_permit' && $pm->any() ? $pm : $errors->getBag('doc_' . $key);
                    $docErr = collect(['document', 'permit'])->map(fn ($f) => $bag->first($f))->filter()->first();
                    $at = $user->{$key . '_uploaded_at'};
                @endphp
                <li id="doc-{{ $key }}">
                    <div>
                        <p class="doc-n">{{ $doc['label'] }} <span class="dtag">{{ $doc['required'] ? 'Required' : 'Optional' }}</span></p>
                        <p class="doc-s">Issued by: {{ $doc['issuer'] }}</p>
                        @if ($file)
                            <p class="doc-st ok"><i class="bx bx-check-circle" aria-hidden="true"></i>Uploaded{{ $at ? ' ' . $at->format('M j, Y') : '' }}</p>
                        @else
                            <p class="doc-st {{ $doc['required'] ? 'no' : 'off' }}"><i class="bx bx-error-circle" aria-hidden="true"></i>Not uploaded</p>
                        @endif
                    </div>
                    <div class="doc-do">
                        @if ($file)
                            <a class="btn btn-line btn-sm" href="{{ route('account.documents.show', [$user->user_id, $key]) }}" target="_blank" rel="noopener"><i class="bx bx-show" aria-hidden="true"></i>View<span class="sr"> {{ $doc['label'] }} (opens in a new tab)</span></a>
                        @endif
                        <form method="POST" action="{{ route('account.documents.upload', $key) }}" enctype="multipart/form-data" class="file-form" data-file-form>
                            @csrf
                            <label class="btn btn-sm {{ $file || ! $doc['required'] ? 'btn-line' : 'btn-dark' }} file-btn">
                                <input type="file" name="document" accept="image/jpeg,image/png,image/webp,application/pdf" required class="file-in" aria-label="{{ $doc['label'] }}"@if ($docErr) aria-invalid="true" aria-describedby="err-doc-{{ $key }}"@endif>
                                @unless ($file)<i class="bx bx-upload" aria-hidden="true"></i>@endunless{{ $file ? 'Upload new copy' : 'Upload' }}
                            </label>
                            <span class="file-name" data-file-name aria-live="polite"></span>
                            <button type="submit" class="btn btn-dark btn-sm" data-file-save>Save<span class="sr"> {{ $doc['label'] }}</span></button>
                        </form>
                    </div>
                    @if ($docErr)<p class="f-err doc-err" id="err-doc-{{ $key }}">{{ $docErr }}</p>@endif
                </li>
            @endforeach
            </ul>
            <p class="hint">JPG, PNG, WEBP or PDF, up to 5 MB each. Only you and the RSYNC admins can see these files. Uploading a new file sends your account for review again, and your rooms are hidden from tenants until it is approved.</p>
            @endif
        </section>
        @endif

        @if ($isTenant)
        {{-- ── Valid ID (tenants) ── --}}
        <section class="tab-body" role="tabpanel" id="panel-valid-id" aria-labelledby="tab-valid-id" tabindex="0" @if ($tab !== 'valid-id') hidden @endif>
            <h2>Valid ID</h2>
            @if (! $verified)
                {!! $lock('upload your valid ID') !!}
            @else
            <p class="lead2">Upload a clear photo or PDF of a government or school ID. Your landlord uses it to confirm who you are.</p>
            <ul class="docs">
                <li>
                    <div>
                        <p class="doc-n">Government or school ID</p>
                        @if ($user->valid_id)
                            <p class="doc-st ok"><i class="bx bx-check-circle" aria-hidden="true"></i>Uploaded{{ $user->valid_id_uploaded_at ? ' ' . $user->valid_id_uploaded_at->format('M j, Y') : '' }}</p>
                        @else
                            <p class="doc-st off"><i class="bx bx-error-circle" aria-hidden="true"></i>Not uploaded</p>
                        @endif
                    </div>
                    <div class="doc-do">
                        @if ($user->valid_id)
                            <a class="btn btn-line btn-sm" href="{{ route('account.valid-id.show', $user->user_id) }}" target="_blank" rel="noopener"><i class="bx bx-show" aria-hidden="true"></i>View uploaded ID<span class="sr"> (opens in a new tab)</span></a>
                        @endif
                        <form method="POST" action="{{ route('account.valid-id') }}" enctype="multipart/form-data" class="file-form" data-file-form>
                            @csrf
                            <label class="btn btn-sm {{ $user->valid_id ? 'btn-line' : 'btn-dark' }} file-btn">
                                <input type="file" name="valid_id" accept="image/jpeg,image/png,image/webp,application/pdf" required class="file-in" aria-label="Valid ID"{!! $fe($vi, 'valid_id') !!}>
                                @unless ($user->valid_id)<i class="bx bx-upload" aria-hidden="true"></i>@endunless{{ $user->valid_id ? 'Upload new copy' : 'Upload ID' }}
                            </label>
                            <span class="file-name" data-file-name aria-live="polite"></span>
                            <button type="submit" class="btn btn-dark btn-sm" data-file-save>Save<span class="sr"> valid ID</span></button>
                        </form>
                    </div>
                    @if ($vi->has('valid_id'))<p class="f-err doc-err" id="err-valid_id">{{ $vi->first('valid_id') }}</p>@endif
                </li>
            </ul>
            <p class="hint">JPG, PNG, WEBP or PDF, up to 5 MB. Only you and your landlord (or a landlord you applied to) can see this file. RSYNC admins cannot.</p>
            @endif
        </section>
        @endif

        {{-- ── Password ── --}}
        <section class="tab-body" role="tabpanel" id="panel-password" aria-labelledby="tab-password" tabindex="0" @if ($tab !== 'password') hidden @endif>
            <h2>Change password</h2>
            <form method="POST" action="{{ route('account.password') }}" novalidate>
                @csrf
                <div class="field">
                    <label for="current_password">Current password</label>
                    <input type="password" id="current_password" name="current_password" required autocomplete="current-password"{!! $fe($pw, 'current_password') !!}>
                    @if ($pw->has('current_password'))<p class="f-err" id="err-current_password">{{ $pw->first('current_password') }}</p>@endif
                </div>
                <div class="row2">
                    <div class="field">
                        <label for="password">New password</label>
                        <input type="password" id="password" name="password" minlength="8" required autocomplete="new-password"{!! $fe($pw, 'password') !!}>
                        @if ($pw->has('password'))<p class="f-err" id="err-password">{{ $pw->first('password') }}</p>@endif
                    </div>
                    <div class="field">
                        <label for="password_confirmation">Confirm new password</label>
                        <input type="password" id="password_confirmation" name="password_confirmation" minlength="8" required autocomplete="new-password">
                    </div>
                </div>
                <p class="hint">{{ \App\Support\PasswordRules::HINT }} Forgot your current password? Log out and use “Forgot password” on the login page.</p>
                <div class="form-foot">
                    <button type="submit" class="btn btn-dark">Change password</button>
                </div>
            </form>
        </section>

        @if (isset($tabs['data']))
        {{-- ── Your data (Data Privacy Act): download, delete ── --}}
        <section class="tab-body" role="tabpanel" id="panel-data" aria-labelledby="tab-data" tabindex="0" @if ($tab !== 'data') hidden @endif>
            <h2>Your data</h2>
            <p class="hint">What we keep about you, why, and for how long is in the <a href="{{ route('privacy') }}">Privacy notice</a>.
                @if ($user->consented_at) You agreed to the Terms and the Privacy notice on {{ $user->consented_at->copy()->setTimezone('Asia/Manila')->format('M j, Y') }}.@endif</p>

            <div class="data-block">
                <h3>Download my data</h3>
                <p>One file (JSON) with your profile, applications, contracts, payments, bills, repair requests, the messages you sent and your reviews.</p>
                <a class="btn btn-line" href="{{ route('account.data') }}"><i class="bx bx-download" aria-hidden="true"></i>Download my data</a>
            </div>

            <div class="data-block" id="delete-account">
                <h3>Delete my account</h3>
                @if ($deletion && $deletion->status === \App\Models\AccountDeletionRequest::PENDING)
                    <p class="data-state" role="status"><i class="bx bx-time-five" aria-hidden="true"></i>You asked on {{ $deletion->requested_at?->copy()->setTimezone('Asia/Manila')->format('M j, Y') }}. An admin will act on it within 15 days.</p>
                    <form method="POST" action="{{ route('account.deletion.cancel') }}">
                        @csrf
                        <button type="submit" class="btn btn-line">Cancel my request</button>
                    </form>
                @else
                    @if ($deletion && $deletion->status === \App\Models\AccountDeletionRequest::REFUSED)
                        <p class="data-state"><i class="bx bx-info-circle" aria-hidden="true"></i>Your last request was not carried out. Reason: {{ $deletion->decision_note }}</p>
                    @endif
                    <p>An admin deletes your name, contact details, birthday, emergency contact, ID, documents and photos, and closes your account.
                        Contracts, payments and bills stay, with your name replaced, because {{ $isOwner ? 'you and your tenants' : 'your landlord' }} must keep them for a time (see the Privacy notice).
                        If you still have a running contract, it has to end first.</p>
                    <form method="POST" action="{{ route('account.deletion') }}" class="data-form">
                        @csrf
                        <div class="field">
                            <label for="del_reason">Why are you leaving? (optional)</label>
                            <textarea id="del_reason" name="reason" rows="2" maxlength="500"></textarea>
                        </div>
                        <label class="data-check"><input type="checkbox" name="confirm" value="1" required> I want my RSYNC account deleted.</label>
                        <button type="submit" class="btn btn-danger">Request account deletion</button>
                    </form>
                @endif
            </div>
        </section>
        @endif
    </div>
</main>
<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    @include('partials.legal-links')
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>
@endsection
