@extends('tenant.layout')

@section('title', 'Repairs · RSYNC')

@php
    $word = ['Pending' => 'Waiting', 'In Progress' => 'In progress', 'Completed' => 'Done'];
    $chip = ['Pending' => 'wait', 'In Progress' => 'prog', 'Completed' => 'av'];
    $first = $bookings->first();
    $landlordFirst = fn ($name) => $name ? (explode(' ', trim($name))[0] ?: $name) : null;
    $who = $first ? ($landlordFirst($first->room->owner?->name) ?? 'your landlord') : 'your landlord';
@endphp

@section('page')
    <div class="page-head">
        <div>
            <h1>Repairs</h1>
            <p class="summary">Tell {{ $who }} what needs fixing and follow the reply here.</p>
        </div>
    </div>

    @include('tenant.partials.flash')

    <div class="split2">
        @if ($first)
            <form class="card form-card" id="repair-form" method="POST" enctype="multipart/form-data" action="{{ route('tenant.maintenance.store') }}" aria-labelledby="rf-h" tabindex="-1">
                @csrf
                <h2 id="rf-h">Ask for a repair</h2>
                <div class="field">
                    @if ($bookings->count() > 1)
                        <label for="m-room">Room</label>
                        <select id="m-room" name="room_id" required>
                            @foreach ($bookings as $b)
                                <option value="{{ $b->room_id }}" @selected(old('room_id') == $b->room_id)>{{ $b->room->room_name }}</option>
                            @endforeach
                        </select>
                    @else
                        <span class="flabel">Room</span>
                        <input type="hidden" name="room_id" value="{{ $first->room_id }}">
                        <span class="static">{{ $first->room->room_name }}</span>
                    @endif
                </div>
                <div class="field">
                    <label for="m-desc">What needs fixing?</label>
                    <textarea id="m-desc" name="description" rows="4" maxlength="1000" required placeholder="For example: the light in the hallway does not turn on">{{ old('description') }}</textarea>
                </div>
                <div class="field">
                    <label for="m-photos">Pictures (optional, up to 5)</label>
                    <input id="m-photos" type="file" name="photos[]" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" multiple>
                    <small class="muted">JPG, PNG or WEBP. Maximum 5 MB per picture.</small>
                </div>
                <button type="submit" class="btn btn-dark">Send request</button>
            </form>
        @else
            <section class="card" aria-labelledby="rf-h">
                <h2 id="rf-h">Ask for a repair</h2>
                <p class="card-lead">You can ask for repairs once you are renting a room.</p>
                <a class="btn btn-line" href="{{ route('rooms.index') }}"><i class="bx bx-search" aria-hidden="true"></i>Find a room</a>
            </section>
        @endif

        <section class="card" aria-labelledby="rl-h">
            <h2 id="rl-h">Your requests</h2>
            @if ($maintenance->isNotEmpty())
                <ul class="reqs">
                    @foreach ($maintenance as $m)
                        <li id="repair-{{ $m->request_id }}">
                            <div class="req-top">
                                <strong>{{ $m->description }}</strong>
                                <span class="chip {{ $chip[$m->status] ?? 'off' }}">{{ $word[$m->status] ?? $m->status }}</span>
                            </div>
                            @if ($bookings->count() > 1 || ! $first || $m->room_id != $first->room_id)
                                <p class="req-room">{{ $m->room?->room_name ?? 'Room removed' }}</p>
                            @endif
                            @if ($m->landlord_note)
                                <p class="reply"><b>{{ $landlordFirst($m->room?->owner?->name) ?? "Landlord's reply" }}:</b> {{ $m->landlord_note }}</p>
                            @endif
                            @if ($m->images->isNotEmpty())
                                <div class="repair-photos" style="display:flex;flex-wrap:wrap;gap:8px;margin:10px 0;">
                                    @foreach ($m->images as $photo)
                                        <a href="{{ route('maintenance.images.show', $photo->image_id) }}" target="_blank" rel="noopener">
                                            <img src="{{ route('maintenance.images.show', $photo->image_id) }}" alt="Photo attached to repair request" loading="lazy" style="width:88px;height:88px;object-fit:cover;border-radius:8px;">
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                            <span class="date">Sent {{ $m->submitted_at?->format('M j, Y') ?? 'earlier' }}@if ($m->status === 'Completed' && $m->resolved_at) · Done {{ $m->resolved_at->format('M j, Y') }}@endif</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted">No requests yet. Anything broken or leaking? Tell your landlord with Ask for a repair.</p>
            @endif
        </section>
    </div>
@endsection
