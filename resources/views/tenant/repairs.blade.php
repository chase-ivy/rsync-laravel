@extends('tenant.layout')

@section('title', 'Repairs · RSYNC')

@php
    $word = ['Pending' => 'Waiting', 'In Progress' => 'In progress', 'Completed' => 'Done'];
    $chip = ['Pending' => 'wait', 'In Progress' => 'prog', 'Completed' => 'av'];
    $several = $bookings->count() > 1;
    $first = $picked ?? ($several ? null : $bookings->first());   // the room the form is for (null: the form asks)
    $landlordFirst = fn ($name) => $name ? (explode(' ', trim($name))[0] ?: $name) : null;
    $who = $first ? ($landlordFirst($first->room->owner?->name) ?? 'your landlord') : ($several ? 'your landlord' : 'your landlord');
    $maxPhotos = \App\Http\Controllers\TenantRequestController::MAX_PHOTOS;
@endphp

@section('page')
    <div class="page-head">
        <div>
            <h1>Repairs</h1>
            <p class="summary">Tell {{ $who }} what needs fixing and follow the reply here.</p>
        </div>
    </div>

    @include('tenant.partials.room-switch', ['rooms' => $bookings, 'route' => 'tenant.repairs', 'allRooms' => true])

    @include('tenant.partials.flash')

    <div class="split2">
        @if ($bookings->isNotEmpty())
            <form class="card form-card" id="repair-form" method="POST" enctype="multipart/form-data" action="{{ route('tenant.maintenance.store') }}" aria-labelledby="rf-h" tabindex="-1">
                @csrf
                <h2 id="rf-h">Ask for a repair</h2>
                @if ($first)
                    <div class="field">
                        <span class="flabel">Room</span>
                        <input type="hidden" name="tenancy_id" value="{{ $first->tenant_id }}">
                        <span class="static">{{ $first->room->room_name }}</span>
                    </div>
                @else
                    {{-- Phase B: no room chosen yet, so the form asks (the server checks it is one of the tenant's own rooms). --}}
                    <fieldset class="room-pick">
                        <legend>Which room is this for?</legend>
                        @foreach ($bookings as $b)
                            <label>
                                <input type="radio" name="tenancy_id" value="{{ $b->tenant_id }}" required @checked((string) old('tenancy_id') === (string) $b->tenant_id)>
                                <b>{{ $b->room->room_name }}</b>
                                <span class="s">Landlord: {{ $landlordFirst($b->room->owner?->name) ?? 'not named' }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endif
                <div class="field">
                    <label for="m-desc">What needs fixing?</label>
                    <textarea id="m-desc" name="description" rows="4" maxlength="1000" required placeholder="For example: the light in the hallway does not turn on">{{ old('description') }}</textarea>
                </div>
                @php $sev = old('severity', \App\Models\MaintenanceRequest::DEFAULT_SEVERITY); @endphp
                <fieldset class="field sev-field">
                    <legend>How serious is it?</legend>
                    <div class="sev-opts">
                        @foreach (\App\Models\MaintenanceRequest::SEVERITIES as $key => [$label, $hint])
                            <label class="sev-opt">
                                <input type="radio" name="severity" value="{{ $key }}" @checked($sev === $key)>
                                <span><b>{{ $label }}</b><small>{{ $hint }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    <p class="field-hint">In an emergency, keep people safe first and call your landlord or emergency services.</p>
                </fieldset>
                <div class="field photo-field">
                    <label for="m-photos">Pictures <span class="opt">(optional)</span></label>
                    <p class="field-hint" id="m-photos-hint">A picture helps {{ $who }} see the problem. Up to {{ $maxPhotos }} pictures, JPG, PNG or WEBP.</p>
                    <input id="m-photos" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple aria-describedby="m-photos-hint m-photos-err" data-photo-input data-max="{{ $maxPhotos }}">
                    <p class="field-err" id="m-photos-err" role="alert" data-photo-err hidden></p>
                    <ul class="photo-picks" data-photo-picks hidden></ul>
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
                            <p class="req-sev sev-{{ strtolower($m->severityWord()) }}">{{ $m->severityWord() }}</p>
                            @if (($several && ! $picked) || $bookings->isEmpty() || ($first && $m->room_id != $first->room_id))
                                <p class="req-room">{{ $m->room?->room_name ?? 'Room removed' }}</p>
                            @endif
                            @if ($m->images->isNotEmpty())
                                @php $nPhotos = $m->images->count(); @endphp
                                <ul class="req-photos" aria-label="{{ $nPhotos === 1 ? 'Your picture' : 'Your ' . $nPhotos . ' pictures' }}">
                                    @foreach ($m->images as $i => $photo)
                                        <li><a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Picture {{ $i + 1 }} of {{ $nPhotos }} (opens in a new tab)" loading="lazy" width="72" height="72"></a></li>
                                    @endforeach
                                </ul>
                            @endif
                            @if ($m->landlord_note)
                                <p class="reply"><b>{{ $landlordFirst($m->room?->owner?->name) ?? "Landlord's reply" }}:</b> {{ $m->landlord_note }}</p>
                            @endif
                            <span class="date">Sent {{ $m->submitted_at?->format('M j, Y') ?? 'earlier' }}@if ($m->status === 'Completed' && $m->resolved_at) · Done {{ $m->resolved_at->format('M j, Y') }}@endif</span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted">No requests yet. Anything broken or leaking? Tell {{ $who }} with Ask for a repair.</p>
            @endif
        </section>
    </div>
@endsection
