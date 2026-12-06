<?php

namespace App\Http\Controllers;

use App\Models\ContractTemplate;
use App\Models\Room;
use App\Models\Tenancy;
use App\Notifications\ContractNotice;
use App\Support\ContractNotifier;
use App\Support\ContractDefaults;
use App\Support\ContractLimits;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Landlords write their own contract terms:
 * - the Contract page = their template, copied onto every new contract when a tenant is assigned;
 * - "Edit contract" on My Tenants = change the terms of one current contract.
 * Routes are only open to landlords / sublessors (role middleware); saving needs a verified email.
 */
class LandlordContractController extends Controller
{
    /** GET /landlord/contracts — every contract of rooms I own, newest first (ported from repair-reports/contracts). */
    public function index(Request $request): View
    {
        $ownerId = $request->user()->user_id;
        $own = fn () => Tenancy::whereHas('room', fn ($q) => $q->where('owner_id', $ownerId));
        $contracts = $own()->with(['user:user_id,name,email,profile_photo', 'room:room_id,owner_id,room_name,address'])
            ->orderByRaw("CASE status WHEN 'Active' THEN 0 ELSE 1 END")
            ->orderByDesc('start_date')->orderByDesc('tenant_id')
            ->paginate(15)->withQueryString();

        $counts = [
            'all' => $own()->count(),
            'active' => $own()->where('status', 'Active')->count(),
            'terminated' => $own()->where('status', 'Left')->count(),
            'pending' => $own()->where('status', 'Active')->whereNull('accepted_at')->count(),
        ];

        return view('landlord.contracts', compact('contracts', 'counts'));
    }

    /** GET /landlord/contract — my contract template (the standard format until I save my own). */
    public function template(Request $request): View
    {
        $user = $request->user();
        $template = $user->contractTemplate;

        // "Reset to the standard format" reloads the page with ?standard=1 (nothing is saved yet).
        $standard = $request->boolean('standard');
        $terms = ($template && ! $standard) ? $template->toTerms() : ContractDefaults::terms();

        return view('landlord.contract', [
            'terms' => $terms,
            'coverage' => ContractLimits::coveredRooms($user),
            // Per-person rent of each room, for the checks shown while choosing (resources/js/contract-format.js).
            'rents' => $user->ownedRooms()->get(['room_id', 'price', 'price_type', 'max_occupants'])->map(fn ($r) => (float) $r->perPersonRent())->all(),
            'hasTemplate' => (bool) $template,
            'standard' => $standard,
            'savedAt' => $template?->updated_at,
            ...$this->flash($request),
        ]);
    }

    /** POST /landlord/contract — save my template. Contracts already made keep their own copy. */
    public function saveTemplate(Request $request): RedirectResponse
    {
        $data = $this->validateTerms($request);
        // Legal limits (RA 9653 advance and deposit, late charge cap), against each of the landlord's rooms.
        if ($errors = ContractLimits::forTemplate($data, $request->user())) {
            throw ValidationException::withMessages($errors);
        }

        ContractTemplate::updateOrCreate(['user_id' => $request->user()->user_id], $data);

        return redirect()->route('landlord.contract')
            ->with('msg', 'Your contract format was saved. New contracts will use it.');
    }

    /** GET /landlord/contract/preview — a sample contract built from my saved template. */
    public function preview(Request $request): View
    {
        $user = $request->user();
        $room = Room::where('owner_id', $user->user_id)->orderBy('room_id')->first();

        // A pretend contract that is never saved; only used to fill the page.
        $sample = new Tenancy(['status' => 'Sample', 'start_date' => now()->startOfMonth()->addMonth(), 'end_date' => now()->startOfMonth()->addMonths(7)]);
        $sample->setRelation('room', $room);
        $terms = ContractTemplate::termsFor($user);
        $terms['monthly_rent'] = (float) ($room?->price ?? 0);

        return view('contracts.show', [
            'contract' => $sample,
            'terms' => $terms,
            'code' => 'SAMPLE',
            'tenant' => null,
            'room' => $room,
            'landlord' => $user,
            'months' => 6,
            'backRoute' => 'landlord.contract',
            'backLabel' => 'Back to Contract format',
            'preview' => true,
        ]);
    }

