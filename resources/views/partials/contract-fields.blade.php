{{--
    Contract terms fields, shared by the landlord's Contract page and "Edit contract".
    Needs $terms (see ContractDefaults::terms()). After a failed save, old() keeps what was typed.
    $suggest = true (Contract format page): a choice the landlord never made shows the suggested value
    (ContractDefaults::SUGGESTED); on Edit contract an older contract keeps "Not stated" so saving changes nothing by itself.
    Ported in this merge: payment and deposit controls (feature/lease-admin-update, Zhoul09) and detailed repair
    terms (repair-reports/contracts, 20237789).
--}}
@use('App\Support\ContractDefaults')
@php
    $suggest = $suggest ?? false;
    $val = function (string $key) use ($terms, $suggest) {
        $v = $terms[$key] ?? null;
        if ($v === null && $suggest) {
            $v = ContractDefaults::SUGGESTED[$key] ?? null;
        }

        return old($key, $v === null ? '' : (string) (is_float($v) && $v == floor($v) ? (int) $v : $v));
    };
    $depositValue = $terms['deposit'] !== null ? (string) $terms['deposit'] : '';
    $months = fn (int $n) => $n === 0 ? 'None' : ($n === 1 ? '1 month of rent' : $n . ' months of rent');
    $days = fn (int $n) => $n === 1 ? '1 day' : $n . ' days';
    $repairTerms = ContractDefaults::repairTerms($terms['repair_terms'] ?? null);
    $err = fn (string $k) => $errors->has($k) ? 'is-bad' : '';
    // Phase B (2A form): the same checks as the server (App\Support\ContractLimits), shown under the field while
    // typing by resources/js/contract-format.js. $rents = the per-person rent of each room this format is for
    // (the landlord's rooms; on Edit contract, the rent field itself). The server still decides.
    $rents = $rents ?? [];
    $live = fn (string $k) => '<p class="c-live" data-live-for="' . $k . '" role="status" hidden></p>';
@endphp

<div data-contract-format
     data-max-rent="{{ (float) config('rent_control.max_rent') }}"
     data-max-advance="{{ (int) config('rent_control.max_advance_months') }}"
     data-max-deposit="{{ (int) config('rent_control.max_deposit_months') }}"
     data-late-cap="{{ (float) config('rent_control.late_fee_cap_percent') }}"
     data-rents='@json(array_values($rents))'>

<section class="c-sec" aria-labelledby="sec-money">
<h2 id="sec-money">Money</h2>
<p class="c-lead">Shown on the contract under Rent and advance, Deposit, and Late charge.</p>
@php
    $maxRent = '₱' . number_format((float) config('rent_control.max_rent'));
    $lateCap = rtrim(rtrim(number_format((float) config('rent_control.late_fee_cap_percent'), 2), '0'), '.') . '%';
@endphp
<div class="c-law" role="note">
    <i class="bx bx-info-circle" aria-hidden="true"></i>
    <p><b>The law on advance and deposit.</b> For rent of {{ $maxRent }} a month or less (Rent Control Act, RA 9653), you may ask for at most
        {{ config('rent_control.max_advance_months') }} month of advance rent and {{ config('rent_control.max_deposit_months') }} months of deposit.
        @isset($coverage)@if ($coverage['all'] > 0) This covers {{ $coverage['covered'] }} of your {{ $coverage['all'] }} {{ $coverage['all'] === 1 ? 'room' : 'rooms' }}.@endif @endisset
        A late charge can be at most {{ $lateCap }} of the month's rent. Saving is blocked above these limits.</p>
