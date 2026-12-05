@extends('layouts.public', ['css' => 'resources/css/room-detail.css', 'js' => 'resources/js/room-detail.js'])

@section('title'){{ $room->room_name }} · RSYNC @endsection

@if ($room->hasLocation())
@push('head')
@include('partials.leaflet')
@endpush
@endif

@section('fonts')
@include('partials.fonts', ['family' => 'Inter:wght@400;500;600;700;800&family=Syne:wght@800&family=DM+Sans:wght@400;500;600;700'])
@endsection

{{-- Values the page script needs (room_detail.php printed them into its <script> with PHP). --}}
@section('body_attrs')
data-images='@json($images->map(fn ($img) => \App\Support\RoomPhotos::url($img->filename))->values())'
data-apply-url="{{ route('rooms.apply') }}"
data-applications-url="{{ route('tenant.applications') }}"
@endsection

@section('content')
@php $cover = $images->isNotEmpty() ? \App\Support\RoomPhotos::url($images->first()->filename) : null; @endphp

@include('partials.public-nav')

<div class="wrap">
    <a href="{{ route('rooms.index') }}" class="back">← Back to Rooms</a>

    <div class="layout">

        <!-- LEFT: GALLERY -->
        <div>
            <div class="gallery-main" id="mainImg">
                @if ($cover)
                    <img src="{{ $cover }}" id="mainImgEl" alt="{{ $room->room_name }}" onclick="openLightbox(0)" onerror="this.parentElement.innerHTML='<div class=\'no-img\'>No image available</div>'">
                @else
                    <div class="no-img">No images uploaded</div>
                @endif
            </div>

            @if ($images->count() > 1)
            <div class="gallery-thumbs" id="thumbs">
                @foreach ($images as $i => $img)
                    <img src="{{ \App\Support\RoomPhotos::url($img->filename) }}" alt="" loading="lazy" decoding="async" width="72" height="56"
                         class="{{ $i === 0 ? 'active' : '' }}"
                         onclick="switchImg(this, this.src, {{ $i }})"
                         onerror="this.style.display='none'">
                @endforeach
            </div>
            @endif

            @if ($room->hasLocation())
            <div class="loc-card">
                <div class="loc-head">
                    <h4>Location</h4>
                    <a href="https://www.google.com/maps/search/?api=1&query={{ $room->latitude }},{{ $room->longitude }}" target="_blank" rel="noopener">Open in Google Maps ↗</a>
                </div>
                <div id="room-map" data-lat="{{ $room->latitude }}" data-lng="{{ $room->longitude }}" data-name="{{ $room->room_name }}"></div>
            </div>
            @endif
        </div>

        <!-- RIGHT: INFO -->
        <div>
            <div class="info-card">
                <div class="room-title">{{ $room->room_name }}</div>
                @if ($room->address)
                    <div class="room-address"><i class="bx bx-map"></i> {{ $room->address }}</div>
                @endif
                <div class="room-price">₱{{ number_format($room->price) }}<span> / {{ $room->isWholeRoomPrice() ? 'room' : 'person' }}</span></div>
                {{-- Whole-room prices are split by capacity, so each tenant's rent stays the same when roommates come or go. --}}
                @if ($room->isWholeRoomPrice())
                    <p class="price-hint">Monthly rent for the whole room, split between tenants: {{ $room->splitNote() }}. Each tenant's share is the price divided by the number of people the room is for, so it doesn't change when roommates move in or out.</p>
                @else
                    <p class="price-hint">Monthly rent. Each tenant pays this amount.</p>
                @endif

                <div class="divider"></div>

                <div class="info-row">
                    <span class="label">Status</span>
                    <span class="badge {{ $room->status === 'Available' ? 'badge-av' : 'badge-oc' }}">{{ $room->status }}</span>
                </div>

                <div class="info-row">
                    <span class="label">Room type</span>
                    <span class="val">{{ \App\Support\RoomFilters::typeWord($room) }}</span>
                </div>

                @php $amenities = $room->amenityList(); @endphp
                @if ($amenities)
                <div class="desc-block">
                    <h4>Amenities</h4>
                    <ul class="amenity-chips">
                        @foreach ($amenities as [$label, $icon])
                            <li><i class="bx {{ $icon }}"></i> {{ $label }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                @php
                    $utilsIn = $room->utilityList();
                    $utilsOut = $room->utilitiesNotIncluded();
                @endphp
                @if (!empty($room->description) || $room->hasUtilityAnswer())
                <div class="desc-block">
                    <h4>About this room</h4>
                    @if (!empty($room->description))
                        <p>{!! nl2br(e($room->description)) !!}</p>
                    @endif
                    @if ($room->hasUtilityAnswer())
                        <h4 class="sub">Utilities</h4>
                        @if ($utilsIn)
                            <ul class="amenity-chips">
                                @foreach ($utilsIn as [$label, $icon])
                                    <li><i class="bx {{ $icon }}"></i> {{ $label }} included</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($utilsOut)
                            <p class="util-note">{{ $utilsIn ? 'Not included, paid by the tenant: ' : 'No utilities are included. The tenant pays: ' }}{{ implode(', ', array_column($utilsOut, 0)) }}.</p>
                        @endif
                    @endif
                </div>
                @endif

                <div class="rate-sum">
                    @include('partials.stars', ['value' => $roomSummary['avg']])
                    <a href="#reviews">{{ $roomSummary['avg'] === null ? 'No ratings yet' : number_format($roomSummary['avg'], 1) . ' · ' . $roomSummary['count'] . ($roomSummary['count'] === 1 ? ' rating' : ' ratings') }}</a>
                </div>

                    @if (auth()->user()?->role === 'tenant')
                    @php $myRoomId = auth()->user()->tenancies()->where('status', 'Active')->value('room_id'); @endphp
                    @if ($myRoomId !== null)
                        {{-- Business rule: a tenant rents one room at a time. --}}
                        <button class="cta-btn" style="background:#9ca3af;cursor:not-allowed" disabled>{{ (int) $myRoomId === $room->room_id ? 'You live here' : 'You already have a room' }}</button>
                    @elseif (!$full)
                        <button type="button" class="cta-btn" onclick="applyForRoom({{ $room->room_id }}, this.dataset.name, undefined, this.dataset.max)" data-name="{{ $room->room_name }}" data-max="{{ (int) $room->max_occupants }}">Apply Now</button>
                        @push('dialogs')
                            @include('partials.apply-dialog')
                        @endpush
                    @else
                        <button class="cta-btn" style="background:#9ca3af;cursor:not-allowed" disabled>Room Full</button>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="cta-btn">Login to Apply</a>
                    <p class="price-hint">No account needed to look around. Have a question first? <a href="#contact">Ask the landlord</a>.</p>
                @endif
            </div>

            {{-- Contact: open to everyone, no account needed. --}}
            @php $iq = (array) session('inquiry_errors', []); @endphp
            <div class="info-card side-card" id="contact">
                <h3>Ask the landlord{{ $landlordName ? ' (' . $landlordName . ')' : '' }}</h3>
                <p class="price-hint">Want to know more before you sign up? Send a question. The landlord answers on the email or phone number you give.</p>
                @if (session('inquiry_msg'))<p class="form-ok" role="status">{{ session('inquiry_msg') }}</p>@endif
                @if ($iq)<p class="form-bad" role="alert">{{ $iq['form'] ?? reset($iq) }}</p>@endif
                <form class="rate-form" method="POST" action="{{ route('rooms.inquire', $room->room_id) }}">
                    @csrf
                    <label class="rate-label" for="iq_name">Your name</label>
                    <input type="text" id="iq_name" name="name" maxlength="100" required value="{{ old('name', auth()->user()?->getRawOriginal('name')) }}">
                    @isset($iq['name'])<p class="form-bad">{{ $iq['name'] }}</p>@endisset
                    <label class="rate-label" for="iq_contact">Email or phone number</label>
                    <input type="text" id="iq_contact" name="contact" maxlength="120" required value="{{ old('contact', auth()->user()?->email) }}" placeholder="you@example.com or 0917 123 4567">
                    @isset($iq['contact'])<p class="form-bad">{{ $iq['contact'] }}</p>@endisset
                    <label class="rate-label" for="iq_message">Your question</label>
                    <textarea id="iq_message" name="message" rows="4" minlength="10" maxlength="1000" required placeholder="e.g. Is the room still open? Can I see it on Saturday?">{{ old('message') }}</textarea>
                    @isset($iq['message'])<p class="form-bad">{{ $iq['message'] }}</p>@endisset
                    <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                    <button type="submit" class="cta-btn">Send message</button>
                </form>
            </div>

            {{-- Report a problem: tenants only (the admin reads it). --}}
            @php $me = auth()->user(); @endphp
            <div class="info-card side-card" id="report">
                <h3>Report a problem</h3>
                @if (session('report_msg'))<p class="form-ok" role="status">{{ session('report_msg') }}</p>@endif
                @if (session('report_err'))<p class="form-bad" role="alert">{{ session('report_err') }}</p>@endif
                @if ($me?->role === 'tenant')
                    @foreach ([['listing', 'Report this listing', 'rp1'], ['landlord', 'Report the landlord', 'rp2']] as [$rtype, $rlabel, $rid])
                        <details class="rp" @if (old('type') === $rtype) open @endif>
                            <summary>{{ $rlabel }}</summary>
                            <form class="rate-form" method="POST" action="{{ route('reports.store') }}">
                                @csrf
                                <input type="hidden" name="type" value="{{ $rtype }}">
                                <input type="hidden" name="room_id" value="{{ $room->room_id }}">
                                <label class="rate-label" for="{{ $rid }}_reason">Reason</label>
                                <select id="{{ $rid }}_reason" name="reason" required>
                                    <option value="">Choose a reason</option>
                                    @foreach (\App\Models\Report::reasons($rtype) as $key => $words)
                                        <option value="{{ $key }}" @selected(old('type') === $rtype && old('reason') === $key)>{{ $words }}</option>
                                    @endforeach
                                </select>
                                <label class="rate-label" for="{{ $rid }}_msg">What happened?</label>
                                <textarea id="{{ $rid }}_msg" name="message" rows="4" minlength="10" maxlength="1000" required>{{ old('type') === $rtype ? old('message') : '' }}</textarea>
                                <button type="submit" class="cta-btn">Send report</button>
                            </form>
                        </details>
                    @endforeach
                @elseif ($me)
                    <p class="price-hint">Only tenants can send reports.</p>
                @else
                    <p class="price-hint">Something wrong with this listing or its landlord? <a href="{{ route('login') }}">Log in</a> as a tenant to report it.</p>
                @endif
            </div>

            {{-- Ratings and feedback about this room and its landlord. --}}
            <div class="info-card side-card" id="reviews">
                <h3>Ratings and feedback</h3>
                @if (session('review_msg'))<p class="form-ok" role="status">{{ session('review_msg') }}</p>@endif
                @if (session('review_err'))<p class="form-bad" role="alert">{{ session('review_err') }}</p>@endif
                <div class="rate-sum">@include('partials.stars', ['value' => $roomSummary['avg']])<b>This room</b> {{ $roomSummary['avg'] === null ? 'no ratings yet' : number_format($roomSummary['avg'], 1) . ' (' . $roomSummary['count'] . ')' }}</div>
                <ul class="rv-list">@include('partials.review-list', ['reviews' => $reviews, 'emptyText' => 'No one has rated this room yet.'])</ul>
                @if ($canRateRoom)
                    @include('partials.rate-form', ['type' => 'room', 'roomId' => $room->room_id, 'mine' => $myRoomReview, 'label' => 'this room', 'id' => 'rr'])
                @else
                    <p class="price-hint">Tenants who rented this room can rate it.</p>
                @endif

                @if ($room->owner_id)
                    <hr class="rv-sep">
                    <div class="rate-sum">@include('partials.stars', ['value' => $landlordSummary['avg']])<b>The landlord</b> {{ $landlordSummary['avg'] === null ? 'no ratings yet' : number_format($landlordSummary['avg'], 1) . ' (' . $landlordSummary['count'] . ')' }}</div>
                    <ul class="rv-list">@include('partials.review-list', ['reviews' => $landlordReviews, 'emptyText' => 'No one has rated this landlord yet.'])</ul>
                    @if ($canRateLandlord)
                        @include('partials.rate-form', ['type' => 'landlord', 'roomId' => $room->room_id, 'mine' => $myLandlordReview, 'label' => 'the landlord', 'id' => 'rl'])
                    @else
                        <p class="price-hint">Tenants who rented from this landlord can rate them.</p>
                    @endif
                @endif
                <p class="price-hint">Want to tell us about RSYNC itself? <a href="{{ route('feedback') }}">Rate the website</a>.</p>
            </div>
        </div>

    </div>
</div>

<!-- LIGHTBOX -->
<div class="lightbox" id="lightbox">
    <button class="lightbox-close" onclick="closeLightbox()">✕</button>
    <button class="lightbox-prev"  onclick="lbNav(-1)">&#8249;</button>
    <img id="lbImg" src="" alt="">
    <button class="lightbox-next"  onclick="lbNav(1)">&#8250;</button>
</div>

<footer>© 2026 RSYNC · Baguio City · <a href="{{ route('feedback') }}" style="color:inherit">Rate RSYNC</a></footer>
@stack('dialogs')
@endsection