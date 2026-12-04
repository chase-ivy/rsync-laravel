@extends('layouts.public', ['css' => 'resources/css/contract.css'])

@section('title', 'Contract ' . $code . ' · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500', 'icons' => false])
@endsection

@section('content')
@php
    $rent = (float) $terms['monthly_rent'];   // the rent saved on the contract (see Tenancy::contractTerms())
    $dash = '________________';
    $dueDay = $contract->start_date?->day;
    $lateFeeType = $terms['late_fee_type'] ?? null;
    $lateFeeValue = (float) ($terms['late_fee_value'] ?? 0);
    $advanceMonths = $terms['advance_months'] ?? null;
    $depositMonths = $terms['deposit_months'] ?? null;
    $earlyDays = $terms['early_payment_days'] ?? null;
    $graceDays = $terms['grace_period_days'] ?? null;
    $depositValue = $terms['deposit'] ?? null;
    $depositText = $depositMonths === null
        ? ($depositValue === null ? 'Not recorded in this contract copy' : '₱' . number_format((float) $depositValue, 2) . ' (month count not recorded)')
        : ((int) $depositMonths === 0 ? 'None' : (int) $depositMonths . ' month' . ((int) $depositMonths === 1 ? '' : 's') . ' · ₱' . number_format((float) ($depositValue ?? ($rent * (int) $depositMonths)), 2));
    $lateFeeText = match ($lateFeeType) {
        'fixed' => 'One-time late charge of ₱' . number_format($lateFeeValue, 2),
        'percent' => 'One-time late charge of ' . number_format($lateFeeValue, 2) . '% of monthly rent (₱' . number_format($rent * $lateFeeValue / 100, 2) . ')',
        'none' => 'No contractual late charge',
        default => 'Not recorded in this contract copy',
    };
@endphp

{{-- The bar and buttons are hidden when printing (see contract.css). --}}
<nav class="no-print">
    <span>RS<em>Y</em>NC</span>
    <div class="nav-actions">
        <a href="{{ route($backRoute) }}">{{ $backLabel ?? 'Back to Dashboard' }}</a>
        <button type="button" class="print-btn" onclick="window.print()">Print / Save as PDF</button>
    </div>
</nav>

@if (! empty($msg))<p class="flash no-print {{ ! empty($isErr) ? 'err' : '' }}">{{ $msg }}</p>@endif
@if ($errors->has('agree'))<p class="flash err no-print">{{ $errors->first('agree') }}</p>@endif

@if (! empty($preview))
    <p class="preview-note no-print">Sample preview of your contract format. Real contracts show the tenant's details and the dates you enter when assigning.</p>
@endif