</div>
<div class="row3">
    <div class="field">
        <label for="advance_months">Advance rent</label>
        <select id="advance_months" name="advance_months" class="{{ $err('advance_months') }}">
            <option value="" @selected($val('advance_months') === '')>Not stated</option>
            @foreach (ContractDefaults::MONTH_CHOICES as $n)
                <option value="{{ $n }}" @selected($val('advance_months') === (string) $n)>{{ $months($n) }}</option>
            @endforeach
        </select>
        <p class="c-hint">Counts as rent for the first month(s). It is not a deposit.</p>
        @error('advance_months')<p class="f-err">{{ $message }}</p>@enderror
        {!! $live('advance_months') !!}
    </div>
    <div class="field">
        <label for="deposit_months">Security deposit</label>
        <select id="deposit_months" name="deposit_months" aria-describedby="deposit_hint" class="{{ $err('deposit_months') }}">
            <option value="" @selected($val('deposit_months') === '')>A fixed amount (type it below)</option>
            @foreach (ContractDefaults::MONTH_CHOICES as $n)
                <option value="{{ $n }}" @selected($val('deposit_months') === (string) $n)>{{ $months($n) }}</option>
            @endforeach
        </select>
        <p class="c-hint" id="deposit_hint">In months: the amount is worked out from each contract's rent.</p>
        @error('deposit_months')<p class="f-err">{{ $message }}</p>@enderror
        {!! $live('deposit_months') !!}
    </div>
    <div class="field">
        <label for="deposit">Fixed deposit amount (₱)</label>
        <input id="deposit" type="number" name="deposit" min="0" step="0.01" inputmode="decimal" value="{{ old('deposit', $depositValue) }}" placeholder="e.g. 3500" class="{{ $err('deposit') }}">
        <p class="c-hint">Only used when the deposit is a fixed amount.</p>
        @error('deposit')<p class="f-err">{{ $message }}</p>@enderror
        {!! $live('deposit') !!}
    </div>
    <div class="field">
        <label for="deposit_return_days">Deposit returned within</label>
        <select id="deposit_return_days" name="deposit_return_days" class="{{ $err('deposit_return_days') }}">
            <option value="" @selected($val('deposit_return_days') === '')>Not stated</option>
            @foreach (ContractDefaults::DEPOSIT_RETURN_DAYS as $n)
                <option value="{{ $n }}" @selected($val('deposit_return_days') === (string) $n)>{{ $days($n) }} after move-out</option>
            @endforeach
        </select>
        @error('deposit_return_days')<p class="f-err">{{ $message }}</p>@enderror
        {!! $live('deposit_return_days') !!}
    </div>
    <div class="field">
        <label for="early_payment_days">Rent can be paid early</label>
        <select id="early_payment_days" name="early_payment_days" class="{{ $err('early_payment_days') }}">
            <option value="" @selected($val('early_payment_days') === '')>Not stated</option>
            @foreach (ContractDefaults::EARLY_DAYS as $n)
                <option value="{{ $n }}" @selected($val('early_payment_days') === (string) $n)>{{ $n === 0 ? 'Only on the due day' : 'Up to ' . $days($n) . ' before' }}</option>
            @endforeach
        </select>
        @error('early_payment_days')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="grace_period_days">Grace period</label>
        <select id="grace_period_days" name="grace_period_days" class="{{ $err('grace_period_days') }}">
            <option value="" @selected($val('grace_period_days') === '')>Not stated</option>
            @foreach (ContractDefaults::GRACE_DAYS as $n)
                <option value="{{ $n }}" @selected($val('grace_period_days') === (string) $n)>{{ $n === 0 ? 'None' : $days($n) . ' after the due day' }}</option>
            @endforeach
        </select>
        @error('grace_period_days')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="late_fee_type">Late charge</label>
        <select id="late_fee_type" name="late_fee_type" class="{{ $err('late_fee_type') }}">
            <option value="" @selected($val('late_fee_type') === '')>Not stated</option>
            @foreach (ContractDefaults::LATE_FEE_TYPES as $key => $label)
                <option value="{{ $key }}" @selected($val('late_fee_type') === $key)>{{ $label }}</option>
            @endforeach
        </select>
        @error('late_fee_type')<p class="f-err">{{ $message }}</p>@enderror
    </div>
    <div class="field">
        <label for="late_fee_value">Late charge amount (₱ or %)</label>
        <input id="late_fee_value" type="number" name="late_fee_value" min="0" step="0.01" inputmode="decimal" value="{{ $val('late_fee_value') === '0' ? '' : $val('late_fee_value') }}" placeholder="e.g. 100, or 5 for 5%" class="{{ $err('late_fee_value') }}">
        <p class="c-hint">Charged once, after the grace period. At most {{ $lateCap }} of the month's rent. Leave empty for no late charge.</p>
        @error('late_fee_value')<p class="f-err">{{ $message }}</p>@enderror
        {!! $live('late_fee_value') !!}
    </div>
</div>
</section>

