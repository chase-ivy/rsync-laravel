@extends('layouts.public', ['css' => 'resources/css/landlord-dashboard.css', 'js' => 'resources/js/landlord-dashboard.js'])

@section('title', 'My rooms · RSYNC')

@push('head')
@include('partials.leaflet')
@vite('resources/css/chat.css')
@endpush

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

{{-- Addresses the page script talks to (the old page posted everything to itself). --}}
@section('body_attrs')
data-images-url="{{ \App\Support\RoomPhotos::baseUrl() }}"
data-url-delete-room="{{ route('landlord.rooms.delete') }}"
data-url-room-images="{{ route('landlord.rooms.images') }}"
data-url-delete-image="{{ route('landlord.rooms.images.delete') }}"
data-url-assign="{{ route('landlord.tenants.assign') }}"
data-url-remove="{{ route('landlord.tenants.remove') }}"
data-url-room-tenants="{{ route('landlord.rooms.tenants') }}"
data-url-applicants="{{ route('landlord.rooms.applicants') }}"
data-url-verify="{{ route('landlord.applications.verify') }}"
data-url-reject="{{ route('landlord.applications.reject') }}"
data-url-viewing-confirm="{{ route('landlord.applications.viewing.confirm') }}"
data-url-viewing-propose="{{ route('landlord.applications.viewing.propose') }}"
@endsection

@php
    // Header summary: rooms, free spaces (beds not taken yet) and applicants waiting for an answer.
    $freeSpaces = $rooms->sum(fn ($r) => max(0, max(1, (int) ($r->max_occupants ?? 1)) - (int) $r->current_occupants));
    $waitingTotal = (int) $rooms->sum('waiting_count');
    $unreadTotal = array_sum($unreadByRoom ?? []);   // new messages from applicants (open applications)
    $plural = fn (int $n, string $one, string $many) => $n . ' ' . ($n === 1 ? $one : $many);

    // "Oct 17 – Nov 17, 2026", or with both years when they differ.
    $dates = function ($start, $end) {
        if (! $start || ! $end) {
            return trim(($start?->format('M j, Y') ?? '') . ' – ' . ($end?->format('M j, Y') ?? ''), ' –');
        }

        return ($start->year === $end->year ? $start->format('M j') : $start->format('M j, Y')) . ' – ' . $end->format('M j, Y');
    };

    // One line for the flash messages: "Room added successfully. 2 photos saved."
    $photoNote = null;
    if ($uploadStatus && preg_match('/^(\d+) (?:new )?image\(s\)/', $uploadStatus, $m)) {
        $photoNote = $plural((int) $m[1], 'photo', 'photos') . ' saved.';
    } elseif ($uploadStatus) {
        $photoNote = $uploadStatus;
    }
    $flash = trim(($msg ?? '') . ' ' . ($photoNote ?? ''));

    // Sent back by the server: reopen the window with the typed values (old input) on the step with the problem.
    $roomForm = session('room_form');
    $addOld = $roomForm === 'add';
    $roomError = (array) session('room_error', []);   // ['field' => 'address', 'message' => '...']
    $errField = $roomError['field'] ?? null;
    $errMessage = $roomError['message'] ?? null;
    $errStep = match (true) {
        $errField === null => 1,
        str_starts_with($errField, 'images') => 2,
        in_array(strtok($errField, '.'), ['amenities', 'utilities', 'latitude', 'longitude', 'description'], true) => 3,
        default => 1,
    };
    $fieldErr = fn (string $field) => $errField !== null && ($errField === $field || str_starts_with($errField, $field . '.')) ? $errMessage : null;
@endphp

@section('content')
@include('partials.public-nav', ['skipTo' => 'main', 'skipLabel' => 'Skip to my rooms'])
@include('partials.verify-banner')

