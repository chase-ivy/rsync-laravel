{{--
    Phase B (adviser option 1A): a row of room buttons at the top of the tenant pages, only when the tenant rents 2 or
    more rooms. Each button: the room, the rent, the landlord's first name and that room's to-do count.
    Needs: $rooms (the tenant's Active contracts), $picked (the chosen one or null), $roomCounts [tenancy_id => n],
    $route (this page's route name). $allRooms = true adds "All rooms" first (Payments and Repairs).
    On phones the buttons become a two-column grid (tenant-dashboard.css), so nothing scrolls sideways.
--}}
@if ($rooms->count() > 1)
    @php
        $roomPeso = fn ($v) => '₱' . number_format((float) $v, 0);
        $first = fn ($b) => \App\Support\TenantRooms::landlordFirst($b, 'Landlord');
    @endphp
    <nav class="room-switch" aria-label="Your rooms">
        @if (! empty($allRooms))
            <a href="{{ route($route) }}" class="rs-all"{!! $picked ? '' : ' aria-current="page"' !!}>
                <span class="rs-txt"><b>All rooms</b><span class="s">{{ $rooms->count() }} rooms</span></span>
            </a>
        @endif
        @foreach ($rooms as $b)
            @php $n = (int) ($roomCounts[$b->tenant_id] ?? 0); @endphp
            <a href="{{ route($route, ['room' => $b->tenant_id]) }}"{!! $picked && $picked->is($b) ? ' aria-current="page"' : '' !!}>
                @if ($b->room?->cover_image)
                    <img src="{{ \App\Support\RoomPhotos::url($b->room->cover_image) }}" alt="" width="56" height="40" loading="lazy" decoding="async" data-hide-broken>
                @else
                    <span class="rs-ph" aria-hidden="true"></span>
                @endif
                <span class="rs-txt"><b>{{ $b->room?->room_name }}</b><span class="s">{{ $roomPeso($b->monthly_rent ?? $b->room?->price) }} a month · {{ $first($b) }}</span></span>
                @if ($n > 0)<span class="rs-nb">{{ $n }}<span class="sr"> {{ $n === 1 ? 'thing needs' : 'things need' }} your attention</span></span>@endif
            </a>
        @endforeach
    </nav>
@endif