<main class="paper">
    <header class="doc-head">
        <div class="brand">RS<em>Y</em>NC · Baguio City</div>
        <h1>Residential Lease Agreement</h1>
        <div class="doc-meta">
            <span>Contract No. <strong>{{ $code }}</strong></span>
            <span>Status: <strong>{{ $contract->status }}</strong></span>
            <span>Printed: {{ now()->format('F j, Y') }}</span>
        </div>
        <div class="doc-meta set-by">
            <span>Terms set by the landlord</span>
            @if ($contract->terms_updated_at)
                <span>Last updated on <strong>{{ $contract->terms_updated_at->format('F j, Y') }}</strong></span>
            @endif
        </div>
    </header>

    <p>This agreement is made between the <strong>Landlord</strong> and the <strong>Tenant</strong> named below for the rental of a room in a boarding house in Baguio City, Philippines.</p>

    <section class="parties">
        <div class="party">
            <h2>Landlord</h2>
            <dl>
                <dt>Name</dt><dd>{{ $landlord?->name ?? $dash }}</dd>
                <dt>Contact no.</dt><dd>{{ $landlord?->contact_number ?: $dash }}</dd>
                <dt>Email</dt><dd>{{ $landlord?->email ?? $dash }}</dd>
            </dl>
        </div>
        <div class="party">
            <h2>Tenant</h2>
            <dl>
                <dt>Name</dt><dd>{{ $tenant?->name ?? $dash }}</dd>
                <dt>Contact no.</dt><dd>{{ $tenant?->contact_number ?: $dash }}</dd>
                <dt>Email</dt><dd>{{ $tenant?->email ?? $dash }}</dd>
                <dt>Emergency contact</dt>
                <dd>
                    @if ($tenant?->emergency_contact_name)
                        {{ $tenant->emergency_contact_name }}@if ($tenant->emergency_contact_relationship) ({{ $tenant->emergency_contact_relationship }})@endif
                        @if ($tenant->emergency_contact_number) · {{ $tenant->emergency_contact_number }}@endif
                    @else
                        {{ $dash }}
                    @endif
                </dd>
            </dl>
        </div>
    </section>

    <section>
        <h2>1. The room</h2>
        <table class="terms">
            <tr><th>Room</th><td>{{ $room?->room_name ?? $dash }}</td></tr>
            <tr><th>Address</th><td>{{ $room?->address ?: $dash }}, Baguio City</td></tr>
            <tr><th>Maximum occupants</th><td>{{ (int) ($room?->max_occupants ?? 1) }} person{{ (int) ($room?->max_occupants ?? 1) === 1 ? '' : 's' }}</td></tr>
            @if ($room && $room->amenityList())
            <tr><th>Included amenities</th><td>{{ implode(', ', array_column($room->amenityList(), 0)) }}</td></tr>
            @endif
        </table>
    </section>

    <section>
        <h2>2. Lease term and monthly rent</h2>
        <table class="terms">
            <tr><th>Start date</th><td>{{ $contract->start_date?->format('F j, Y') ?? $dash }}</td></tr>
            <tr><th>End date</th><td>{{ $contract->end_date?->format('F j, Y') ?? $dash }}@if ($months) <span class="muted">(about {{ $months }} month{{ $months === 1 ? '' : 's' }})</span>@endif</td></tr>
            <tr><th>Monthly rent</th><td><strong>₱{{ number_format($rent, 2) }}</strong> per month</td></tr>
            <tr><th>Rent due day</th><td>On the {{ $dueDay ? \Illuminate\Support\Carbon::create(2026, 1, $dueDay)->format('jS') : 'agreed' }} day of each rental month{{ $dueDay ? ' (or the last day of a shorter month)' : '' }}</td></tr>
            <tr><th>Early payment window</th><td>{{ $earlyDays === null ? 'Not recorded in this contract copy' : 'Rent may be paid up to ' . (int) $earlyDays . ' day' . ((int) $earlyDays === 1 ? '' : 's') . ' before the due date.' }}</td></tr>
            <tr><th>Grace period</th><td>{{ $graceDays === null ? 'Not recorded in this contract copy' : (int) $graceDays . ' day' . ((int) $graceDays === 1 ? '' : 's') . ' after the due date before rent is treated as overdue under this agreement.' }}</td></tr>
            <tr><th>Late-payment charge</th><td>{{ $lateFeeText . ($lateFeeType !== null ? ' after the grace period. It does not compound.' : '') }}</td></tr>
            <tr><th>Requested early move-out</th><td>{{ $terms['termination_notice_days'] === null ? 'Notice period not recorded in this contract copy.' : 'The tenant should submit a written request at least ' . (int) $terms['termination_notice_days'] . ' days ahead. A request does not itself change the end date or waive rent; both parties should confirm any agreed change in writing. Mandatory legal termination rights remain unaffected.' }}</td></tr>
        </table>
    </section>

    <section>
        <h2>3. Advance rent and security deposit</h2>
        <table class="terms">
            <tr><th>Advance rent</th><td>{{ $advanceMonths === null ? 'Not recorded in this contract copy' : ((int) $advanceMonths === 0 ? 'None' : (int) $advanceMonths . ' month' . ((int) $advanceMonths === 1 ? '' : 's') . ' · ₱' . number_format($rent * (int) $advanceMonths, 2)) }}. Any advance is credited to the first rental month(s), unless a different written allocation is stated in the additional terms.</td></tr>
            <tr><th>Security deposit</th><td>{{ $depositText }}. It is separate from rent and is not automatically used for the final month.</td></tr>
            <tr><th>Deposit accounting</th><td>{{ $terms['deposit_return_days'] === null ? 'Deadline not recorded in this contract copy.' : 'Within ' . (int) $terms['deposit_return_days'] . ' days after move-out (or any shorter mandatory legal deadline), the landlord will provide an itemized accounting and return any undisputed balance, including interest if required by applicable law. A reasonable amount for a specifically identified pending utility bill may be held only as permitted by law, followed by a final accounting.' }}</td></tr>
            @if (filled($terms['utilities_note']))<tr><th>Utilities</th><td>{{ $terms['utilities_note'] }}</td></tr>@endif
        </table>
        <p class="muted">Deposit and advance limits can depend on current Philippine law and the unit's coverage. The parties should check applicable rules before signing.</p>
    </section>

    <section>
        <h2>4. Repairs and damages</h2>
        <p class="repairs">{{ \App\Support\ContractDefaults::repairsSentence($terms['repairs_policy']) }}</p>
    </section>

    <section>
        <h2>5. Additional terms</h2>
        @if ($terms['terms'])
            <ol class="rules">
                @foreach ($terms['terms'] as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
        @else
            <p class="muted">No additional terms.</p>
        @endif
    </section>

    <section>
        <h2>6. House rules</h2>
        @if ($terms['house_rules'])
            <ol class="rules">
                @foreach ($terms['house_rules'] as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
        @else
            <p class="muted">No house rules listed.</p>
        @endif
    </section>

    <p class="agree">By signing below, both parties confirm that they have read, understood and agreed to this agreement.</p>

    <section class="signatures">
        <div class="sign">
            <div class="line"></div>
            <div class="who">{{ $landlord?->name ?? 'Landlord' }}</div>
            <div class="role">Landlord · Signature over printed name</div>
            <div class="date">Date: ____________________</div>
        </div>
        <div class="sign">
            <div class="line"></div>
            <div class="who">{{ $tenant?->name ?? 'Tenant' }}</div>
            <div class="role">Tenant · Signature over printed name</div>
            <div class="date">Date: ____________________</div>
        </div>
    </section>

    {{-- The tenant's "I agree" (not on the sample preview). The accepted line is printed too. --}}
    @if (empty($preview))
    <section class="acceptance">
        <h2>Tenant's acceptance</h2>
        @if ($contract->isAccepted())
            <p class="accepted">Accepted by <strong>{{ $tenant?->name ?? 'the tenant' }}</strong> on <strong>{{ $contract->acceptedAtText() }}</strong> (Philippine time) in RSYNC.</p>
        @elseif (! empty($canAccept))
            <form method="POST" action="{{ route('contracts.accept', $contract->tenant_id) }}" class="accept-form no-print">
                @csrf
                <label class="agree-check">
                    <input type="checkbox" name="agree" value="1" required>
                    I have read and agree to this contract
                </label>
                <button type="submit" class="print-btn">Accept contract</button>
            </form>
            <p class="muted print-only">Not accepted in RSYNC yet.</p>
        @elseif ($contract->status === 'Active')
            <p class="waiting">Waiting for the tenant to accept.</p>
        @else
            <p class="muted">This contract was not accepted in RSYNC before it ended.</p>
        @endif
    </section>
    @endif

    <footer class="doc-foot">Generated by RSYNC from contract {{ $code }}. This is a draft template, not legal advice or a guarantee of compliance. Confirm current Philippine national and local requirements, including rent-control coverage and deposit/advance limits, with a qualified professional before signing.</footer>
</main>
@endsection
