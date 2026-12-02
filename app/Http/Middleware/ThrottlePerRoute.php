<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Laravel's "throttle:6,1" counts every throttled route of a user in ONE shared counter, so saving
 * details, a picture and four documents could block "Change password" with a 429.
 * This keeps the same limits but gives each route its own counter (user or IP + route name).
 */
class ThrottlePerRoute extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $route = $request->route();
        $name = $route ? ($route->getName() ?? $route->uri()) : $request->path();

        return sha1(parent::resolveRequestSignature($request) . '|' . $name);
    }
}
