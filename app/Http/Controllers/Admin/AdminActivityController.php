<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Activity log: every admin action, newest first. Read-only; the app never edits or deletes a line. */
class AdminActivityController extends Controller
{
    public const PER_PAGE = 30;

    public function index(Request $request): View|RedirectResponse
    {
        $log = AdminAuditLog::with('admin:user_id,name')->latest('created_at')->latest('id')
            ->paginate(self::PER_PAGE)->withQueryString();
        if ($to = Pages::outOfRange($log)) {
            return redirect($to);
        }

        return view('admin.activity', ['log' => $log]);
    }
}
