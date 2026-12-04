{{--
    Shared contract-builder fields for the landlord's default format and per-tenancy edits.
    All required choices have an explicit "none/zero" option where that is a valid agreement.
--}}
@use('App\Support\ContractDefaults')
@php
    $depositMonthsValue = $terms['deposit_months'] ?? null;
    $advanceValue = $terms['advance_months'] ?? null;
    $earlyDaysValue = $terms['early_payment_days'] ?? null;
    $graceDaysValue = $terms['grace_period_days'] ?? null;
    $rentForPreview = (float) ($terms['monthly_rent'] ?? 0);
@endphp

<h2>Repairs and damages</h2>
<div class="field">
    <label for="repairs_policy">Who pays for repairs and damages?</label>
    <select id="repairs_policy" name="repairs_policy" required class="{{ $errors->has('repairs_policy') ? 'is-bad' : '' }}">
        @foreach (ContractDefaults::REPAIRS as $key => $label)
            <option value="{{ $key }}" @selected(old('repairs_policy', $terms['repairs_policy']) === $key)>{{ $label }}</option>
        @endforeach
    </select>
    @error('repairs_policy')<p class="f-err">{{ $message }}</p>@enderror
</div>

<h2>Rent, advance and security deposit</h2>
<p class="c-hint">Regular monthly rent is set for the room or this individual contract. These choices are separate: advance rent is credited to named rental months; a security deposit is held for documented obligations.</p>
<div class="row3">
    <div class="field">
        <label for="advance_months">Advance rent required <span aria-hidden="true">*</span></label>
        <select id="advance_months" name="advance_months" required class="{{ $errors->has('advance_months') ? 'is-bad' : '' }}">
            <option value="" @selected(old('advance_months', $advanceValue) === null || old('advance_months', $advanceValue) === '') disabled>Choose months</option>
            @foreach (range(0, 12) as $months)
                <option value="{{ $months }}" @selected((string) old('advance_months', $advanceValue) === (string) $months)>{{ $months === 0 ? 'No advance rent' : $months . ' month' . ($months === 1 ? '' : 's') }}</option>
            @endforeach
        </select>
        <small>Enter how many months are collected before occupancy; the agreement should identify which months this covers.</small>
        @error('advance_months')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="deposit_months">Security deposit <span aria-hidden="true">*</span></label>
        <select id="deposit_months" name="deposit_months" required data-deposit-months data-rent="{{ $rentForPreview }}" class="{{ $errors->has('deposit_months') ? 'is-bad' : '' }}">
            <option value="" @selected(old('deposit_months', $depositMonthsValue) === null || old('deposit_months', $depositMonthsValue) === '') disabled>Choose months</option>
            @foreach (range(0, 12) as $months)
                <option value="{{ $months }}" @selected((string) old('deposit_months', $depositMonthsValue) === (string) $months)>{{ $months === 0 ? 'No security deposit' : $months . ' month' . ($months === 1 ? '' : 's') }}</option>
            @endforeach
        </select>
        <small data-deposit-estimate>{{ $depositMonthsValue !== null && $rentForPreview > 0 ? 'Calculated from this rent: ₱' . number_format($rentForPreview * (int) $depositMonthsValue, 2) : 'Amount is calculated from the monthly rent when the contract is created.' }}</small>
        @error('deposit_months')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="deposit_return_days">Deposit accounting deadline <span aria-hidden="true">*</span></label>
        <select id="deposit_return_days" name="deposit_return_days" required class="{{ $errors->has('deposit_return_days') ? 'is-bad' : '' }}">
            <option value="" @selected(old('deposit_return_days', $terms['deposit_return_days'] ?? null) === null || old('deposit_return_days', $terms['deposit_return_days'] ?? null) === '') disabled>Choose days</option>
            @foreach ([15, 30, 45, 60] as $days)
                <option value="{{ $days }}" @selected((string) old('deposit_return_days', $terms['deposit_return_days'] ?? null) === (string) $days)>{{ $days }} days after move-out accounting</option>
            @endforeach
        </select>
        @error('deposit_return_days')<p class="f-err">{{ $message }}</p>@enderror
    </div>
</div>
<div class="field legal-note" role="note">
    <strong>Check local rules before saving.</strong> Philippine Rent Control Act rules can limit advance rent and deposits for covered units. This form records the landlord's choice; it does not determine legal coverage or certify that a chosen amount is lawful.
</div>

