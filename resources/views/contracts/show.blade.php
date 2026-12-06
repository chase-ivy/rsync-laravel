@extends('layouts.public', ['css' => 'resources/css/contract.css', 'js' => 'resources/js/public-nav.js'])

@section('title', 'Contract ' . $code . ' · RSYNC')

@section('fonts')
@include('partials.fonts', ['family' => 'Syne:wght@700;800&family=DM+Sans:wght@400;500;600;700'])
@endsection

{{--
    Contract page v2 (Phase B, adviser option 2A): one printable document. "The contract in short" box, then 12 plain
    numbered sections (research/contract-template.md) filled with the contract's SAVED terms (Tenancy::contractTerms():
    the copy saved on the contract, or the landlord's format for older contracts). A value that was never set shows
    "Not stated". The box is built from the same values as the sections, never typed by hand.
    The shared top bar is on screen only; the print shows the document alone (contract.css).
--}}
@section('content')
@php
    $CD = \App\Support\ContractDefaults::class;
    $NS = 'Not stated';
    $rent = (float) $terms['monthly_rent'];
    $peso = fn ($v) => '₱' . number_format((float) $v, (float) $v == floor((float) $v) ? 0 : 2);
    $peso2 = fn ($v) => '₱' . number_format((float) $v, 2);
    $days = fn (int $n) => $n === 1 ? '1 day' : $n . ' days';
    $monthsWord = fn (int $n) => $n === 1 ? '1 month' : $n . ' months';
    $ordinal = function (?int $n) {
        if (! $n) {
            return null;
        }
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n . $suffix;
    };
    $landlordName = $landlord?->name;
    $L = $landlordName ? (explode(' ', trim($landlordName))[0] ?: $landlordName) : 'The landlord';   // "Nora"
    $l = $landlordName ? $L : 'the landlord';
    $start = $contract->start_date;
    $end = $contract->end_date;
    $dueDay = $start ? (int) $start->format('j') : null;
    $early = $terms['early_payment_days'] ?? null;
    $grace = $terms['grace_period_days'] ?? null;
    $lateType = $terms['late_fee_type'] ?? null;
    $lateValue = (float) ($terms['late_fee_value'] ?? 0);
    $lateCapPct = \App\Support\ContractLimits::lateCapPercent();
    $lateAmount = match ($lateType) {
        'fixed' => $peso($lateValue),
        'percent' => rtrim(rtrim(number_format($lateValue, 2), '0'), '.') . '% of that month\'s rent' . ($rent > 0 ? ' (' . $peso($rent * $lateValue / 100) . ')' : ''),
        default => null,
    };
    $adv = $terms['advance_months'];
    $advAmount = $adv !== null ? $rent * (int) $adv : null;
    $deposit = $terms['deposit'];
    $depMonths = $terms['deposit_months'] ?? null;
    $noDeposit = $deposit === null && $depMonths === 0;
    $returnDays = $terms['deposit_return_days'] ?? null;
    $notice = (int) ($terms['termination_notice_days'] ?? 0) ?: $CD::NOTICE_DAYS;
    $moveIn = ($advAmount ?? 0) + ($deposit !== null ? (float) $deposit : 0);
    $included = $room ? array_column($room->utilityList(), 0) : [];
    $separate = $room && $room->hasUtilityAnswer() ? array_column($room->utilitiesNotIncluded(), 0) : [];
    $utilNote = filled($terms['utilities_note'] ?? null) ? $terms['utilities_note'] : null;
    $repairTerms = $CD::repairTerms($terms['repair_terms'] ?? null);
    $occupants = (int) ($room?->max_occupants ?? 1);
    $statusWord = match (true) {
        ! empty($preview) => 'Sample',
        $contract->status !== 'Active' => 'Ended',
        $contract->isAccepted() => 'Accepted',
        default => 'Waiting for the tenant to accept',
    };
    $backTo = $backLabel ?? (auth()->user()?->role === 'tenant' ? 'My room' : 'Tenants');
    $backUrl = ! empty($preview) ? route($backRoute) : (auth()->user()?->role === 'tenant' ? route('tenant.dashboard', ['room' => $contract->tenant_id]) : route('landlord.tenants'));
@endphp

@include('partials.public-nav', ['skipTo' => 'contract'])