<section class="c-sec" aria-labelledby="sec-util">
<h2 id="sec-util">Utilities and house rules</h2>
<p class="c-lead">Which utilities are included comes from each room's listing. Add anything the tenant should know here.</p>
<div class="field">
    <label for="utilities_note">Utilities note <span class="c-opt">(optional)</span></label>
    <input id="utilities_note" type="text" name="utilities_note" maxlength="255" value="{{ old('utilities_note', $terms['utilities_note']) }}" placeholder="e.g. Electricity is sub-metered and paid monthly." class="{{ $err('utilities_note') }}">
    @error('utilities_note')<p class="f-err">{{ $message }}</p>@enderror
</div>

<div class="field">
    <label for="house_rules">House rules <span class="c-opt">(one rule per line)</span></label>
    <textarea id="house_rules" name="house_rules" maxlength="{{ ContractDefaults::MAX_CHARS }}" class="{{ $err('house_rules') }}">{{ old('house_rules', ContractDefaults::toText($terms['house_rules'])) }}</textarea>
    <p class="c-hint">Up to {{ ContractDefaults::MAX_LINES }} lines, for example quiet hours, visitors, curfew and cooking.</p>
    @error('house_rules')<p class="f-err">{{ $message }}</p>@enderror
</div>
</section>

<section class="c-sec" aria-labelledby="sec-rep">
<h2 id="sec-rep">Repairs and damage</h2>
<p class="c-lead">Every contract shows the standard who-pays table (you pay for repairs and normal wear, the tenant pays for damage they cause). Choose the sentence on top of it, and change the detailed wording only if you need to.</p>
<div class="field">
    <label for="repairs_policy">Who pays for repairs and damages?</label>
    <select id="repairs_policy" name="repairs_policy" required class="{{ $err('repairs_policy') }}">
        @foreach (ContractDefaults::REPAIRS as $key => $label)
            <option value="{{ $key }}" @selected(old('repairs_policy', $terms['repairs_policy']) === $key)>{{ $label }}</option>
        @endforeach
    </select>
    @error('repairs_policy')<p class="f-err">{{ $message }}</p>@enderror
</div>
<details class="c-more" @if ($errors->has('repair_terms.*')) open @endif>
    <summary>Your own repair wording&nbsp;<span class="c-opt">(optional, {{ count($repairTerms) }} parts)</span></summary>
    <p class="c-hint">These are printed on the contract under Repairs and damages. One item per line. The standard wording is filled in; change it to fit your place.</p>
    @foreach (ContractDefaults::REPAIR_TERM_TITLES as $key => $title)
        <div class="field">
            <label for="repair_terms_{{ $key }}">{{ $title }}</label>
            <textarea id="repair_terms_{{ $key }}" name="repair_terms[{{ $key }}]" rows="4" maxlength="{{ ContractDefaults::MAX_CHARS }}" class="c-small {{ $err('repair_terms.' . $key) }}">{{ old('repair_terms.' . $key, ContractDefaults::toText($repairTerms[$key])) }}</textarea>
            @error('repair_terms.' . $key)<p class="f-err">{{ $message }}</p>@enderror
        </div>
    @endforeach
</details>

<div class="field">
    <label for="terms">Other terms <span class="c-opt">(optional)</span></label>
    <textarea id="terms" name="terms" maxlength="{{ ContractDefaults::MAX_CHARS }}" class="{{ $err('terms') }}">{{ old('terms', ContractDefaults::toText($terms['terms'])) }}</textarea>
    <p class="c-hint">Up to {{ ContractDefaults::MAX_LINES }} lines. Blank lines are skipped. Each line becomes a numbered item on the contract.</p>
    @error('terms')<p class="f-err">{{ $message }}</p>@enderror
</div>

</section>

<section class="c-sec" aria-labelledby="sec-end">
<h2 id="sec-end">Ending the contract</h2>
<div class="field c-narrow">
    <label for="termination_notice_days">Written notice needed</label>
    <select id="termination_notice_days" name="termination_notice_days" aria-describedby="notice_hint" class="{{ $err('termination_notice_days') }}">
        <option value="" @selected($val('termination_notice_days') === '')>Not stated ({{ ContractDefaults::NOTICE_DAYS }} days)</option>
        @foreach (ContractDefaults::NOTICE_CHOICES as $n)
            <option value="{{ $n }}" @selected($val('termination_notice_days') === (string) $n)>{{ $n }} days</option>
        @endforeach
    </select>
    <p class="c-hint" id="notice_hint">Either side can ask to end the contract early on the contract page. If the other side does not confirm, it ends after this many days.</p>
    @error('termination_notice_days')<p class="f-err">{{ $message }}</p>@enderror
</div>

</section>
</div>
