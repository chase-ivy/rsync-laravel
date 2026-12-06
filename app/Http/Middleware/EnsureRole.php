<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only lets users with one of the given roles through; everyone else goes to the
 * login page — the same rule as the top of tenant_dashboard.php.
 *
 * Usage in routes: ->middleware('role:tenant') or ->middleware('role:landlord')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }
        if (! in_array($user->role, $roles, true)) {
            // Logged in, but this page belongs to another role. /login sends logged-in people on to their own
            // dashboard and keeps this message for it, so nobody is stuck on a form they cannot use.
            return redirect()->route('login')->with('msg', 'err:You do not have access to that page.');
        }

        return $next($request);
    }
}