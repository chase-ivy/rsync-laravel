@extends('tenant.layout')

@section('title', 'Maintenance request · RSYNC')

@section('page')
    <div class="sec-head">
        <h2>Maintenance request</h2>
        <p>Tell your landlord what needs fixing.</p>
    </div>

    <div class="narrow">
        @if ($bookings->isEmpty())
            <div class="card empty">
                <i class="bx bx-wrench" aria-hidden="true"></i>
                <p>You can request maintenance once you are renting a room.</p>
            </div>
        @else
            <form class="card form" method="POST" action="{{ route('tenant.maintenance.store') }}" enctype="multipart/form-data">
                @csrf
                <h3 class="card-title">Report a problem</h3>
                <div class="field">
                    <label for="m-room">Room</label>
                    <select id="m-room" name="room_id" required>
                        @foreach ($bookings as $b)
                            <option value="{{ $b->room_id }}" @selected(old('room_id') == $b->room_id)>{{ $b->room->room_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="m-desc">What needs fixing?</label>
                    <textarea id="m-desc" name="description" rows="4" maxlength="1000" required placeholder="e.g. The bathroom faucet is leaking">{{ old('description') }}</textarea>
                </div>
                <div class="field">
                    <label for="m-photo">Add a photo (optional)</label>
                    <input id="m-photo" type="file" name="photo" accept="image/jpeg,image/png,image/webp">
                    <small>JPG, PNG, or WebP · maximum 2 MB. Only you, your landlord, and the RSYNC admin can view it.</small>
                </div>
                <button type="submit" class="btn btn-ink btn-block">Send request</button>
            </form>
            <p class="more"><a href="{{ route('tenant.repairs') }}">See your repairs and the landlord's replies</a></p>
        @endif
    </div>
@endsection
