<?php

namespace App\Support;

use App\Models\User;

/**
 * The links of the top bar on the public pages (partials/public-nav): plain words, each with an icon.
 * Desktop shows "main" as a row of tabs; phones show "tabs" at the bottom plus a Menu with "list".
 * Logged-in users see their own pages (tenants and landlords: their dashboards use this bar too).
 */
class PublicNav
{
    /**
     * @return array{role: string, main: array, tabs: array, extra: array, list: array}
     *   Each link: ['key', 'label', 'url', 'icon', 'current' => bool].
     *   list = groups of links for the phone Menu.
     */
    public static function for(?User $user): array
    {
        $role = match (true) {
            $user === null => 'guest',
            $user->isOwner() => 'landlord',          // landlords and sublessors share the landlord pages
            $user->role === 'admin' => 'admin',
            $user->role === 'tenant' => 'tenant',
            default => 'guest',
        };

        $link = fn (string $key) => self::link($key);
        $keys = match ($role) {
            'tenant' => [
                'main' => ['t_room', 't_pay', 't_rep', 't_app', 'rooms'],
                'tabs' => ['t_room', 't_pay', 't_rep'],
                'extra' => [],
                'list' => [['t_room', 't_pay', 't_rep', 't_app'], ['rooms', 'account']],
            ],
            'landlord' => [
                // "Repairs" is a drop-down (New / In progress / Done) on laptops; the phone Menu lists the three.
                'main' => ['l_rooms', 'l_apps', 'l_ten', 'l_rep'],
                'tabs' => ['l_rooms', 'l_apps', 'l_ten'],
                'extra' => ['l_con', 'l_rev', 'l_sub'],
                'list' => [['l_rooms', 'l_apps', 'l_ten', 'l_rep_new', 'l_rep_ip', 'l_rep_done', 'l_rev', 'l_sub', 'l_con'], ['home', 'account']],
            ],
            'admin' => [
                'main' => ['a_dash', 'a_ver', 'a_ten', 'a_fin', 'a_rep'],
                'tabs' => ['a_dash', 'a_ver', 'a_ten'],
                'extra' => [],
                'list' => [['a_dash', 'a_ver', 'a_ten', 'a_fin', 'a_rep'], ['home', 'account']],
            ],
            default => [
                'main' => ['home', 'rooms', 'how', 'landlords'],
                'tabs' => ['home', 'rooms', 'login'],
                'extra' => [],
                'list' => [['home', 'rooms', 'how', 'landlords']],
            ],
        };

        return [
            'role' => $role,
            'main' => array_map($link, $keys['main']),
            'tabs' => array_map($link, $keys['tabs']),
            'extra' => array_map($link, $keys['extra']),
            'list' => array_map(fn ($group) => array_map($link, $group), $keys['list']),
        ];
    }