<main class="cv-wrap" id="contract" tabindex="-1">
    <div class="cv-bar no-print">
        <a class="cv-back" href="{{ $backUrl }}"><i class="bx bx-chevron-left" aria-hidden="true"></i>{{ $backTo }}</a>
        <div class="cv-acts">
            @if (empty($preview) && $contract->status === 'Active')
                <a class="btn btn-line" href="{{ route('checklists.show', $contract->tenant_id) }}"><i class="bx bx-list-check" aria-hidden="true"></i>Move-in checklist</a>
            @endif
            <button type="button" class="btn btn-line" data-print><i class="bx bx-printer" aria-hidden="true"></i>Print or save as PDF</button>
        </div>
    </div>

    @if (! empty($msg))<p class="cv-flash no-print {{ ! empty($isErr) ? 'err' : '' }}" role="{{ ! empty($isErr) ? 'alert' : 'status' }}">{{ $msg }}</p>@endif
    @if ($errors->any())<p class="cv-flash err no-print" role="alert">{{ $errors->first() }}</p>@endif
    @if (! empty($preview))
        <p class="cv-flash warn no-print">Sample preview of your contract format. Real contracts show the tenant's details and the dates you enter when you add a tenant.</p>
    @endif

    <article class="cv-doc" aria-labelledby="cv-title">
        <header class="cv-top">
            <p class="brand">RS<em>Y</em>NC · Baguio City</p>
            <h1 id="cv-title">Boarding House Rental Agreement</h1>
            <p>Contract No. <b>{{ $code }}</b> · Status: <b>{{ $statusWord }}</b> · Printed {{ now('Asia/Manila')->format('F j, Y') }}</p>
            <p class="set-by">Terms set by the landlord @if ($contract->terms_updated_at)· Last updated on {{ $contract->terms_updated_at->format('F j, Y') }}@endif</p>
        </header>

        {{-- The contract in short: built from the same values as the sections below. --}}
        <section class="cv-sum" aria-labelledby="sum-h">
            <h2 id="sum-h">The contract in short</h2>
            <ul>
                <li><i class="bx bx-calendar" aria-hidden="true"></i><span>You rent <b>{{ $room?->room_name ?? $NS }}</b> from <b>{{ $start?->format('F j, Y') ?? $NS }}</b> to <b>{{ $end?->format('F j, Y') ?? $NS }}</b>.</span></li>
                <li><i class="bx bx-wallet" aria-hidden="true"></i><span>You pay <b>{{ $peso($rent) }} by the {{ $ordinal($dueDay) ?? '(day not stated)' }}</b> of each month.@if ($early !== null && $early > 0) You may pay up to {{ $days($early) }} early.@endif</span></li>
                <li><i class="bx bx-time-five" aria-hidden="true"></i><span>
                    @if ($lateType === null)
                        Paid late? Grace period and late charge: not stated.
                    @elseif ($lateType === 'none')
                        Paid late? There is no late charge.@if ($grace !== null && $grace > 0) Please still pay within {{ $days($grace) }}.@endif
                    @else
                        Paid late? There is no charge for {{ $grace !== null ? $days($grace) : 'the grace period (not stated)' }}. After that, a one-time late charge of <b>{{ $lateAmount }}</b>.
                    @endif
                </span></li>
                <li><i class="bx bx-key" aria-hidden="true"></i><span>
                    @if ($adv === null && $deposit === null && ! $noDeposit)
                        Money before moving in: not stated.
                    @else
                        Before moving in you pay <b>{{ $peso($moveIn) }}</b>:
                        {{ $adv === null ? 'advance not stated' : ((int) $adv === 0 ? 'no advance' : $monthsWord((int) $adv) . ' advance (' . $peso($advAmount) . ')') }}
                        and {{ $noDeposit ? 'no deposit' : ($deposit === null ? 'a deposit (not stated)' : 'a deposit of ' . $peso($deposit)) }}.
                    @endif
                </span></li>
                <li><i class="bx bx-undo" aria-hidden="true"></i><span>
                    @if ($noDeposit)
                        There is no deposit to return.
                    @elseif ($returnDays !== null)
                        The deposit comes back <b>within {{ $days((int) $returnDays) }}</b> after you move out, minus only listed and proven costs.
                    @else
                        When the deposit comes back: not stated.
                    @endif
                </span></li>
                <li><i class="bx bx-droplet" aria-hidden="true"></i><span>
                    @if ($included || $utilNote)
                        {{ $included ? implode(', ', $included) . ' ' . (count($included) === 1 ? 'is' : 'are') . ' included in the rent.' : '' }} {{ $utilNote }}
                    @else
                        Utilities: not stated.
                    @endif
                </span></li>
                <li><i class="bx bx-wrench" aria-hidden="true"></i><span>{{ $CD::repairsSentence($terms['repairs_policy']) }}</span></li>
                <li><i class="bx bx-door-open" aria-hidden="true"></i><span>To leave early, give <b>{{ $days($notice) }}'</b> notice in RSYNC.</span></li>
            </ul>
            <p class="foot">This box is a short guide. The numbered sections below are the agreement.</p>
        </section>

        <section class="cv-sec" id="s1" aria-labelledby="s1-h">
            <h2 id="s1-h"><span class="n">1.</span>Who is in this agreement</h2>
            <div class="cv-parties">
                <div class="cv-party">
                    <h3>Landlord</h3>
                    <dl>
                        <dt>Name</dt><dd>{{ $landlordName ?? $NS }}</dd>
                        <dt>Contact no.</dt><dd>{{ $landlord?->contact_number ?: $NS }}</dd>
                        <dt>Email</dt><dd>{{ $landlord?->email ?? $NS }}</dd>
                    </dl>
                </div>
                <div class="cv-party">
                    <h3>Tenant</h3>
                    <dl>
                        <dt>Name</dt><dd>{{ $tenant?->name ?? '________________' }}</dd>
                        <dt>Contact no.</dt><dd>{{ $tenant?->contact_number ?: $NS }}</dd>
                        <dt>Email</dt><dd>{{ $tenant?->email ?? $NS }}</dd>
                        <dt>Emergency contact</dt>
                        <dd>
                            @if ($tenant?->emergency_contact_name)
                                {{ $tenant->emergency_contact_name }}@if ($tenant->emergency_contact_relationship) ({{ $tenant->emergency_contact_relationship }})@endif
                                @if ($tenant->emergency_contact_number) · {{ $tenant->emergency_contact_number }}@endif
                            @else
                                {{ $NS }}
                            @endif
                        </dd>
                    </dl>
                </div>
            </div>
            <p>In this agreement, "you" means the tenant. RSYNC made this document from the landlord's choices and is not part of the agreement.</p>
        </section>

        <section class="cv-sec" id="s2" aria-labelledby="s2-h">
            <h2 id="s2-h"><span class="n">2.</span>What you are renting</h2>
            <dl class="cv-kv">
                <dt>Room</dt><dd>{{ $room?->room_name ?? $NS }}</dd>
                <dt>Address</dt><dd>{{ $room?->address ? $room->address . ', Baguio City' : $NS }}</dd>
                <dt>Maximum occupants</dt><dd>{{ $occupants }} {{ $occupants === 1 ? 'person' : 'persons' }}</dd>
                <dt>Included items</dt><dd>{{ $room && $room->amenityList() ? implode(', ', array_column($room->amenityList(), 0)) : $NS }}</dd>
            </dl>
            <p>You use the room only as your home. You may not rent it out to someone else or take in a bedspacer without {{ $l }}'s written consent.</p>
        </section>

        <section class="cv-sec" id="s3" aria-labelledby="s3-h">
            <h2 id="s3-h"><span class="n">3.</span>How long</h2>
            <ul>
                <li>From <b>{{ $start?->format('F j, Y') ?? $NS }}</b> to <b>{{ $end?->format('F j, Y') ?? $NS }}</b>@if ($months) <span class="muted">(about {{ $monthsWord($months) }})</span>@endif.</li>
                <li>To renew, tell each other in RSYNC at least 30 days before the end date.</li>
                <li>If you stay after the end date and {{ $l }} accepts rent, the agreement goes on month to month with the same terms.</li>
            </ul>
        </section>

        <section class="cv-sec" id="s4" aria-labelledby="s4-h">
            <h2 id="s4-h"><span class="n">4.</span>Rent and advance</h2>
            <dl class="cv-kv">
                <dt>Monthly rent</dt><dd><b>{{ $peso2($rent) }}</b> per month</dd>
                <dt>Due</dt><dd>{{ $dueDay ? 'On or before the ' . $ordinal($dueDay) . ' of each month (the same day as the start date)' : 'On the same day of each month as the start date' }}</dd>
                <dt>How to pay</dt><dd>Record each payment in RSYNC. {{ $L }} confirms it.</dd>
                <dt>Advance payment</dt><dd>{{ $adv === null ? $NS : ((int) $adv === 0 ? 'No advance rent' : $adv . ' month' . ((int) $adv === 1 ? '' : 's') . ' of rent in advance (' . $peso2($advAmount) . '), counted as rent for the first month' . ((int) $adv === 1 ? '' : 's')) }}</dd>
            </dl>
            <p>Rent can only go up when the agreement is renewed, with at least 30 days' written notice and within the legal limit for rooms under rent control.</p>
        </section>

        <section class="cv-sec" id="s5" aria-labelledby="s5-h">
            <h2 id="s5-h"><span class="n">5.</span>Deposit and its return</h2>
            <dl class="cv-kv">
                <dt>Security deposit</dt><dd>{{ $noDeposit ? 'No deposit' : ($deposit === null ? $NS : $peso2($deposit) . ($depMonths ? ' (' . $monthsWord((int) $depMonths) . ' of rent)' : '') . ' before move-in') }}</dd>
                <dt>Returned</dt><dd>{{ $returnDays !== null ? 'Within ' . $days((int) $returnDays) . ' after you move out and return the keys, with a list of any deductions' : $NS }}</dd>
            </dl>
            <p>The deposit is not rent. {{ $L }} may only take from it:</p>
            <ul>
                <li>unpaid rent or unpaid utility bills,</li>
                <li>damage beyond normal wear and tear,</li>
                <li>lost keys,</li>
                <li>cleaning if the room is left very dirty.</li>
            </ul>
            <p>{{ $L }} gives you a list of each deduction with photos and receipts. Normal wear and tear (faded paint, small marks, a worn mattress cover) is never charged.</p>
        </section>

        <section class="cv-sec" id="s6" aria-labelledby="s6-h">
            <h2 id="s6-h"><span class="n">6.</span>Paying early, grace period and late charge</h2>
            <ol class="cv-steps">
                <li><span>{{ $early === null ? 'Paying early: not stated.' : ((int) $early === 0 ? 'Rent is paid on the due day.' : 'You may pay up to ' . $days((int) $early) . ' before the due date. It counts for that month.') }}</span></li>
                <li><span>RSYNC reminds you before the due date and on the due date.</span></li>
                <li><span>{{ $grace === null ? 'Grace period: not stated.' : ((int) $grace === 0 ? 'There is no grace period.' : 'You have ' . $days((int) $grace) . ' after the due date with no charge.') }}</span></li>
                <li><span>
                    @if ($lateType === null)
                        Late charge: not stated.
                    @elseif ($lateType === 'none')
                        There is no late charge.
                    @else
                        After that, a late charge of <b>{{ $lateAmount }}, once</b> applies (never more than {{ rtrim(rtrim(number_format($lateCapPct, 2), '0'), '.') }}% of the rent in one month). {{ $L }} may waive it.
                    @endif
                </span></li>
                <li><span>Having trouble? Ask {{ $l }} for a payment plan in RSYNC. While you follow it, no more late charges apply.</span></li>
                <li><span>If rent stays unpaid, {{ $l }} sends a written notice with at least 5 days to pay. After that, the barangay and then the court.</span></li>
            </ol>
            <p class="cv-never"><b>{{ $L }} will never</b> lock you out, change the locks, take your things, or cut your water or electricity to make you pay. Only a court can order a tenant to leave.</p>
        </section>

        <section class="cv-sec" id="s7" aria-labelledby="s7-h">
            <h2 id="s7-h"><span class="n">7.</span>Utilities</h2>
            <dl class="cv-kv">
                <dt>Included in rent</dt><dd>{{ $included ? implode(', ', $included) : ($room && $room->hasUtilityAnswer() ? 'None' : $NS) }}</dd>
                <dt>Paid separately</dt><dd>{{ $separate ? implode(', ', $separate) : $NS }}</dd>
                <dt>Landlord's note</dt><dd>{{ $utilNote ?? $NS }}</dd>
                <dt>Bills due</dt><dd>On the due date written on each bill in RSYNC. The same grace period applies.</dd>
            </dl>
            <p>Wi-Fi, laundry and study areas are amenities, not utilities. If one stops working for a long time, you can ask for a fair adjustment.</p>
        </section>

        <section class="cv-sec" id="s8" aria-labelledby="s8-h">
            <h2 id="s8-h"><span class="n">8.</span>Repairs and damage</h2>
            <p class="cv-repairs">{{ $CD::repairsSentence($terms['repairs_policy']) }}</p>
            <div class="cv-tbl-wrap">
                <table class="cv-tbl" aria-label="Who pays for what">
                    <thead><tr><th scope="col">What happened</th><th scope="col">Who pays</th></tr></thead>
                    <tbody>
                        <tr><td>Normal wear and tear: old paint, worn fixtures, an old appliance that stops working</td><td>Landlord</td></tr>
                        <tr><td>Repairs to keep the room livable: roof, walls, plumbing, wiring, doors, locks, water and power</td><td>Landlord</td></tr>
                        <tr><td>Damage from an earthquake, typhoon, flood or a fire you did not cause</td><td>Landlord</td></tr>
                        <tr><td>Damage you, your guests or visitors cause, on purpose or by carelessness</td><td>You</td></tr>
                        <tr><td>Small things you use up, like light bulbs</td><td>You</td></tr>
                    </tbody>
                </table>
            </div>
            <h3>Reporting a problem</h3>
            <ul>
                <li><b>Emergency</b> (leak, gas smell, sparks, broken lock, no water or power): report in RSYNC right away and call {{ $l }}.</li>
                <li><b>Urgent</b> (clogged toilet, broken window): within 48 hours.</li>
                <li><b>Small fixes</b>: within 7 days.</li>
            </ul>
            <h3>Move-in and move-out check</h3>
            <p>On both days you and {{ $l }} go through the room checklist in RSYNC with photos. Deposit deductions are based on the difference. Without a move-in checklist, the room is taken as having been in good condition.</p>
            <p>{{ $L }} gives 24 hours' notice before entering your room, except in an emergency.</p>
            {{-- The detailed repair terms saved on this contract (the landlord's words). --}}
            @foreach ($CD::REPAIR_TERM_TITLES as $key => $title)
                @if (! empty($repairTerms[$key]))
                    <h3>{{ $title }}</h3>
                    <ul>
                        @foreach ($repairTerms[$key] as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        </section>

        <section class="cv-sec" id="s9" aria-labelledby="s9-h">
            <h2 id="s9-h"><span class="n">9.</span>House rules and other terms</h2>
            <h3>House rules</h3>
            @if ($terms['house_rules'])
                <ol>
                    @foreach ($terms['house_rules'] as $line)
                        <li>{{ $line }}</li>
                    @endforeach
                </ol>
            @else
                <p class="muted">Not stated.</p>
            @endif
            <h3>Other terms</h3>
            @if ($terms['terms'])
                <ol>
                    @foreach ($terms['terms'] as $line)
                        <li>{{ $line }}</li>
                    @endforeach
                </ol>
            @else
                <p class="muted">Not stated.</p>
            @endif
            <p>Rules apply to everyone in the house. A broken rule gets a written warning first; the deposit is never used as a fine.</p>
        </section>

        <section class="cv-sec" id="s10" aria-labelledby="s10-h">
            <h2 id="s10-h"><span class="n">10.</span>Ending the contract</h2>
            <h3>You may end it</h3>
            <ul>
                <li>At the end date, with {{ $days($notice) }}' notice in RSYNC.</li>
                <li>Early, with {{ $days($notice) }}' written notice. Either side asks in RSYNC; the other side confirms, or the contract ends after the notice period.</li>
                <li>With no penalty if the room becomes unlivable, if {{ $l }} seriously breaks this agreement, or if you both agree.</li>
            </ul>
            <h3>{{ $L }} may end it only for a lawful reason, with written notice</h3>
            <ul>
                <li>the end date has come,</li>
                <li>rent is unpaid for three months (see section 6),</li>
                <li>renting out the room to someone else without consent,</li>
                <li>the owner needs the room back, with at least 3 months' notice,</li>
                <li>the building is condemned or unsafe,</li>
                <li>or you agree.</li>
            </ul>
            <p>If the house is sold, this agreement continues. Problems are talked through in RSYNC first, then at the barangay, then in court. Only a court can order a tenant to leave.</p>
        </section>

        <section class="cv-sec" id="s11" aria-labelledby="s11-h">
            <h2 id="s11-h"><span class="n">11.</span>Privacy</h2>
            <p>{{ $L }} and RSYNC use your name, contact details, ID, emergency contact, payment records and checklist photos only to manage this stay, for safety, and when the law requires it (Data Privacy Act, RA 10173). RSYNC admins do not see your contract or payments. Records are kept as written in the <a href="{{ route('privacy') }}#keep">Privacy notice</a>. You may ask to see, correct or delete your data, and you may complain to the National Privacy Commission.</p>
        </section>

        <section class="cv-sec" id="s12" aria-labelledby="s12-h">
            <h2 id="s12-h"><span class="n">12.</span>Accepting the agreement</h2>
            <p>This agreement, the house rules and the move-in checklist are the whole agreement. Changes must be accepted by both of you in RSYNC; a changed contract needs a new acceptance. RSYNC records the date, the time and a code of this exact version. You may also print it and sign on paper.</p>

            @if (empty($preview))
            <div class="cv-sign">
                <div>
                    <span class="who">{{ $landlordName ?? 'Landlord' }}, landlord</span>
                    <p class="ok"><i class="bx bx-check-circle" aria-hidden="true"></i>Made this contract in RSYNC{{ $contract->terms_updated_at ? ' (last changed ' . $contract->terms_updated_at->format('M j, Y') . ')' : '' }}</p>
                </div>
                <div class="acceptance">
                    <span class="who">{{ $tenant?->name ?? 'Tenant' }}, tenant</span>
                    @if ($contract->isAccepted())
                        <p class="accepted">Accepted by <strong>{{ $tenant?->name ?? 'the tenant' }}</strong> on <strong>{{ $contract->acceptedAtText() }}</strong> (Philippine time) in RSYNC.</p>
                        @if ($contract->accepted_rules_at || $contract->consent_data_at)
                            <p class="cv-small">Agreed to the house rules and the privacy terms at the same time.@if ($contract->consent_announcements_at) Agreed to get announcements.@endif</p>
                        @endif
                        @if ($contract->accepted_hash)
                            <p class="cv-small">Code of the accepted version: <code>{{ substr($contract->accepted_hash, 0, 16) }}</code></p>
                        @endif
                    @elseif ($contract->status === 'Active')
                        <p class="waiting">Waiting for the tenant to accept.</p>
                    @else
                        <p class="muted">This contract was not accepted in RSYNC before it ended.</p>
                    @endif
                </div>
            </div>

            @if (! empty($canAccept))
                {{-- Three required boxes and one optional one, none ticked in advance (RA 10173). --}}
                <form method="POST" action="{{ route('contracts.accept', $contract->tenant_id) }}" class="cv-accept no-print" aria-labelledby="acc-h">
                    @csrf
                    <h3 id="acc-h">Accept as {{ $tenant?->name }}</h3>
                    <div class="cv-consent">
                        <label><input type="checkbox" name="agree" value="1" required @checked(old('agree'))><span>I have read and agree to this contract.</span></label>
                        <label><input type="checkbox" name="rules" value="1" required @checked(old('rules'))><span>I will follow the house rules in section 9.</span></label>
                        <label><input type="checkbox" name="privacy" value="1" required @checked(old('privacy'))><span>{{ $L }} and RSYNC may use my data to manage this stay, as written in section 11.</span></label>
                        <label><input type="checkbox" name="announcements" value="1" @checked(old('announcements'))><span>{{ $L }} may send me house announcements. <span class="opt">(optional)</span></span></label>
                    </div>
                    <button type="submit" class="btn btn-amber">Accept contract</button>
                    <p class="cv-small">The first three boxes are needed. Something wrong? Message {{ $L }} before you accept.</p>
                </form>
                <p class="muted print-only">Not accepted in RSYNC yet.</p>
            @endif

            {{-- Paper signatures (printed). --}}
            <div class="cv-paper-sign">
                <div class="sign"><div class="line"></div><div class="who">{{ $landlordName ?? 'Landlord' }}</div><div class="role">Landlord · Signature over printed name</div><div class="date">Date: ____________________</div></div>
                <div class="sign"><div class="line"></div><div class="who">{{ $tenant?->name ?? 'Tenant' }}</div><div class="role">Tenant · Signature over printed name</div><div class="date">Date: ____________________</div></div>
            </div>
            @else
                <div class="cv-paper-sign">
                    <div class="sign"><div class="line"></div><div class="who">{{ $landlordName ?? 'Landlord' }}</div><div class="role">Landlord · Signature over printed name</div></div>
                    <div class="sign"><div class="line"></div><div class="who">Tenant</div><div class="role">Tenant · Signature over printed name</div></div>
                </div>
            @endif
        </section>

        {{-- Ending early: either side asks, the other confirms, or it ends after the notice. Not printed. --}}
        @if (empty($preview) && ($contract->terminated_at || $contract->termination_requested_at || ! empty($party)))
            @include('contracts.partials.ending')
        @endif

        <p class="cv-foot">Made by RSYNC from contract {{ $code }} and the landlord's contract format. RSYNC is not part of this agreement. This is a template, not legal advice.</p>
    </article>
</main>
@endsection
