@extends('tenant.layout', ['js' => 'resources/js/checklist.js'])

@section('title', 'Move-in checklist · RSYNC')

{{--
    Move-in checklist (Phase B, adviser item 5). Both sides fill it in on move-in day; the tenant sends it (then it is
    locked), the landlord acknowledges it. Photos are private (ChecklistController::photo). All text is escaped.
--}}
@php
    $room = $contract->room;
    $code = \App\Models\Tenancy::code($contract->tenant_id);
    $isTenant = $party === 'tenant';
    $other = $isTenant ? $landlordFirst : $tenantFirst;
    $items = $list ? $list->items->groupBy('area') : collect();
    $open = $list ? $list->items->whereNull('condition')->count() : 0;
    $maxPhotos = \App\Models\MoveInChecklist::MAX_PHOTOS;
    $when = fn ($t) => $t?->copy()->setTimezone('Asia/Manila')->format('M j, Y \a\t g:i A');
@endphp

@section('page')
    <a class="ck-back" href="{{ $isTenant ? route('tenant.dashboard', ['room' => $contract->tenant_id]) : route('landlord.tenants') }}"><i class="bx bx-chevron-left" aria-hidden="true"></i>{{ $isTenant ? 'My room' : 'Tenants' }}</a>
    <div class="ck-head">
        <div>
            <h1>Move-in checklist</h1>
            <p>{{ $room?->room_name }} · {{ $isTenant ? 'Landlord: ' . ($room?->owner?->name ?? 'not named') : 'Tenant: ' . ($contract->user?->name ?? 'not named') }} · Contract {{ $code }}</p>
        </div>
        <a class="btn btn-line" href="{{ route('contracts.show', $contract->tenant_id) }}"><i class="bx bx-file" aria-hidden="true"></i>View contract</a>
    </div>

    @if (! empty($msg))
        <p class="ck-status {{ $isErr ? 'wait' : 'ok' }}" role="{{ $isErr ? 'alert' : 'status' }}"><i class="bx {{ $isErr ? 'bx-error-circle' : 'bx-check-circle' }}" aria-hidden="true"></i><span>{{ $msg }}</span></p>
    @endif

    @if (! $list)
        <p class="ck-status"><i class="bx bx-info-circle" aria-hidden="true"></i><span>No move-in checklist was made for this contract. Without one, the room is taken as having been in good condition (contract section 8).</span></p>
    @elseif ($list->acknowledged_at)
        <p class="ck-status ok"><i class="bx bx-check-circle" aria-hidden="true"></i><span>Sent by {{ $isTenant ? 'you' : $tenantFirst }} on {{ $when($list->submitted_at) }} and acknowledged by {{ $isTenant ? $landlordFirst : 'you' }} on {{ $when($list->acknowledged_at) }}. This is the record used again at move-out.</span></p>
    @elseif ($list->submitted_at)
        <p class="ck-status wait"><i class="bx bx-time-five" aria-hidden="true"></i><span>Sent by {{ $isTenant ? 'you' : $tenantFirst }} on {{ $when($list->submitted_at) }}. {{ $isTenant ? 'Waiting for ' . $landlordFirst . ' to acknowledge it.' : 'Please check it and acknowledge it below.' }}</span></p>
    @else
        <p class="ck-status"><i class="bx bx-info-circle" aria-hidden="true"></i><span>Go through the room together on move-in day. For each item choose Good, Has damage or Missing, and add a note or up to {{ $maxPhotos }} pictures of anything that is not right. Both of you can fill it in. {{ $isTenant ? 'When it is right, you send it and it is locked.' : $tenantFirst . ' sends it when it is right; then it is locked.' }}</span></p>
    @endif

    @if ($list && $canEdit)
        <form method="POST" action="{{ route('checklists.save', $contract->tenant_id) }}" enctype="multipart/form-data" id="ck-form" data-checklist>
            @csrf
            @foreach (\App\Models\MoveInChecklist::AREAS as $area => [$areaLabel, $areaItems])
                <section class="card ck-area" aria-labelledby="area-{{ $area }}">
                    <h2 id="area-{{ $area }}">{{ $areaLabel }}</h2>
                    <ul class="ck-list">
                        @foreach ($items[$area] ?? [] as $item)
                            @php
                                $cond = old('condition.' . $item->item_key, $item->condition);
                                $left = $maxPhotos - $item->photos->count();
                            @endphp
                            <li id="item-{{ $item->item_key }}">
                                <h3>{{ $item->label }}</h3>
                                <fieldset class="ck-seg">
                                    <legend>Condition of {{ $item->label }}</legend>
                                    @foreach (\App\Models\MoveInChecklist::CONDITIONS as $ck => $cw)
                                        <label class="{{ $ck === 'good' ? '' : 'bad' }}"><input type="radio" name="condition[{{ $item->item_key }}]" value="{{ $ck }}" @checked($cond === $ck)>{{ $cw }}</label>
                                    @endforeach
                                </fieldset>
                                <div class="ck-extra">
                                    <div>
                                        <label class="flabel" for="note-{{ $item->item_key }}">Note <span class="muted">(optional)</span></label>
                                        <input type="text" id="note-{{ $item->item_key }}" name="note[{{ $item->item_key }}]" maxlength="500" value="{{ old('note.' . $item->item_key, $item->note) }}" placeholder="For example: small stain near the window">
                                    </div>
                                    <div>
                                        @if ($left > 0)
                                            <label class="flabel" for="photos-{{ $item->item_key }}">Pictures <span class="muted">(up to {{ $left }} more)</span></label>
                                            <input type="file" id="photos-{{ $item->item_key }}" name="photos[{{ $item->item_key }}][]" accept="image/jpeg,image/png,image/webp" multiple data-ck-photos data-max="{{ $left }}">
                                        @else
                                            <p class="muted">{{ $maxPhotos }} pictures added (the most for one item).</p>
                                        @endif
                                    </div>
                                    @if ($item->photos->isNotEmpty())
                                        <ul class="ck-photos" aria-label="Pictures of {{ $item->label }}">
                                            @foreach ($item->photos as $i => $photo)
                                                <li>
                                                    <a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Picture {{ $i + 1 }} of {{ $item->label }} (opens in a new tab)" width="88" height="66" loading="lazy"></a>
                                                    <button type="submit" form="del-photo-{{ $photo->id }}">Remove<span class="sr"> picture {{ $i + 1 }} of {{ $item->label }}</span></button>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($item->updated_by)
                                        <p class="ck-read">Last changed by {{ $item->updated_by === $party ? 'you' : ($item->updated_by === 'tenant' ? $tenantFirst : $landlordFirst) }}.</p>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            <div class="ck-bar">
                <button type="submit" class="btn btn-dark">Save checklist</button>
                <span class="muted">{{ $open === 0 ? 'Every item has a condition.' : $open . ' ' . ($open === 1 ? 'item has' : 'items have') . ' no condition yet.' }}</span>
            </div>
        </form>

        {{-- Remove-photo forms live outside the main form (forms cannot be nested); the buttons above use form="…". --}}
        @foreach ($list->items as $item)
            @foreach ($item->photos as $photo)
                <form method="POST" action="{{ route('checklists.photos.delete', $photo->id) }}" id="del-photo-{{ $photo->id }}" hidden>@csrf</form>
            @endforeach
        @endforeach

        @if ($isTenant)
            <section class="card ck-area" aria-labelledby="send-h">
                <h2 id="send-h">Send the checklist</h2>
                <p class="card-lead">Save first. When everything is right, send it to {{ $landlordFirst }}. After that neither of you can change it.</p>
                <form method="POST" action="{{ route('checklists.submit', $contract->tenant_id) }}">
                    @csrf
                    <label class="ck-tick"><input type="checkbox" name="confirm" value="1" required><span>I checked the room with {{ $landlordFirst }} and this checklist is right.</span></label>
                    <button type="submit" class="btn btn-amber">Send checklist</button>
                </form>
            </section>
        @endif
    @elseif ($list)
        @foreach (\App\Models\MoveInChecklist::AREAS as $area => [$areaLabel, $areaItems])
            <section class="card ck-area" aria-labelledby="area-{{ $area }}">
                <h2 id="area-{{ $area }}">{{ $areaLabel }}</h2>
                <ul class="ck-list">
                    @foreach ($items[$area] ?? [] as $item)
                        <li>
                            <h3>{{ $item->label }}</h3>
                            <span class="ck-cond {{ $item->condition ?? 'none' }}">{{ $item->conditionWord() }}</span>
                            @if ($item->note)<p class="ck-read">{{ $item->note }}</p>@endif
                            @if ($item->photos->isNotEmpty())
                                <ul class="ck-photos" aria-label="Pictures of {{ $item->label }}">
                                    @foreach ($item->photos as $i => $photo)
                                        <li><a href="{{ $photo->url() }}" target="_blank" rel="noopener"><img src="{{ $photo->url() }}" alt="Picture {{ $i + 1 }} of {{ $item->label }} (opens in a new tab)" width="88" height="66" loading="lazy"></a></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        @if ($list->landlord_note)
            <section class="card ck-area" aria-labelledby="ln-h"><h2 id="ln-h">Note from {{ $isTenant ? $landlordFirst : 'you' }}</h2><p>{{ $list->landlord_note }}</p></section>
        @endif

        @if (! $isTenant && $list->submitted_at && ! $list->acknowledged_at)
            <section class="card ck-area" aria-labelledby="ack-h">
                <h2 id="ack-h">Acknowledge the checklist</h2>
                <p class="card-lead">You agree this is how the room was on move-in day. Anything on this list is not charged to {{ $tenantFirst }} at move-out.</p>
                <form method="POST" action="{{ route('checklists.acknowledge', $contract->tenant_id) }}">
                    @csrf
                    <div class="field">
                        <label for="landlord_note">Note to {{ $tenantFirst }} <span class="muted">(optional)</span></label>
                        <textarea id="landlord_note" name="landlord_note" rows="3" maxlength="1000"></textarea>
                    </div>
                    <button type="submit" class="btn btn-dark">Acknowledge</button>
                </form>
            </section>
        @endif
    @endif
@endsection
