<?php

namespace App\Support;

use App\Models\AccountDeletionRequest;
use App\Models\MessageReport;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The admin's work lists, shared by the home page, the top bar's counts and the full pages. */
class AdminQueues
{
    /** Landlords and sublessors who sent documents and wait for a decision, oldest first. */
    public static function pendingOwners(): Builder
    {
        return User::reviewable()
            ->where('verified', false)
            ->whereNull('verification_rejected_at')
            ->orderBy('created_at')->orderBy('user_id');
    }

    /** How many items wait in each queue: verifications, reports (listings, landlords and messages), deletions, suspended. */
    public static function counts(): array
    {
        $reports = Report::whereIn('status', Report::OPEN)->count();
        $messages = MessageReport::count();

        return [
            'verifications' => self::pendingOwners()->count(),
            'reports' => $reports + $messages,
            'listing_reports' => $reports,
            'message_reports' => $messages,
            'deletions' => AccountDeletionRequest::where('status', AccountDeletionRequest::PENDING)->count(),
            'suspended' => User::whereNotNull('account_suspended_at')->whereNull('anonymised_at')->where('role', '!=', 'admin')->count(),
        ];
    }

    /** The one-time message after a form ("err:" at the start = an error). */
    public static function flash(Request $request): array
    {
        $msg = $request->session()->pull('msg');
        $isErr = $msg && str_starts_with($msg, 'err:');

        return ['msg' => $isErr ? substr($msg, 4) : $msg, 'isErr' => $isErr];
    }
}
