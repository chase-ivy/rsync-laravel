<?php

namespace App\Http\Middleware;

use App\Models\AdminAuditLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backstop for the admin audit log (security review H3): every POST under /admin writes exactly one line.
 * Controllers write their own, clearer line (AdminAuditLog::record); when one did not (or the form was refused
 * before it got there), this writes a plain line with the route name, the subject's id and the result.
 */
class AuditAdminWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST')) {
            return $next($request);
        }

        AdminAuditLog::$recordedThisRequest = false;
        $response = $next($request);

        if (! AdminAuditLog::$recordedThisRequest && $request->user()?->role === 'admin') {
            $route = $request->route();
            $name = (string) ($route?->getName() ?? $request->path());
            $id = $route?->parameter('id');
            $result = $response->getStatusCode() >= 400 ? 'refused (' . $response->getStatusCode() . ')'
                : (session('msg') && str_starts_with((string) session('msg'), 'err:') ? 'refused: ' . substr((string) session('msg'), 4) : 'done');
            AdminAuditLog::record($request->user(), $name, null, is_scalar($id) ? (string) $id : null,
                'Used ' . $name . ($id !== null && is_scalar($id) ? ' on #' . $id : '') . ': ' . $result . '.');
        }
        AdminAuditLog::$recordedThisRequest = false;

        return $response;
    }
}