    /** GET /landlord/contracts/{tenancy}/edit — change the terms of one current contract. */
    public function edit(Request $request, Tenancy $tenancy): View|RedirectResponse
    {
        if ($refused = $this->refuse($request, $tenancy)) {
            return $refused;
        }

        $terms = $tenancy->contractTerms();
        if ($request->boolean('standard')) {
            // Refill the terms with the standard format; rent and dates stay as they are.
            $terms = ContractDefaults::terms() + ['monthly_rent' => $terms['monthly_rent']];
        }

        return view('landlord.contract-edit', [
            'contract' => $tenancy,
            'code' => Tenancy::code($tenancy->tenant_id),
            'terms' => $terms,
            'standard' => $request->boolean('standard'),
        ]);
    }

    /** POST /landlord/contracts/{tenancy}/edit */
    public function update(Request $request, Tenancy $tenancy): RedirectResponse
    {
        if ($refused = $this->refuse($request, $tenancy)) {
            return $refused;
        }

        $start = $tenancy->start_date->format('Y-m-d');
        $extra = $request->validate([
            'monthly_rent' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:' . $start],
        ], [
            'monthly_rent.required' => 'Please enter the monthly rent.',
            'monthly_rent.numeric' => 'The monthly rent must be a number.',
            'monthly_rent.min' => 'The monthly rent cannot be negative.',
            'monthly_rent.max' => 'The monthly rent looks too high. Please check it.',
            'end_date.required' => 'Please enter the end date.',
            'end_date.date_format' => 'Please enter a valid end date.',
            'end_date.after' => 'The end date must be after the start date (' . Carbon::parse($start)->format('M j, Y') . ').',
        ]);
        $data = $this->validateTerms($request);
        $rent = round((float) $extra['monthly_rent'], 2);
        if ($errors = ContractLimits::check($data, $rent)) {
            throw ValidationException::withMessages($errors);
        }
        $new = ContractDefaults::withDepositFromMonths($data, $rent) + [
            'monthly_rent' => $rent,
            'end_date' => $extra['end_date'],
        ];

        // Did anything in the agreement really change (compared with what the tenant sees now)?
        $changed = $this->agreementOf($tenancy->contractTerms() + ['end_date' => $tenancy->end_date->format('Y-m-d')])
            !== $this->agreementOf($new);
        $wasAccepted = $tenancy->isAccepted();

        $tenancy->update($new + ['terms_updated_at' => now()]
            // A changed contract must be accepted again by the tenant.
            + ($changed ? array_fill_keys(Tenancy::ACCEPTANCE_COLUMNS, null) : []));

        // Optional: use these terms for my future contracts too.
        if ($request->boolean('save_as_default')) {
            ContractTemplate::updateOrCreate(['user_id' => $request->user()->user_id], $data);
        }

        $code = Tenancy::code($tenancy->tenant_id);
        if (! $changed) {
            return redirect()->route('landlord.tenants')
                ->with('msg', "Contract {$code} was saved. Nothing in the agreement changed, so the tenant was not notified.");
        }

        // Tell the tenant (dashboard notice + email); a failed email never undoes the change.
        ContractNotifier::send($tenancy, ContractNotice::UPDATED);

        return redirect()->route('landlord.tenants')
            ->with('msg', "Contract {$code} was updated. The tenant sees the new terms on their contract"
                . ($wasAccepted ? ' and has to accept the contract again.' : ' and was asked to accept it.'));
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Checks and cleans the fields shared by the template and one contract.
     * The two text boxes become lists (one item per line, blank lines removed).
     */
    private function validateTerms(Request $request): array
    {
        $lineLimit = function (string $attribute, mixed $value, \Closure $fail) {
            if (count(ContractDefaults::toLines((string) $value)) > ContractDefaults::MAX_LINES) {
                $fail('Please keep it to ' . ContractDefaults::MAX_LINES . ' lines or fewer (one item per line).');
            }
        };

        $data = $request->validate([
            'repairs_policy' => ['required', 'string', Rule::in(array_keys(ContractDefaults::REPAIRS))],
            'deposit' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'advance_months' => ['nullable', 'integer', 'min:0', 'max:12'],
            'utilities_note' => ['nullable', 'string', 'max:255'],
            'terms' => ['nullable', 'string', 'max:' . ContractDefaults::MAX_CHARS, $lineLimit],
            'house_rules' => ['nullable', 'string', 'max:' . ContractDefaults::MAX_CHARS, $lineLimit],
            // Long-term controls (feature/lease-admin-update). Optional: older forms do not send them.
            'deposit_months' => ['nullable', 'integer', Rule::in(ContractDefaults::MONTH_CHOICES)],
            'early_payment_days' => ['nullable', 'integer', Rule::in(ContractDefaults::EARLY_DAYS)],
            'grace_period_days' => ['nullable', 'integer', Rule::in(ContractDefaults::GRACE_DAYS)],
            'late_fee_type' => ['nullable', 'string', Rule::in(array_keys(ContractDefaults::LATE_FEE_TYPES))],
            'late_fee_value' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'deposit_return_days' => ['nullable', 'integer', Rule::in(ContractDefaults::DEPOSIT_RETURN_DAYS)],
            'termination_notice_days' => ['nullable', 'integer', Rule::in(ContractDefaults::NOTICE_CHOICES)],
            // Repair terms (repair-reports/contracts): one box per section.
            'repair_terms' => ['nullable', 'array'],
            'repair_terms.*' => ['nullable', 'string', 'max:' . ContractDefaults::MAX_CHARS, $lineLimit],
        ], [
            'repairs_policy.required' => 'Please choose who pays for repairs and damages.',
            'repairs_policy.in' => 'Please choose one of the options for repairs and damages.',
            'deposit.numeric' => 'The security deposit must be a number.',
            'deposit.min' => 'The security deposit cannot be negative.',
            'deposit.max' => 'The security deposit looks too high. Please check it.',
            'advance_months.integer' => 'Advance months must be a whole number.',
            'advance_months.min' => 'Advance months cannot be negative.',
            'advance_months.max' => 'Advance months can be at most 12.',
            'utilities_note.max' => 'Please keep the utilities note to 255 characters or fewer.',
            'terms.max' => 'Please keep the terms to ' . ContractDefaults::MAX_CHARS . ' characters or fewer.',
            'house_rules.max' => 'Please keep the house rules to ' . ContractDefaults::MAX_CHARS . ' characters or fewer.',
            'deposit_months.in' => 'Please choose the deposit from the list.',
            'early_payment_days.in' => 'Please choose how early rent may be paid from the list.',
            'grace_period_days.in' => 'Please choose the grace period from the list.',
            'late_fee_type.in' => 'Please choose no late charge, a fixed amount, or a percent.',
            'late_fee_value.numeric' => 'The late charge must be a number.',
            'late_fee_value.min' => 'The late charge cannot be negative.',
            'deposit_return_days.in' => 'Please choose when the deposit is returned from the list.',
            'termination_notice_days.in' => 'Please choose the notice period from the list.',
            'repair_terms.*.max' => 'Please keep each repair section to ' . ContractDefaults::MAX_CHARS . ' characters or fewer.',
        ]);

        $lateType = $data['late_fee_type'] ?? null;
        $lateValue = $lateType === null || $lateType === 'none' ? ($lateType === 'none' ? 0.0 : null) : round((float) ($data['late_fee_value'] ?? 0), 2);
        if (in_array($lateType, ['fixed', 'percent'], true) && $lateValue <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages(['late_fee_value' => 'Enter the late charge, or choose no late charge.']);
        }
        if ($lateType === 'percent' && $lateValue > 100) {
            throw ValidationException::withMessages(['late_fee_value' => 'A late charge cannot be more than 100% of the rent.']);
        }

        $note = trim((string) ($data['utilities_note'] ?? ''));
        $int = fn (string $k) => isset($data[$k]) && $data[$k] !== '' ? (int) $data[$k] : null;
        // Repair sections: only the ones the form sent change; the others keep the standard wording.
        $repair = ContractDefaults::REPAIR_TERMS;
        foreach (array_keys(ContractDefaults::REPAIR_TERMS) as $key) {
            if (is_array($data['repair_terms'] ?? null) && array_key_exists($key, $data['repair_terms'])) {
                $repair[$key] = ContractDefaults::toLines($data['repair_terms'][$key] ?? '');
            }
        }

        return [
            'repairs_policy' => $data['repairs_policy'],
            'deposit' => isset($data['deposit']) ? round((float) $data['deposit'], 2) : null,
            'advance_months' => isset($data['advance_months']) ? (int) $data['advance_months'] : null,
            'utilities_note' => $note !== '' ? $note : null,
            'terms' => ContractDefaults::toLines($data['terms'] ?? ''),
            'house_rules' => ContractDefaults::toLines($data['house_rules'] ?? ''),
            'deposit_months' => $int('deposit_months'),
            'early_payment_days' => $int('early_payment_days'),
            'grace_period_days' => $int('grace_period_days'),
            'late_fee_type' => $lateType,
            'late_fee_value' => $lateValue,
            'deposit_return_days' => $int('deposit_return_days'),
            'termination_notice_days' => $int('termination_notice_days'),
            'repair_terms' => $repair,
        ];
    }

    /** The parts of a contract the tenant agrees to, in a form that can be compared with ===. */
    private function agreementOf(array $t): array
    {
        $money = fn ($v) => $v === null ? null : number_format((float) $v, 2, '.', '');

        return [
            'monthly_rent' => $money($t['monthly_rent'] ?? null),
            'end_date' => (string) ($t['end_date'] ?? ''),
            'repairs_policy' => (string) ($t['repairs_policy'] ?? ''),
            'deposit' => $money($t['deposit'] ?? null),
            'advance_months' => isset($t['advance_months']) ? (int) $t['advance_months'] : null,
            'utilities_note' => filled($t['utilities_note'] ?? null) ? (string) $t['utilities_note'] : null,
            'terms' => array_values((array) ($t['terms'] ?? [])),
            'house_rules' => array_values((array) ($t['house_rules'] ?? [])),
            'deposit_months' => isset($t['deposit_months']) ? (int) $t['deposit_months'] : null,
            'early_payment_days' => isset($t['early_payment_days']) ? (int) $t['early_payment_days'] : null,
            'grace_period_days' => isset($t['grace_period_days']) ? (int) $t['grace_period_days'] : null,
            'late_fee_type' => $t['late_fee_type'] ?? null,
            'late_fee_value' => $money($t['late_fee_value'] ?? null),
            'deposit_return_days' => isset($t['deposit_return_days']) ? (int) $t['deposit_return_days'] : null,
            'termination_notice_days' => isset($t['termination_notice_days']) ? (int) $t['termination_notice_days'] : null,
            'repair_terms' => ContractDefaults::repairTerms($t['repair_terms'] ?? null),
        ];
    }

    /** Only the landlord who owns the room (403), and only Active contracts (back with a message). */
    private function refuse(Request $request, Tenancy $tenancy): ?RedirectResponse
    {
        $ownerId = Room::whereKey($tenancy->room_id)->value('owner_id');
        abort_unless($ownerId !== null && (int) $ownerId === (int) $request->user()->user_id, 403);

        if ($tenancy->status !== 'Active') {
            return redirect()->route('landlord.tenants')
                ->with('msg', 'err:Only current (Active) contracts can be edited.');
        }

        return null;
    }

    /** Pulls the one-time message; "err:" at the start means it is an error. */
    private function flash(Request $request): array
    {
        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return ['msg' => $isErr ? substr($msg, 4) : $msg, 'isErr' => $isErr];
    }
}