<main id="main" class="wrap" tabindex="-1">
    <div class="page-head">
        <div>
            <h1>My rooms</h1>
            <p class="summary"><strong>{{ $plural($rooms->count(), 'room', 'rooms') }}</strong> · {{ $plural($freeSpaces, 'free space', 'free spaces') }} · {{ $plural($waitingTotal, 'applicant', 'applicants') }} waiting @if ($unreadTotal) · <a class="summary-link" href="{{ route('landlord.applicants') }}">{{ $plural($unreadTotal, 'new message', 'new messages') }}</a>@endif · <a class="rating-link" href="{{ route('landlord.reviews') }}">{{ $ratings['avg'] === null ? 'No ratings yet' : 'Rated ' . number_format($ratings['avg'], 1) . ' out of 5 (' . $ratings['count'] . ')' }}</a></p>
        </div>
        <button type="button" class="btn btn-amber" data-open-add><i class="bx bx-plus" aria-hidden="true"></i>Add room</button>
    </div>

    @if ($flash !== '')
        <div class="flash {{ $isErr ? 'err' : '' }}" role="{{ $isErr ? 'alert' : 'status' }}" data-flash>
            <i class="bx {{ $isErr ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i>
            <p>{{ $flash }}</p>
            <button type="button" class="flash-x" data-flash-close aria-label="Dismiss message"><i class="bx bx-x" aria-hidden="true"></i></button>
        </div>
    @endif

    @unless (auth()->user()->canListRooms())
        {{-- Phase A: rooms are public only after an admin approves the landlord's documents (and not while suspended). --}}
        <div class="flash warn" role="status">
            <i class="bx bx-info-circle" aria-hidden="true"></i>
            <p><b>Your rooms are hidden from tenants until an admin approves your documents.</b>
                Upload your business permit, fire safety certificate and sanitary permit on <a href="{{ route('account', ['tab' => 'documents']) }}">Account, Documents</a>. An admin checks them.</p>
        </div>
    @endunless

    @if ($rooms->isEmpty())
        <div class="empty">
            <h2>No rooms yet</h2>
            <p>Add your first room with its rent and photos. Tenants can find it and apply once an admin approves your documents.</p>
            <button type="button" class="btn btn-dark" data-open-add><i class="bx bx-plus" aria-hidden="true"></i>Add room</button>
        </div>
    @endif

    <div class="grid">
    @foreach ($rooms as $row)
        @php
            $max = max(1, (int) ($row->max_occupants ?? 1));
            $cur = (int) $row->current_occupants;
            $pct = min(100, (int) round($cur / $max * 100));
            $full = $cur >= $max;
            // Status word: the database keeps Available / Occupied (Occupied = someone lives here). The card says
            // whether a space is still free, the same rule the public room list uses.
            $statusWord = $full ? 'Full' : 'Available';
            $rTen = $tenantMap[$row->room_id] ?? collect();
            $cover = $row->images->sortBy('sort_order')->first();
            $waiting = (int) $row->waiting_count;
            $rid = $row->room_id;
            $unreadHere = (int) ($unreadByRoom[$rid] ?? 0);
        @endphp
        <article class="rb" id="room-{{ $rid }}" aria-labelledby="room-{{ $rid }}-name">
            <div class="rb-top">
                @if ($cover)
                    <img src="{{ \App\Support\RoomPhotos::url($cover->filename) }}" alt="" loading="lazy" decoding="async" width="120" height="84" data-broken-text="No photo" data-broken-class="rb-nophoto">
                @else
                    <span class="rb-nophoto">No photo</span>
                @endif
                <div class="rb-id">
                    <h2 id="room-{{ $rid }}-name">{{ $row->room_name }}</h2>
                    @if ($row->address)
                        <p class="addr"><i class="bx bx-map" aria-hidden="true"></i><span>{{ $row->address }}</span></p>
                    @else
                        <p class="warn"><i class="bx bx-error-circle" aria-hidden="true"></i><span>No address yet. <button type="button" class="link-btn" data-add-address="{{ $rid }}">Add address<span class="sr"> for {{ $row->room_name }}</span></button></span></p>
                    @endif
                </div>
                <span class="dot {{ $full ? 'oc' : 'av' }}">{{ $statusWord }}</span>
            </div>

            <dl class="rb-grid">
                <div>
                    <dt>Rent</dt>
                    <dd><span class="price">₱{{ number_format((int) $row->price) }} <span>/ {{ $row->isWholeRoomPrice() ? 'room' : 'person' }}</span></span>
                        @if ($row->splitNote())<span class="split">{{ $row->splitNote() }}</span>@endif
                    </dd>
                </div>
                <div>
                    <dt>Tenants</dt>
                    <dd>{{ $cur }} of {{ $max }}<span class="bar {{ $full ? 'full' : '' }}" aria-hidden="true"><i style="width:{{ $pct }}%"></i></span></dd>
                </div>
                <div>
                    <dt>Applicants</dt>
                    <dd>
                        @if ($waiting > 0)
                            <button type="button" class="apps-link" data-applicants="{{ $rid }}" data-room-name="{{ $row->room_name }}"><span class="count">{{ $waiting }}</span> waiting<span class="sr"> for {{ $row->room_name }}</span></button>
                        @else
                            <span class="none">None</span>
                        @endif
                    </dd>
                </div>
            </dl>

            @if ($rTen->isNotEmpty())
                <div class="rb-ten">
                    <h3>Living here</h3>
                    <ul>
                    @foreach ($rTen as $t)
                        <li class="trow">
                            <div><strong>{{ $t->user?->name ?? 'Unknown' }}</strong><span>{{ $dates($t->start_date, $t->end_date) }}</span></div>
                            <button type="button" class="btn btn-line btn-sm" data-move-out="{{ $t->tenant_id }}" data-who="{{ $t->user?->name ?? 'this tenant' }}" data-room-name="{{ $row->room_name }}">Move out<span class="sr"> {{ $t->user?->name }}</span></button>
                        </li>
                    @endforeach
                    </ul>
                </div>
            @endif

            {{-- UI review 5: one main button per card (Applicants when someone is waiting, else Add tenant when there
                 is space); Edit and Delete sit in a "More" menu (a native <details>, keyboard friendly). --}}
            <div class="rb-foot">
                @php $appBadge = $unreadHere ? '<span class="chat-badge" data-room-badge="' . $rid . '" data-count="' . $unreadHere . '">' . $unreadHere . ' new<span class="chat-sr"> ' . ($unreadHere === 1 ? 'message' : 'messages') . '</span></span>' : ''; @endphp
                @if ($waiting > 0)
                    <button type="button" class="btn btn-dark" data-applicants="{{ $rid }}" data-room-name="{{ $row->room_name }}"><i class="bx bx-user-check" aria-hidden="true"></i>See {{ $waiting }} {{ $waiting === 1 ? 'applicant' : 'applicants' }}<span class="sr"> for {{ $row->room_name }}</span> {!! $appBadge !!}</button>
                @elseif (! $full)
                    <button type="button" class="btn btn-dark" data-assign="{{ $rid }}" data-room-name="{{ $row->room_name }}"><i class="bx bx-user-plus" aria-hidden="true"></i>Add tenant<span class="sr"> to {{ $row->room_name }}</span></button>
                @endif
                <details class="rb-menu">
                    <summary class="btn btn-line">More<span class="sr"> for {{ $row->room_name }}</span><i class="bx bx-chevron-down" aria-hidden="true"></i></summary>
                    <div class="rb-menu-pop">
                        @if ($waiting > 0 && ! $full)
                            <button type="button" data-assign="{{ $rid }}" data-room-name="{{ $row->room_name }}"><i class="bx bx-user-plus" aria-hidden="true"></i>Add tenant</button>
                        @endif
                        @if ($waiting === 0)
                            <button type="button" data-applicants="{{ $rid }}" data-room-name="{{ $row->room_name }}"><i class="bx bx-user-check" aria-hidden="true"></i>Applicants {!! $appBadge !!}</button>
                        @endif
                        {{-- Room details travel as data-* attributes (safe for quotes and line breaks in the text). --}}
                        <button type="button" data-edit
                                data-id="{{ $rid }}" data-name="{{ $row->room_name }}" data-price="{{ $row->price }}" data-price-type="{{ $row->price_type ?: 'per_person' }}"
                                data-desc="{{ $row->description }}" data-max="{{ $max }}"
                                data-lat="{{ $row->latitude }}" data-lng="{{ $row->longitude }}"
                                data-address="{{ $row->address }}" data-amenities="{{ json_encode(array_values((array) ($row->amenities ?? []))) }}" data-utilities="{{ json_encode(array_values((array) ($row->utilities ?? []))) }}"><i class="bx bx-pencil" aria-hidden="true"></i>Edit room</button>
                        <button type="button" class="danger" data-delete-room="{{ $rid }}" data-room-name="{{ $row->room_name }}" data-tenants="{{ $cur }}" data-photos="{{ $row->images->count() }}"><i class="bx bx-trash" aria-hidden="true"></i>Delete room</button>
                    </div>
                </details>
                @if ($full)<span class="rb-full-note">Room is full</span>@endif
            </div>
        </article>
    @endforeach
    </div>
</main>

{{-- ══ ADD ROOM: 3 steps in one form, posted to the same address with the same field names as before ══ --}}
<dialog class="dlg sheet" id="addDialog" aria-labelledby="add-title"
        @if ($addOld) data-reopen="{{ $errStep }}" @endif>
    <form method="POST" action="{{ route('landlord.rooms.store') }}" enctype="multipart/form-data" id="addForm" novalidate>
        @csrf
        <input type="hidden" name="add_room" value="1">
        <div class="dlg-h">
            <div class="dlg-t">
                <h2 id="add-title">Add a room</h2>
                <button type="button" class="btn btn-line" data-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
            </div>
            <ol class="steps" data-steps>
                <li data-step-label="1">1. Details</li>
                <li data-step-label="2">2. Photos</li>
                <li data-step-label="3">3. About the room</li>
            </ol>
            <p class="sr" aria-live="polite" data-step-status></p>
        </div>

        <div class="dlg-b">
            <section data-step="1" aria-label="Step 1 of 3: Details">
                @if ($addOld && $errMessage && $errStep === 1 && ! in_array($errField, ['room_name', 'address', 'price', 'max_occupants'], true))<p class="form-err" role="alert">{{ $errMessage }}</p>@endif
                <div class="field">
                    <label for="add_name">Room name</label>
                    <input class="input" type="text" id="add_name" name="room_name" maxlength="100" placeholder="e.g. Room 201" required
                           value="{{ $addOld ? old('room_name') : '' }}" aria-describedby="add_name_err" data-msg-missing="Please enter a name for the room, e.g. Room 201.">
                    <p class="f-err" id="add_name_err" @if (! ($addOld && $fieldErr('room_name'))) hidden @endif>{{ $addOld ? $fieldErr('room_name') : '' }}</p>
                </div>
                <div class="field">
                    <label for="add_address">Address</label>
                    <input class="input" type="text" id="add_address" name="address" minlength="5" maxlength="255" placeholder="e.g. 12 Lower Magsaysay Ave, Brgy. Lourdes" required
                           value="{{ $addOld ? old('address') : '' }}" aria-describedby="add_address_hint add_address_err"
                           data-msg-missing="Please enter the address of the room (street and barangay)." data-msg-short="Please enter the full address: street and barangay.">
                    <p class="hint" id="add_address_hint">Street and barangay, so tenants can find it.</p>
                    <p class="f-err" id="add_address_err" @if (! ($addOld && $fieldErr('address'))) hidden @endif>{{ $addOld ? $fieldErr('address') : '' }}</p>
                </div>
                <div class="row2">
                    <div class="field">
                        <label for="add_price">Rent per month</label>
                        <div class="money"><span aria-hidden="true">₱</span>
                            <input class="input" type="number" id="add_price" name="price" min="0" step="1" inputmode="numeric" placeholder="e.g. 3500" required
                                   value="{{ $addOld ? old('price') : '' }}" aria-describedby="add_price_err"
                                   data-msg-missing="Please enter the rent per month." data-msg-bad="Rent must be a whole number, 0 or more.">
                        </div>
                        <p class="f-err" id="add_price_err" @if (! ($addOld && $fieldErr('price'))) hidden @endif>{{ $addOld ? $fieldErr('price') : '' }}</p>
                    </div>
                    <div class="field">
                        <label for="add_max">How many tenants can live here</label>
                        <div class="stepper" data-stepper>
                            <button type="button" data-step-by="-1" aria-label="One fewer tenant"><i class="bx bx-minus" aria-hidden="true"></i></button>
                            <input type="number" id="add_max" name="max_occupants" min="1" max="100" step="1" inputmode="numeric" required
                                   value="{{ $addOld ? old('max_occupants', 1) : 1 }}" aria-describedby="add_max_err"
                                   data-msg-missing="Please enter how many tenants can live here (1 to 100)." data-msg-bad="Please enter a number from 1 to 100.">
                            <button type="button" data-step-by="1" aria-label="One more tenant"><i class="bx bx-plus" aria-hidden="true"></i></button>
                        </div>
                        <p class="f-err" id="add_max_err" @if (! ($addOld && $fieldErr('max_occupants'))) hidden @endif>{{ $addOld ? $fieldErr('max_occupants') : '' }}</p>
                    </div>
                </div>
                @include('partials.price-type-choice', ['prefix' => 'add', 'selected' => $addOld ? old('price_type', \App\Models\Room::DEFAULT_PRICE_TYPE) : \App\Models\Room::DEFAULT_PRICE_TYPE])
            </section>

            <section data-step="2" aria-label="Step 2 of 3: Photos" hidden>
                <p class="lead" id="add_photos_hint">Add at least 1 photo, up to 8. The first one is the cover tenants see first.</p>
                @if ($addOld)
                    <p class="note"><i class="bx bx-info-circle" aria-hidden="true"></i>Browsers don't keep chosen photos when a form comes back. Please choose them again.</p>
                @endif
                <div class="photos" id="add_grid" data-slots="8" role="group" aria-labelledby="add_photos_hint"></div>
                <p class="f-err" id="add_photos_err" @if (! ($addOld && $fieldErr('images'))) hidden @endif>{{ $addOld ? $fieldErr('images') : '' }}</p>
                <p class="hint">Tip: a bright photo of the bed and window works best. Big photos are made smaller before they are sent.</p>
            </section>

            <section data-step="3" aria-label="Step 3 of 3: About the room" hidden>
                <p class="lead">Describe the room first: tenants read this before anything else. Utilities, amenities and the map pin help too, and you can change them later with Edit room.</p>
                @if ($addOld && $errStep === 3 && $errMessage)<p class="form-err" role="alert">{{ $errMessage }}</p>@endif
                @include('partials.room-description', ['prefix' => 'add', 'required' => true, 'value' => $addOld ? old('description') : ''])
                @include('partials.utility-checkboxes', ['prefix' => 'add', 'checked' => $addOld ? (array) old('utilities', []) : []])
                @include('partials.amenity-checkboxes', ['prefix' => 'add', 'checked' => $addOld ? (array) old('amenities', []) : []])
                @include('partials.location-picker', ['prefix' => 'add'])
            </section>
        </div>

        <div class="dlg-f">
            <button type="button" class="btn btn-line" data-back>Cancel</button>
            <button type="button" class="btn btn-dark" data-next>Next: Photos</button>
            <button type="submit" class="btn btn-dark" data-save hidden>Save room</button>
        </div>
        @if ($addOld)
            <span hidden data-old-lat="{{ old('latitude') }}" data-old-lng="{{ old('longitude') }}"></span>
        @endif
    </form>
</dialog>

{{-- ══ EDIT ROOM: the same parts on one page (no steps: changing the rent is Edit room, Save) ══ --}}
<dialog class="dlg sheet" id="editDialog" aria-labelledby="edit-title"
        @if ($roomForm === 'edit') data-reopen="{{ old('room_id') }}" data-old="{{ json_encode(['room_name' => old('room_name'), 'address' => old('address'), 'price' => old('price'), 'max_occupants' => old('max_occupants'), 'price_type' => old('price_type'), 'description' => old('description'), 'amenities' => array_values((array) old('amenities', [])), 'utilities' => array_values((array) old('utilities', [])), 'latitude' => old('latitude'), 'longitude' => old('longitude')]) }}" data-err-field="{{ $errField }}" data-err="{{ $errMessage }}" @endif>
    <form method="POST" action="{{ route('landlord.rooms.update') }}" enctype="multipart/form-data" id="editForm" novalidate>
        @csrf
        <input type="hidden" name="update_room" value="1">
        <input type="hidden" name="room_id" id="edit_id">
        <div class="dlg-h">
            <div class="dlg-t">
                <h2 id="edit-title">Edit room</h2>
                <button type="button" class="btn btn-line" data-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
            </div>
        </div>

        <div class="dlg-b">
            <p class="form-err" role="alert" id="edit_form_err" hidden></p>
            <h3 class="sec">Details</h3>
            <div class="field">
                <label for="edit_name">Room name</label>
                <input class="input" type="text" name="room_name" id="edit_name" maxlength="100" required aria-describedby="edit_name_err" data-msg-missing="Please enter a name for the room, e.g. Room 201.">
                <p class="f-err" id="edit_name_err" hidden></p>
            </div>
            <div class="field">
                <label for="edit_address">Address</label>
                <input class="input" type="text" name="address" id="edit_address" placeholder="e.g. 12 Lower Magsaysay Ave, Brgy. Lourdes" minlength="5" maxlength="255" aria-describedby="edit_address_note edit_address_err"
                       data-msg-missing="Please enter the address of the room (street and barangay)." data-msg-short="Please enter the full address: street and barangay.">
                <p class="hint warn-text" id="edit_address_note" hidden>This room has no address yet. Please add the street and barangay so tenants can find it.</p>
                <p class="f-err" id="edit_address_err" hidden></p>
            </div>
            <div class="row2">
                <div class="field">
                    <label for="edit_price">Rent per month</label>
                    <div class="money"><span aria-hidden="true">₱</span>
                        <input class="input" type="number" name="price" id="edit_price" min="0" step="1" inputmode="numeric" required aria-describedby="edit_price_err"
                               data-msg-missing="Please enter the rent per month." data-msg-bad="Rent must be a whole number, 0 or more.">
                    </div>
                    <p class="f-err" id="edit_price_err" hidden></p>
                </div>
                <div class="field">
                    <label for="edit_max">How many tenants can live here</label>
                    <div class="stepper" data-stepper>
                        <button type="button" data-step-by="-1" aria-label="One fewer tenant"><i class="bx bx-minus" aria-hidden="true"></i></button>
                        <input type="number" name="max_occupants" id="edit_max" min="1" max="100" step="1" inputmode="numeric" required aria-describedby="edit_max_err"
                               data-msg-missing="Please enter how many tenants can live here (1 to 100)." data-msg-bad="Please enter a number from 1 to 100.">
                        <button type="button" data-step-by="1" aria-label="One more tenant"><i class="bx bx-plus" aria-hidden="true"></i></button>
                    </div>
                    <p class="f-err" id="edit_max_err" hidden></p>
                </div>
            </div>
            @include('partials.price-type-choice', ['prefix' => 'edit'])

            <h3 class="sec">Photos</h3>
            <p class="hint">The first photo is the cover. Removing a photo deletes it right away.</p>
            <div class="existing-grid" id="existing_grid" aria-live="polite"><span class="hint">Loading…</span></div>
            <p class="flabel add-more" id="edit_photos_label">Add more photos <span class="opt" id="slots_left_label"></span></p>
            <div class="photos" id="edit_grid" role="group" aria-labelledby="edit_photos_label"></div>
            <p class="f-err" id="edit_images_err" hidden></p>

            <h3 class="sec">About the room</h3>
            @include('partials.room-description', ['prefix' => 'edit', 'required' => false, 'value' => ''])
            @include('partials.utility-checkboxes', ['prefix' => 'edit'])

            <h3 class="sec">Extras</h3>
            @include('partials.amenity-checkboxes', ['prefix' => 'edit'])
            @include('partials.location-picker', ['prefix' => 'edit'])
        </div>

        <div class="dlg-f">
            <button type="button" class="btn btn-line" data-close>Cancel</button>
            <button type="submit" class="btn btn-dark">Save changes</button>
        </div>
    </form>
</dialog>

{{-- ══ ADD TENANT ══ --}}
<dialog class="dlg small" id="assignDialog" aria-labelledby="assign-title">
    <form method="dialog" id="assignForm" novalidate>
        <div class="dlg-h"><div class="dlg-t">
            <h2 id="assign-title">Add tenant</h2>
            <button type="button" class="btn btn-line" data-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
        </div></div>
        <div class="dlg-b">
            <input type="hidden" id="ar_id">
            <p class="form-err" role="alert" id="ar_err" hidden></p>
            <div class="field">
                <label for="ar_user">Tenant</label>
                <p class="hint" id="ar_none" hidden>No verified applicants for this room yet. People apply from the room's page; verify them under Applicants, then add them here.</p>
                <select class="input" id="ar_user" data-people='@json($tenantUsers)'></select>
            </div>
            <div class="row2">
                <div class="field"><label for="ar_start">Contract start</label><input class="input" type="date" id="ar_start" required></div>
                <div class="field"><label for="ar_end">Contract end</label><input class="input" type="date" id="ar_end" required></div>
            </div>
            <p class="hint">The tenant gets a rental contract with your contract format and is asked to accept it.</p>
        </div>
        <div class="dlg-f">
            <button type="button" class="btn btn-line" data-close>Cancel</button>
            <button type="submit" class="btn btn-dark" id="ar_go">Add tenant</button>
        </div>
    </form>
</dialog>

{{-- ══ APPLICANTS OF ONE ROOM ══ --}}
<dialog class="dlg" id="applicantsDialog" aria-labelledby="apps-title">
    <div class="dlg-h"><div class="dlg-t">
        <h2 id="apps-title">Applicants</h2>
        <button type="button" class="btn btn-line" data-close><i class="bx bx-x" aria-hidden="true"></i>Close</button>
    </div></div>
    <div class="dlg-b">
        <p class="form-err" role="alert" id="apps_err" hidden></p>
        <div id="applicants_list" aria-live="polite"><p class="hint">Loading applicants…</p></div>
    </div>
    <div class="dlg-f">
        <a class="btn-quiet plain" href="{{ route('landlord.applicants') }}">See applicants for all rooms</a>
        <button type="button" class="btn btn-line" data-close>Done</button>
    </div>
</dialog>

{{-- ══ VIEWING: pick another time ══ --}}
@include('landlord.partials.viewing-dialog')

{{-- ══ CONFIRM (delete room, move out, remove photo, verify / reject): Cancel has the focus ══ --}}
@include('landlord.partials.confirm-dialog')

{{-- ══ MESSAGES with one applicant (opened from the Applicants window) ══ --}}
@include('partials.chat-dialog', ['side' => 'landlord'])

<footer class="ft">
    <div class="foot-logo">RS<em>Y</em>NC</div>
    @include('partials.legal-links')
    <p>© 2026 RSYNC. All rights reserved.</p>
</footer>
@endsection