<h2>Rent due date and late-payment plan</h2>
<div class="row3">
    <div class="field">
        <label for="early_payment_days">Allow rent to be paid up to this many days early <span aria-hidden="true">*</span></label>
        <input id="early_payment_days" type="number" name="early_payment_days" min="0" max="30" step="1" required value="{{ old('early_payment_days', $earlyDaysValue) }}" placeholder="e.g. 7" class="{{ $errors->has('early_payment_days') ? 'is-bad' : '' }}">
        <small>0 means payment is accepted on the due date only.</small>
        @error('early_payment_days')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="grace_period_days">Grace period after rent is due <span aria-hidden="true">*</span></label>
        <input id="grace_period_days" type="number" name="grace_period_days" min="0" max="15" step="1" required value="{{ old('grace_period_days', $graceDaysValue) }}" placeholder="e.g. 5" class="{{ $errors->has('grace_period_days') ? 'is-bad' : '' }}">
        <small>After this period the rent is overdue under the agreement.</small>
        @error('grace_period_days')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="termination_notice_days">Written notice for requested early termination <span aria-hidden="true">*</span></label>
        <select id="termination_notice_days" name="termination_notice_days" required class="{{ $errors->has('termination_notice_days') ? 'is-bad' : '' }}">
            <option value="" @selected(old('termination_notice_days', $terms['termination_notice_days'] ?? null) === null || old('termination_notice_days', $terms['termination_notice_days'] ?? null) === '') disabled>Choose days</option>
            @foreach ([30, 60, 90] as $days)
                <option value="{{ $days }}" @selected((string) old('termination_notice_days', $terms['termination_notice_days'] ?? null) === (string) $days)>{{ $days }} days</option>
            @endforeach
        </select>
        @error('termination_notice_days')<p class="f-err">{{ $message }}</p>@enderror
    </div>
</div>
<div class="row3">
    <div class="field">
        <label for="late_fee_type">Late charge after the grace period <span aria-hidden="true">*</span></label>
        <select id="late_fee_type" name="late_fee_type" required class="{{ $errors->has('late_fee_type') ? 'is-bad' : '' }}">
            <option value="" disabled @selected(old('late_fee_type', $terms['late_fee_type'] ?? null) === null || old('late_fee_type', $terms['late_fee_type'] ?? null) === '')>Choose a late-charge policy</option>
            @foreach (['none' => 'No late charge', 'fixed' => 'Fixed peso amount', 'percent' => 'Percentage of monthly rent'] as $key => $label)
                <option value="{{ $key }}" @selected(old('late_fee_type', $terms['late_fee_type'] ?? null) === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @error('late_fee_type')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="late_fee_value">Late-charge amount <span class="c-hint">(₱ or % according to choice)</span></label>
        <input id="late_fee_value" type="number" name="late_fee_value" min="0" max="100000" step="0.01" value="{{ old('late_fee_value', $terms['late_fee_value'] ?? 0) }}" class="{{ $errors->has('late_fee_value') ? 'is-bad' : '' }}">
        <small>Leave at 0 when “No late charge” is selected. Review any fee for legal compliance before using it.</small>
        @error('late_fee_value')<p class="f-err">{{ $message }}</p>@enderror
    </div>
</div>
<p class="c-hint">Late-payment process: send a reminder at the due date, then a written overdue notice after the agreed grace period. The landlord and tenant can document a payment plan. Any further remedy must follow applicable law; no lockout or utility shutoff is authorized by this contract text.</p>

<h2>Utilities</h2>
<div class="field">
    <label for="utilities_note">How utilities are measured, split, and paid</label>
    <input id="utilities_note" type="text" name="utilities_note" maxlength="255" value="{{ old('utilities_note', $terms['utilities_note']) }}" placeholder="e.g. Electricity is sub-metered and billed monthly." class="{{ $errors->has('utilities_note') ? 'is-bad' : '' }}">
    @error('utilities_note')<p class="f-err">{{ $message }}</p>@enderror
</div>

<h2>Additional terms</h2>
<div class="field">
    <label for="terms">Add or edit terms, one item per line</label>
    <textarea id="terms" name="terms" maxlength="{{ ContractDefaults::MAX_CHARS }}" class="{{ $errors->has('terms') ? 'is-bad' : '' }}">{{ old('terms', ContractDefaults::toText($terms['terms'])) }}</textarea>
    <p class="c-hint">Up to {{ ContractDefaults::MAX_LINES }} lines. Core payment, deposit, notice and maintenance terms are generated from the separate fields above.</p>
    @error('terms')<p class="f-err">{{ $message }}</p>@enderror
</div>

<h2>House rules</h2>
<div class="field">
    <label for="house_rules">One rule per line</label>
    <textarea id="house_rules" name="house_rules" maxlength="{{ ContractDefaults::MAX_CHARS }}" class="{{ $errors->has('house_rules') ? 'is-bad' : '' }}">{{ old('house_rules', ContractDefaults::toText($terms['house_rules'])) }}</textarea>
    <p class="c-hint">Up to {{ ContractDefaults::MAX_LINES }} lines. State clear, practical rules for shared living.</p>
    @error('house_rules')<p class="f-err">{{ $message }}</p>@enderror
</div>

@push('head')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const select = document.querySelector('[data-deposit-months]');
    const output = document.querySelector('[data-deposit-estimate]');
    if (!select || !output) return;
    const money = new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP' });
    const update = () => {
        const months = Number(select.value);
        const rent = Number(select.dataset.rent || 0);
        output.textContent = rent > 0 && select.value !== ''
            ? `Calculated from this rent: ${money.format(rent * months)}`
            : 'Amount is calculated from the monthly rent when the contract is created.';
    };
    select.addEventListener('change', update);
});
</script>
@endpush
