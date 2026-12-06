{{--
    "Ending early" on the contract page (#ending). Ported from repair-reports/contracts (mutual confirmation) with the
    notice period from feature/lease-admin-update; rules in App\Support\Terminations.
    Needs $contract, $party ('tenant' | 'landlord' | null for admins), $ending (see ContractController::show).
    Never printed (no-print): the paper contract shows the notice rule in section 2.
--}}
@php
    $T = \App\Support\Terminations::class;
    $fmt = fn ($d) => $d?->format('M j, Y');
    $other = $party === 'tenant' ? ($landlord?->name ?? 'the landlord') : ($tenant?->name ?? 'the tenant');
    $askedBy = $contract->termination_requested_by === 'tenant' ? ($tenant?->name ?? 'The tenant') : ($landlord?->name ?? 'The landlord');
    $groundLabel = $contract->termination_ground ? ($T::GROUNDS[$contract->termination_ground] ?? null) : null;
    $needsTenant = $contract->termination_requested_by === 'landlord' && $contract->termination_ground === 'tenant_agrees';
@endphp
<section class="ending no-print" id="ending" aria-labelledby="ending-h">
    <h2 id="ending-h">Ending the contract early</h2>

    @if ($contract->status !== 'Active' && $contract->terminated_at)
        <p class="end-state">This contract ended early on <strong>{{ $fmt($contract->end_date) }}</strong>
            {{ $contract->terminated_by === 'both' ? 'because both sides agreed.' : 'after the notice period.' }}</p>
        @if ($groundLabel)<p class="end-reason"><b>Ground:</b> {{ $groundLabel }}</p>@endif
        @if ($contract->termination_reason)<p class="end-reason"><b>Reason given:</b> {{ $contract->termination_reason }}</p>@endif
        <p class="muted">Messages stay readable. Unpaid rent bills for after the last day were removed.</p>

    @elseif ($contract->termination_requested_at)
        <div class="end-box">
            <p class="end-state">
                @if ($T::isAgreed($contract))
                    Both sides agreed. The contract ends on <strong>{{ $fmt($ending['end']) }}</strong>.
                @elseif ($party && $contract->termination_requested_by === $party)
                    You asked to end it on <strong>{{ $fmt($contract->termination_end_date) }}</strong>. Waiting for {{ $other }} to confirm.
                    @if ($needsTenant) It ends only if they agree. @else If they do not, it ends on <strong>{{ $fmt($ending['auto']) }}</strong>, after the notice period. @endif
                @else
                    {{ $askedBy }} asked to end the contract on <strong>{{ $fmt($contract->termination_end_date) }}</strong>
                    (asked {{ $fmt($contract->termination_requested_at?->copy()->setTimezone('Asia/Manila')) }}).
                    @if ($needsTenant) It ends only if you agree. @else If nobody confirms, it ends on <strong>{{ $fmt($ending['auto']) }}</strong>, after the notice period. @endif
                @endif
            </p>
            @if ($groundLabel)<p class="end-reason"><b>Ground:</b> {{ $groundLabel }}</p>@endif
            @if ($contract->termination_reason)<p class="end-reason"><b>Reason:</b> {{ $contract->termination_reason }}</p>@endif
            @if ($contract->termination_requested_by === 'landlord' && ! $needsTenant)
                <p class="muted">Only a court can order a tenant to leave. A tenant who does not agree can talk to the barangay first.</p>
            @endif

            @if ($party && ! $T::isAgreed($contract))
                @if ($contract->termination_requested_by === $party)
                    <form method="POST" action="{{ route('contracts.termination.withdraw', $contract->tenant_id) }}">
                        @csrf
                        <button type="submit" class="btn-line">Withdraw my request</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('contracts.termination.confirm', $contract->tenant_id) }}" class="end-form">
                        @csrf
                        <label class="agree-check"><input type="checkbox" name="agree" value="1" required> I agree to end this contract on {{ $fmt($contract->termination_end_date) }}</label>
                        <button type="submit" class="print-btn">Confirm the end date</button>
                    </form>
                @endif
            @endif
        </div>

    @elseif ($party && $contract->status === 'Active')
        @if ($party === 'landlord')
            <p>You can end this contract before {{ $fmt($contract->end_date) }} only if {{ $other }} agrees, or for a reason the law allows (Rent Control Act, RA 9653).
                {{ ucfirst($other) }} is told and can confirm. Without a confirmation it ends on the day you pick, or {{ $ending['notice'] }} days after you ask if that is later. When you ask for the tenant's agreement, it ends only if they agree.</p>
        @else
            <p>You can end this contract before {{ $fmt($contract->end_date) }} with {{ $ending['notice'] }} days' notice. {{ ucfirst($other) }} is told and can confirm.
                If they do not confirm, the contract ends on the day you pick, or {{ $ending['notice'] }} days after you ask if that is later.</p>
        @endif
        <details class="end-ask" @if ($errors->hasAny(['last_day', 'reason', 'ground']) || ($msg ?? null) && ($isErr ?? false)) open @endif>
            <summary>Ask to end the contract</summary>
            <form method="POST" action="{{ route('contracts.termination.request', $contract->tenant_id) }}" class="end-form" novalidate>
                @csrf
                @if ($party === 'landlord')
                    <label for="end_ground">Why do you want to end it?</label>
                    <select id="end_ground" name="ground" required aria-describedby="end_ground_hint @error('ground') end_ground_err @enderror" @error('ground') aria-invalid="true" @enderror>
                        <option value="">Choose a reason</option>
                        @foreach ($T::GROUNDS as $key => $label)
                            <option value="{{ $key }}" @selected(old('ground') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="muted" id="end_ground_hint">These are the reasons the law allows. If you need the room back, the tenant gets 3 months' notice.</p>
                    @error('ground')<p class="f-err" id="end_ground_err">{{ $message }}</p>@enderror
                @endif
                <label for="end_last_day">Last day</label>
                <input id="end_last_day" type="date" name="last_day" required min="{{ $ending['min'] }}" max="{{ $ending['max'] }}" value="{{ old('last_day', $ending['suggested']) }}" aria-describedby="end_day_hint @error('last_day') end_day_err @enderror" @error('last_day') aria-invalid="true" @enderror>
                <p class="muted" id="end_day_hint">With {{ $ending['notice'] }} days' notice, the earliest day it ends without a confirmation is {{ $fmt(\Carbon\Carbon::parse($ending['suggested'])) }}.</p>
                @error('last_day')<p class="f-err" id="end_day_err">{{ $message }}</p>@enderror
                <label for="end_reason">{{ $party === 'landlord' ? 'Details for the tenant' : 'Why?' }}</label>
                <textarea id="end_reason" name="reason" rows="3" minlength="{{ $T::REASON_MIN }}" maxlength="{{ $T::REASON_MAX }}" required @error('reason') aria-invalid="true" aria-describedby="end_reason_err" @enderror>{{ old('reason') }}</textarea>
                @error('reason')<p class="f-err" id="end_reason_err">{{ $message }}</p>@enderror
                <button type="submit" class="print-btn">Send request</button>
            </form>
        </details>

    @else
        <p class="muted">No request to end this contract early.</p>
    @endif
</section>
