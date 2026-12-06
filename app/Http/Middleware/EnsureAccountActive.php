<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A suspended account (users.account_suspended_at, set by an admin on the Accounts page) is logged out on its next
 * request and sent to the login page with a plain message. Runs on every web request.
 * Ported from feature/lease-admin-update (Zhoul09).
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $user->account_suspended_at) {
            Auth::logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
            if ($request->expectsJson()) {
                return response()->json(['message' => 'This account is suspended.'], 403);
            }

            return redirect()->route('login')->with('status', 'This account is suspended. Contact RSYNC support if you think this is a mistake.');
        }

        return $next($request);
    }
}
