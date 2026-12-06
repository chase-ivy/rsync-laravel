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
@php
    $amenities = $room->amenityList();
    $utilsIn = $room->utilityList();
    $utilsOut = $room->utilitiesNotIncluded();
    $iq = (array) session('inquiry_errors', []);
    $me = auth()->user();
    $ratingWords = fn (array $sum) => $sum['avg'] === null ? 'No ratings yet' : number_format($sum['avg'], 1) . ' out of 5 · ' . $sum['count'] . ($sum['count'] === 1 ? ' rating' : ' ratings');
@endphp


@include('partials.public-nav', ['skipTo' => 'main'])

<main class="wrap" id="main">
    <a href="{{ route('rooms.index') }}" class="back"><i class="bx bx-chevron-left" aria-hidden="true"></i>Back to rooms</a>

    <div class="layout">

        <!-- LEFT: GALLERY, ABOUT, RATINGS -->
        <div class="main-col">
            <div class="gallery-main" id="mainImg">
                @if ($cover)
                    <img src="{{ $cover }}" id="mainImgEl" alt="{{ $room->room_name }}" data-open-lightbox data-broken-text="No image available" data-broken-class="no-img">
                @else
                    <div class="no-img">No images uploaded</div>
                @endif
            </div>

            @if ($images->count() > 1)
            <div class="gallery-thumbs" id="thumbs">
                @foreach ($images as $i => $img)
                    <img src="{{ \App\Support\RoomPhotos::url($img->filename) }}" alt="" loading="lazy" decoding="async" width="72" height="56"
                         class="{{ $i === 0 ? 'active' : '' }}"
                         data-thumb="{{ $i }}" data-hide-broken>
                @endforeach
            </div>
            @endif

            @if ($room->hasLocation())
            <div class="loc-card">
                <div class="loc-head">
                    <h4>Location</h4>
                    <a href="https://www.google.com/maps/search/?api=1&query={{ $room->latitude }},{{ $room->longitude }}" target="_blank" rel="noopener" class="maps-link">Open in Google Maps<span class="sr-only"> (opens in a new tab)</span></a>
                </div>
                <div id="room-map" data-lat="{{ $room->latitude }}" data-lng="{{ $room->longitude }}" data-name="{{ $room->room_name }}"></div>
            </div>
            @endif

            @if (!empty($room->description))
            <section class="sec-card" aria-labelledby="about-h">
                <h2 id="about-h">About this room</h2>
                <p class="about-text">{!! nl2br(e($room->description)) !!}</p>
            </section>
            @endif

            {{-- Ratings and feedback about this room and its landlord: public to read; tenants with a stay here can write. --}}
            <section class="sec-card" id="reviews" aria-labelledby="reviews-h">
                <h2 id="reviews-h">Ratings and feedback</h2>
                @if (session('review_msg'))<p class="form-ok" role="status">{{ session('review_msg') }}</p>@endif
                @if (session('review_err'))<p class="form-bad" role="alert">{{ session('review_err') }}</p>@endif
                <div class="rv-cols">
                    <div>
                        <h3 class="rv-h">This room</h3>
                        <p class="rate-sum">@include('partials.stars', ['value' => $roomSummary['avg']])<span>{{ $ratingWords($roomSummary) }}</span></p>
                        <ul class="rv-list">@include('partials.review-list', ['reviews' => $reviews, 'emptyText' => 'No one has rated this room yet.'])</ul>
                        @if ($canRateRoom)
                            @include('partials.rate-form', ['type' => 'room', 'roomId' => $room->room_id, 'mine' => $myRoomReview, 'label' => 'this room', 'id' => 'rr'])
                        @else
                            <p class="price-hint">Tenants who stayed in this room can rate it.</p>
                        @endif
                    </div>
                    @if ($room->owner_id)
                    <div>
                        <h3 class="rv-h">The landlord{{ $landlordName ? ', ' . $landlordName : '' }}</h3>
                        <p class="rate-sum">@include('partials.stars', ['value' => $landlordSummary['avg']])<span>{{ $ratingWords($landlordSummary) }}</span></p>
                        <ul class="rv-list">@include('partials.review-list', ['reviews' => $landlordReviews, 'emptyText' => 'No one has rated this landlord yet.'])</ul>
                        @if ($canRateLandlord)
                            @include('partials.rate-form', ['type' => 'landlord', 'roomId' => $room->room_id, 'mine' => $myLandlordReview, 'label' => 'the landlord', 'id' => 'rl'])
                        @else
                            <p class="price-hint">Tenants who rented from this landlord can rate them.</p>
                        @endif
                    </div>
                    @endif
                </div>
                <p class="price-hint">Want to tell us about RSYNC itself? <a href="{{ route('feedback') }}">Rate the website</a>.</p>
            </section>

            {{-- Report a problem: tenants only (the admin reads it; the landlord is not told who reported). --}}
            <section class="sec-card sec-quiet" id="report" aria-labelledby="report-h">
                <h2 id="report-h">Report a problem</h2>
                @if (session('report_msg'))<p class="form-ok" role="status">{{ session('report_msg') }}</p>@endif
                @if (session('report_err'))<p class="form-bad" role="alert">{{ session('report_err') }}</p>@endif
                @if ($me?->role === 'tenant')
                    <p class="price-hint">Only the RSYNC admin reads reports. The landlord is not told who sent it.</p>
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
                                <button type="submit" class="cta-btn cta-line">Send report</button>
                            </form>
                        </details>
                    @endforeach
                @elseif ($me)
                    <p class="price-hint">Only tenants can send reports.</p>
                @else
                    <p class="price-hint">Something wrong with this listing or its landlord? <a href="{{ route('login') }}">Log in</a> as a tenant to report it.</p>
                @endif
            </section>
        </div>

        <!-- RIGHT: INFO, CONTACT -->
        <div class="side-col">
            <div class="info-card">
                <h1 class="room-title">{{ $room->room_name }}</h1>
                @if ($room->address)
                    <div class="room-address"><i class="bx bx-map"></i> {{ $room->address }}</div>
                @endif
                <a class="rate-sum rate-top" href="#reviews">@include('partials.stars', ['value' => $roomSummary['avg']])<span>{{ $ratingWords($roomSummary) }}</span></a>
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

                {{-- What the rent includes (utilities: monthly bills) is not the same as what the room has (amenities). --}}
                @if ($room->hasUtilityAnswer())
                <div class="desc-block" aria-labelledby="utils-h">
                    <h3 id="utils-h">Utilities</h3>
                    <ul class="util-list">
                        @foreach ($utilsIn as [$label, $icon])
                            <li class="in"><i class="bx {{ $icon }}" aria-hidden="true"></i><span><b>{{ $label }}</b> included in the rent</span></li>
                        @endforeach
                        @foreach ($utilsOut as [$label, $icon])
                            <li class="out"><i class="bx {{ $icon }}" aria-hidden="true"></i><span><b>{{ $label }}</b> paid by the tenant</span></li>
                        @endforeach
                    </ul>
                </div>
                @endif

                @if ($amenities)
                <div class="desc-block" aria-labelledby="amen-h">
                    <h3 id="amen-h">Amenities</h3>
                    <ul class="amenity-chips">
                        @foreach ($amenities as [$label, $icon])
                            <li><i class="bx {{ $icon }}" aria-hidden="true"></i> {{ $label }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                @if (! $takingApplications)
                    {{-- Phase A: the landlord is not approved yet or is suspended. Applying and questions are closed (also on the server). --}}
                    <p class="closed-note" role="status"><i class="bx bx-info-circle" aria-hidden="true"></i><span><b>Not taking applications right now.</b> This landlord cannot take applications or questions at the moment. Please look at <a href="{{ route('rooms.index') }}">other rooms</a>.</span></p>
                @elseif (auth()->user()?->role === 'tenant')
                    @php $livesHere = auth()->user()->tenancies()->where('status', 'Active')->where('room_id', $room->room_id)->exists(); @endphp
                    @if ($livesHere)
                        {{-- Phase B: a tenant may rent several rooms, but not the same room twice at once. --}}
                        <button class="cta-btn" style="background:#9ca3af;cursor:not-allowed" disabled>You live here</button>
                    @elseif (!$full)
                        <button type="button" class="cta-btn" data-apply-room="{{ $room->room_id }}" data-name="{{ $room->room_name }}" data-max="{{ (int) $room->max_occupants }}">Apply now</button>
                        @push('dialogs')
                            @include('partials.apply-dialog')
                        @endpush
                    @else
                        <button class="cta-btn" style="background:#9ca3af;cursor:not-allowed" disabled>Room full</button>
                    @endif
                @else
                    <a href="{{ route('login') }}" class="cta-btn">Login to Apply</a>
                    <p class="price-hint">No account needed to look around. Have a question first? <a href="#contact">Ask the landlord</a>.</p>
                @endif
            </div>

            {{-- Contact: open to everyone, no account needed. The landlord's email and phone are never shown here. --}}
            @if ($takingApplications)
            <section class="info-card side-card" id="contact" aria-labelledby="contact-h">
                <h2 id="contact-h">Ask the landlord</h2>
                <p class="price-hint">Want to know more before you sign up? Send a question. {{ $landlordName ? $landlordName . ' answers' : 'The landlord answers' }} on the email or phone number you give. Only the landlord of this room sees it.</p>
                @if (session('inquiry_msg'))<p class="form-ok" role="status">{{ session('inquiry_msg') }}</p>@endif
                @if ($iq)<p class="form-bad" role="alert">{{ $iq['form'] ?? reset($iq) }}</p>@endif
                <form class="rate-form" method="POST" action="{{ route('rooms.inquire', $room->room_id) }}" novalidate>
                    @csrf
                    <input type="hidden" name="t" value="{{ encrypt(now()->timestamp) }}">
                    <label class="rate-label" for="iq_name">Your name</label>
                    <input type="text" id="iq_name" name="name" maxlength="100" required autocomplete="name" value="{{ old('name', $me?->getRawOriginal('name')) }}" @isset($iq['name']) aria-invalid="true" aria-describedby="iq_name_err" @endisset>
                    @isset($iq['name'])<p class="form-bad" id="iq_name_err">{{ $iq['name'] }}</p>@endisset
                    <label class="rate-label" for="iq_contact">Email or phone number</label>
                    <input type="text" id="iq_contact" name="contact" maxlength="120" required autocomplete="email" value="{{ old('contact', $me?->email) }}" placeholder="you@example.com or 0917 123 4567" @isset($iq['contact']) aria-invalid="true" aria-describedby="iq_contact_err" @endisset>
                    @isset($iq['contact'])<p class="form-bad" id="iq_contact_err">{{ $iq['contact'] }}</p>@endisset
                    <label class="rate-label" for="iq_message">Your question</label>
                    <textarea id="iq_message" name="message" rows="4" minlength="10" maxlength="1000" required placeholder="For example: Is the room still open? Can I see it on Saturday?" @isset($iq['message']) aria-invalid="true" aria-describedby="iq_message_err" @endisset>{{ old('message') }}</textarea>
                    @isset($iq['message'])<p class="form-bad" id="iq_message_err">{{ $iq['message'] }}</p>@endisset
                    <div class="hp" aria-hidden="true"><label for="iq_website">Leave this empty</label><input type="text" id="iq_website" name="website" tabindex="-1" autocomplete="off"></div>
                    <button type="submit" class="cta-btn">Send question</button>
                </form>
            </section>
            @endif
        </div>

    </div>
</main>

<!-- LIGHTBOX -->
<div class="lightbox" id="lightbox">
    <button type="button" class="lightbox-close" data-lb="close" aria-label="Close the photo">✕</button>
    <button type="button" class="lightbox-prev" data-lb="-1" aria-label="Previous photo">&#8249;</button>
    <img id="lbImg" src="" alt="">
    <button type="button" class="lightbox-next" data-lb="1" aria-label="Next photo">&#8250;</button>
</div>

<footer>© 2026 RSYNC · Baguio City · <a href="{{ route('feedback') }}" class="foot-link">Rate RSYNC</a> · <a href="{{ route('terms') }}" class="foot-link">Terms and conditions</a> · <a href="{{ route('privacy') }}" class="foot-link">Privacy notice</a></footer>
@stack('dialogs')
@endsection