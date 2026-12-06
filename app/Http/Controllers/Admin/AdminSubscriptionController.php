<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\User;
use App\Support\AdminSearch;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Landlord plans: which plan each landlord or sublessor is on, its status, trial end and renewal date.
 * This is RSYNC's own relationship with landlords. No amounts are shown, and nothing about their tenants.
 */
class AdminSubscriptionController extends Controller
{
    public const PER_PAGE = 25;

    public function index(Request $request): View|RedirectResponse
    {
        $q = AdminSearch::text($request->query('q'));
        $owners = User::whereIn('role', ['landlord', 'sublessor'])->whereNull('anonymised_at')
            ->when($q !== '', fn ($w) => AdminSearch::whereAnyContains($w, ['name', 'email'], $q))
            ->orderBy('name')->orderBy('user_id')
            ->paginate(self::PER_PAGE, ['user_id', 'name', 'email', 'role', 'verified', 'account_suspended_at'])->withQueryString();
        if ($to = Pages::outOfRange($owners)) {
            return redirect($to);
        }

        $subs = Subscription::whereIn('user_id', $owners->pluck('user_id'))->orderByDesc('id')->get()
            ->unique('user_id')->keyBy('user_id');

        $planCounts = Subscription::where('status', Subscription::ACTIVE)->selectRaw('plan, COUNT(*) AS n')->groupBy('plan')->pluck('n', 'plan');

        return view('admin.subscriptions', [
            'owners' => $owners,
            'subs' => $subs,
            'planCounts' => $planCounts,
            'q' => $q,
        ]);
    }
}