    /** One link: key, label, address, Boxicons icon, short label for the bottom tabs, and whether it is this page. */
    private static function link(string $key): array
    {
        [$label, $url, $icon, $short, $current] = match ($key) {
            'home' => ['Home', route('home'), 'bx-home-alt', null, request()->routeIs('home')],
            'rooms' => ['Find a room', route('rooms.index'), 'bx-search', 'Find room', request()->routeIs('rooms.index', 'rooms.show')],
            'how' => ['How it works', route('how'), 'bx-help-circle', null, request()->routeIs('how')],
            'landlords' => ['For landlords', route('home') . '#plans', 'bx-building-house', null, false],
            'login' => ['Log in', route('login'), 'bx-log-in', null, false],
            'account' => ['Account', route('account'), 'bx-user', null, request()->routeIs('account')],
            // Tenant pages: My room (the dashboard), Payments, Repairs, Applications.
            't_room' => ['My room', route('tenant.dashboard'), 'bx-door-open', null, request()->routeIs('tenant.dashboard')],
            't_pay' => ['Payments', route('tenant.payments'), 'bx-wallet', null, request()->routeIs('tenant.payments')],
            't_rep' => ['Repairs', route('tenant.repairs'), 'bx-wrench', null, request()->routeIs('tenant.repairs')],
            't_app' => ['Applications', route('tenant.applications'), 'bx-file', null, request()->routeIs('tenant.applications')],
            'l_rooms' => ['My rooms', route('landlord.dashboard'), 'bx-door-open', null, request()->routeIs('landlord.dashboard')],
            'l_apps' => ['Applicants', route('landlord.applicants'), 'bx-user-check', null, request()->routeIs('landlord.applicants')],
            'l_ten' => ['Tenants', route('landlord.tenants'), 'bx-group', null, request()->routeIs('landlord.tenants')],
            // Repairs: the top-bar drop-down (l_rep) and its three lists. Each list is the same page with ?status=.
            'l_rep' => ['Repairs', route('landlord.maintenance'), 'bx-wrench', null, request()->routeIs('landlord.maintenance')],
            'l_rep_new' => ['Repairs: New', route('landlord.maintenance', ['status' => 'Pending']), 'bx-envelope', 'New', self::onRepairList('Pending')],
            'l_rep_ip' => ['Repairs: In progress', route('landlord.maintenance', ['status' => 'In Progress']), 'bx-wrench', 'In progress', self::onRepairList('In Progress')],
            'l_rep_done' => ['Repairs: Done', route('landlord.maintenance', ['status' => 'Completed']), 'bx-check-circle', 'Done', self::onRepairList('Completed')],
            'l_sub' => ['Subscription', route('landlord.subscription'), 'bx-credit-card', null, request()->routeIs('landlord.subscription')],
            'l_rev' => ['Ratings & reviews', route('landlord.reviews'), 'bx-star', null, request()->routeIs('landlord.reviews')],
            'l_con' => ['Rental contract', route('landlord.contract'), 'bx-file', null, request()->routeIs('landlord.contract')],
            'a_dash' => ['Overview', route('admin.dashboard'), 'bx-grid-alt', null, request()->routeIs('admin.dashboard')],
            'a_ver' => ['Verify users', route('admin.dashboard') . '#users', 'bx-user-check', null, false],
            'a_ten' => ['Tenants', route('admin.tenants'), 'bx-group', null, request()->routeIs('admin.tenants')],
            'a_fin' => ['Finance', route('admin.finance'), 'bx-money', null, request()->routeIs('admin.finance')],
            'a_rep' => ['Repairs', route('admin.maintenance'), 'bx-wrench', null, request()->routeIs('admin.maintenance')],
        };

        $out = ['key' => $key, 'label' => $label, 'url' => $url, 'icon' => $icon, 'short' => $short ?? $label, 'current' => $current];
        if ($key === 'l_rep') {
            $out['children'] = array_map(fn (string $k) => self::link($k), ['l_rep_new', 'l_rep_ip', 'l_rep_done']);
        }

        return $out;
    }

    /** True on the landlord Repairs page when it shows this status (no or unknown ?status= means New = Pending). */
    private static function onRepairList(string $status): bool
    {
        $shown = request()->query('status');
        $shown = is_string($shown) && in_array($shown, ['Pending', 'In Progress', 'Completed'], true) ? $shown : 'Pending';

        return request()->routeIs('landlord.maintenance') && $shown === $status;
    }

    /** "Demo Tenant Two" → "Demo T." (people without a name yet: the first part of their email, see User::name()). */
    public static function shortName(User $user): string
    {
        $parts = preg_split('/\s+/', trim((string) $user->name)) ?: [];
        $parts = array_values(array_filter($parts));
        if (! $parts) {
            return 'My account';
        }

        return $parts[0] . (isset($parts[1]) ? ' ' . mb_substr($parts[1], 0, 1) . '.' : '');
    }

    public static function roleWord(User $user): string
    {
        return ucfirst((string) $user->role);
    }
}
