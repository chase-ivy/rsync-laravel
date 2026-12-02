<?php

namespace App\Support;

use App\Models\User;

/**
 * The links of the top bar on the public pages (partials/public-nav): plain words, each with an icon.
 * Desktop shows "main" as a row of tabs; phones show "tabs" at the bottom plus a Menu with "list".
 * Logged-in users see their own pages; landlord and tenant dashboards use their own left-side navigation.
 * On public browsing pages, their role-specific links remain available from the account menu.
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
                'main' => ['home', 'rooms', 'how'],
                'tabs' => ['home', 'rooms', 'account'],
                'extra' => ['t_room', 't_pay', 't_payhist', 't_req', 't_rep', 't_app'],
                'list' => [['t_room', 't_pay', 't_payhist', 't_req', 't_rep', 't_app'], ['rooms', 'account']],
            ],
            'landlord' => [
                'main' => ['l_rooms', 'l_apps', 'l_ten', 'l_rep'],
                'tabs' => ['l_rooms', 'l_apps', 'l_ten'],
                'extra' => ['l_con'],
                'list' => [['l_rooms', 'l_apps', 'l_ten', 'l_rep', 'l_con'], ['home', 'account']],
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
            // Tenant pages: one page each, linked by the left panel (tenant/layout) and by the account menu here.
            't_room' => ['My room', route('tenant.dashboard'), 'bx-door-open', null, request()->routeIs('tenant.dashboard')],
            't_pay' => ['Payment', route('tenant.payments'), 'bx-wallet', null, request()->routeIs('tenant.payments')],
            't_payhist' => ['Payment history', route('tenant.payment-history'), 'bx-receipt', null, request()->routeIs('tenant.payment-history')],
            't_req' => ['Maintenance request', route('tenant.maintenance'), 'bx-wrench', null, request()->routeIs('tenant.maintenance')],
            't_rep' => ['Your repairs', route('tenant.repairs'), 'bx-list-check', null, request()->routeIs('tenant.repairs')],
            't_app' => ['Applications', route('tenant.applications'), 'bx-file', null, request()->routeIs('tenant.applications')],
            'l_rooms' => ['My rooms', route('landlord.dashboard'), 'bx-door-open', null, request()->routeIs('landlord.dashboard')],
            'l_apps' => ['Applicants', route('landlord.applicants'), 'bx-user-check', null, request()->routeIs('landlord.applicants')],
            'l_ten' => ['Tenants', route('landlord.tenants'), 'bx-group', null, request()->routeIs('landlord.tenants')],
            'l_rep' => ['Repairs', route('landlord.maintenance'), 'bx-wrench', null, request()->routeIs('landlord.maintenance')],
            'l_con' => ['Rental contract', route('landlord.contract'), 'bx-file', null, request()->routeIs('landlord.contract')],
            'a_dash' => ['Overview', route('admin.dashboard'), 'bx-grid-alt', null, request()->routeIs('admin.dashboard')],
            'a_ver' => ['Verify users', route('admin.dashboard') . '#users', 'bx-user-check', null, false],
            'a_ten' => ['Tenants', route('admin.tenants'), 'bx-group', null, request()->routeIs('admin.tenants')],
            'a_fin' => ['Finance', route('admin.finance'), 'bx-money', null, request()->routeIs('admin.finance')],
            'a_rep' => ['Repairs', route('admin.maintenance'), 'bx-wrench', null, request()->routeIs('admin.maintenance')],
        };

        return ['key' => $key, 'label' => $label, 'url' => $url, 'icon' => $icon, 'short' => $short ?? $label, 'current' => $current];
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
