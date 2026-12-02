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
data-dashboard-url="{{ route('tenant.dashboard') }}"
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

                @if (!empty($room->description))
                <div class="desc-block">
                    <h4>About this room</h4>
                    <p>{!! nl2br(e($room->description)) !!}</p>
                </div>
                @endif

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
                @endif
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

<footer>© 2026 RSYNC · Baguio City</footer>
@stack('dialogs')
@endsection