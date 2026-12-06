<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;

/** Small helpers for the paged admin lists. */
class Pages
{
    /**
     * The address to go to when ?page= is past the end of a list (e.g. after the last item on it was handled),
     * or null when the page is fine. Lists that know their size go to the last page; the others go to page 1.
     */
    public static function outOfRange(Paginator ...$lists): ?string
    {
        foreach ($lists as $list) {
            if ($list->currentPage() > 1 && $list->isEmpty()) {
                $target = $list instanceof LengthAwarePaginator ? max(1, $list->lastPage()) : 1;

                return $list->url($target);
            }
        }

        return null;
    }

    /** Back to the admin page the form was sent from (keeps ?page= and filters), or to $route if it came from elsewhere. */
    public static function backTo(string $route): string
    {
        $base = route($route);
        $previous = url()->previous();

        return $previous === $base || str_starts_with($previous, $base . '?') || str_starts_with($previous, $base . '#') ? $previous : $base;
    }

    /** Like backTo(), but any of these pages counts (the admin home and the full list share the same buttons). */
    public static function backToAny(array $routes): string
    {
        $previous = url()->previous();
        foreach ($routes as $route) {
            $base = route($route);
            if ($previous === $base || str_starts_with($previous, $base . '?') || str_starts_with($previous, $base . '#')) {
                return $previous;
            }
        }

        return route($routes[0]);
    }
}
