<?php

namespace App\Http\Controllers\Admin;

use App\Support\Pages;
use App\Http\Controllers\Controller;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Replaces the demo tenants.php: Tenant Details, Contract Details,
 * Update Contract Details and Update Tenant Status — with real data.
 * A "contract" is one row of the `tenants` table.
 */
class AdminTenantController extends Controller
{
    /** Rows per page in the Tenant Details and Contract Details tables. */
    public const PER_PAGE = 25;

    public function index(Request $request)
    {
        $today = now()->toDateString();

        // C + D work on contracts that are still running (the C select lists all of them).
        $active = Tenancy::where('status', 'Active')->orderByDesc('start_date')->orderByDesc('tenant_id')->get();

        // B. Contract Details: every contract, newest first, a page at a time.
        $contracts = Tenancy::orderByDesc('start_date')->orderByDesc('tenant_id')
            ->simplePaginate(self::PER_PAGE, pageName: 'contracts_page')->withQueryString()->fragment('contracts');

        // Names for both lists in two queries (users, rooms) instead of four.
        (new EloquentCollection([...$active, ...$contracts->items()]))->load(['user:user_id,name', 'room:room_id,room_name']);

        // A. Tenant Details: users with the tenant role, a page at a time, with the room(s) they rent right now (from $active).
        $tenants = User::where('role', 'tenant')->orderBy('user_id')
            ->paginate(self::PER_PAGE, pageName: 'tenants_page')->withQueryString()->fragment('tenants');
        $renting = $active->groupBy('user_id');
        foreach ($tenants as $t) {
            $t->setRelation('tenancies', $renting->get($t->user_id, collect()));
        }

        // D. Update Tenant Status: the running contracts, a page at a time (no extra query).
        $page = Paginator::resolveCurrentPage('status_page');
        $statusRows = (new LengthAwarePaginator($active->forPage($page, self::PER_PAGE)->values(), $active->count(), self::PER_PAGE, $page, [
            'path' => $request->url(), 'pageName' => 'status_page', 'query' => $request->query(), 'fragment' => 'tenant-status',
        ]));

        if ($to = Pages::outOfRange($tenants, $contracts, $statusRows)) {
            return redirect($to);
        }

        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return view('admin.tenants', [
            'tenants' => $tenants,
            'contracts' => $contracts,
            'active' => $active,
            'statusRows' => $statusRows,
            'today' => $today,
            'statuses' => Tenancy::PAYMENT_STATUSES,
            'msg' => $isErr ? substr($msg, 4) : $msg,
            'isErr' => $isErr,
        ]);
    }

    /** C. POST /admin/contracts/update — change the start/end dates of a running contract. */
    public function updateContract(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'tenant_id' => ['required', 'integer'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after:start_date'],
        ], [
            'tenant_id.required' => 'Please select a contract.',
            'end_date.after' => 'The end date must be after the start date.',
        ]);
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first());
        }

        $contract = Tenancy::with('user:user_id,name')->where('status', 'Active')->find((int) $request->input('tenant_id'));
        if (! $contract) {
            return $this->back('err:Contract not found or no longer active.');
        }
        if ($problem = Tenancy::endDateProblem((string) $request->input('start_date'), (string) $request->input('end_date'))) {
            return $this->back('err:' . $problem);
        }

        $contract->update([
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ]);

        return $this->back('Contract ' . self::code($contract->tenant_id) . " for {$contract->user?->name} updated.");
    }

    /** D. POST /admin/contracts/status — Registered / Paid / On-Time / Delayed. */
    public function updateStatus(Request $request): RedirectResponse
    {
        $v = Validator::make($request->all(), [
            'tenant_id' => ['required', 'integer'],
            'payment_status' => ['required', Rule::in(Tenancy::PAYMENT_STATUSES)],
        ]);
        if ($v->fails()) {
            return $this->back('err:' . $v->errors()->first());
        }

        $contract = Tenancy::with('user:user_id,name')->where('status', 'Active')->find((int) $request->input('tenant_id'));
        if (! $contract) {
            return $this->back('err:Contract not found or no longer active.');
        }

        $contract->update(['payment_status' => $request->input('payment_status')]);

        return $this->back("{$contract->user?->name} is now marked {$contract->payment_status}.");
    }

    /** Contract number shown on the page, e.g. tenant_id 7 → "C007" (like the old demo). */
    public static function code(int $id): string
    {
        return 'C' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
    }

    private function back(string $msg): RedirectResponse
    {
        return redirect()->to(Pages::backTo('admin.tenants'))->with('msg', $msg);
    }
}