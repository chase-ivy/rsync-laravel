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
                'list' => [['t_room', 't_pay', 't_rep', 't_app'], ['rooms', 'account'], ['terms', 'privacy']],
            ],
            'landlord' => [
                // "Repairs" opens a small menu (New / In progress / Done) on laptops; the phone Menu lists the three.
                // Pages used less often (contract, ratings, plan) sit in the account menu so the tab row stays short.
                'main' => ['l_rooms', 'l_apps', 'l_ten', 'l_bil', 'l_rep'],
                'tabs' => ['l_rooms', 'l_apps', 'l_ten'],
                'extra' => ['l_fin', 'l_cons', 'l_con', 'l_rev', 'l_sub'],
                'list' => [['l_rooms', 'l_apps', 'l_ten', 'l_bil', 'l_rep_new', 'l_rep_ip', 'l_rep_done'], ['l_fin', 'l_cons', 'l_con', 'l_rev', 'l_sub'], ['home', 'account'], ['terms', 'privacy']],
            ],
            'admin' => [
                // Platform work only (Phase A): to-do home, landlord documents, reports, accounts. Less used pages sit
                // in the account menu. No money, contracts, repairs or tenants' files.
                'main' => ['a_home', 'a_ver', 'a_rep', 'a_acc'],
                'tabs' => ['a_home', 'a_ver', 'a_rep'],
                'extra' => ['a_fb', 'a_del', 'a_sub', 'a_log'],
                'list' => [['a_home', 'a_ver', 'a_rep', 'a_acc'], ['a_fb', 'a_del', 'a_sub', 'a_log'], ['home', 'account'], ['terms', 'privacy']],
            ],
            default => [
                'main' => ['home', 'rooms', 'how', 'landlords'],
                'tabs' => ['home', 'rooms', 'login'],
                'extra' => [],
                'list' => [['home', 'rooms', 'how', 'landlords'], ['terms', 'privacy']],
            ],
        };

        // Landlords: how many repairs wait in New and In progress (one small grouped query), shown in the Repairs menu.
        $counts = match ($role) {
            'landlord' => self::repairCounts($user),
            'admin' => self::adminCounts(),
            default => [],
        };
        // Phase B: a tenant with 2 or more rooms sees "My rooms", and the chosen room (?room=) stays chosen across the
        // tabs (each page checks the number again; an unknown one is ignored).
        $tenantRooms = $role === 'tenant' ? \App\Support\TenantRooms::count($user) : 0;
        $room = $tenantRooms > 1 ? \App\Support\TenantRooms::requested(request()) : null;
        $link = function (string $key) use ($counts, $tenantRooms, $room) {
            $l = self::link($key);
            if ($key === 't_room' && $tenantRooms > 1) {
                $l['label'] = $l['short'] = 'My rooms';
            }
            if ($room && in_array($key, ['t_room', 't_pay', 't_rep'], true)) {
                $l['url'] .= '?room=' . $room;
            }
            foreach ($l['children'] ?? [] as $i => $c) {
                $l['children'][$i]['count'] = isset($c['status']) ? ($counts[$c['status']] ?? null) : null;
            }
            if (isset($l['status'], $counts[$l['status']])) {
                $l['count'] = $counts[$l['status']];
            }

            return $l;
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
            'l_bil' => ['Bills', route('landlord.bills'), 'bx-receipt', null, request()->routeIs('landlord.bills')],
            // Repairs: the top-bar drop-down (l_rep) and its three lists. Each list is the same page with ?status=.
            'l_rep' => ['Repairs', route('landlord.maintenance'), 'bx-wrench', null, request()->routeIs('landlord.maintenance')],
            'l_rep_new' => ['Repairs: New', route('landlord.maintenance', ['status' => 'Pending']), 'bx-envelope', 'New', self::onRepairList('Pending')],
            'l_rep_ip' => ['Repairs: In progress', route('landlord.maintenance', ['status' => 'In Progress']), 'bx-wrench', 'In progress', self::onRepairList('In Progress')],
            'l_rep_done' => ['Repairs: Done', route('landlord.maintenance', ['status' => 'Completed']), 'bx-check-circle', 'Done', self::onRepairList('Completed')],
            'l_sub' => ['Subscription', route('landlord.subscription'), 'bx-credit-card', null, request()->routeIs('landlord.subscription')],
            'l_rev' => ['Ratings and reviews', route('landlord.reviews'), 'bx-star', null, request()->routeIs('landlord.reviews')],
            'l_con' => ['Contract format', route('landlord.contract'), 'bx-file', null, request()->routeIs('landlord.contract')],
            'l_cons' => ['All contracts', route('landlord.contracts'), 'bx-folder-open', null, request()->routeIs('landlord.contracts')],
            'l_fin' => ['Money', route('landlord.finance'), 'bx-wallet', null, request()->routeIs('landlord.finance', 'landlord.transactions')],
            'a_home' => ['Home', route('admin.dashboard'), 'bx-home-alt', null, request()->routeIs('admin.dashboard')],
            'a_ver' => ['Verifications', route('admin.verifications'), 'bx-id-card', 'Verify', request()->routeIs('admin.verifications')],
            'a_rep' => ['Reports', route('admin.reports'), 'bx-flag', null, request()->routeIs('admin.reports', 'admin.messages')],
            'a_acc' => ['Accounts', route('admin.accounts'), 'bx-group', null, request()->routeIs('admin.accounts')],
            'a_fb' => ['Ratings and feedback', route('admin.feedback'), 'bx-star', 'Ratings', request()->routeIs('admin.feedback')],
            'a_del' => ['Deletion requests', route('admin.deletions'), 'bx-user-x', 'Deletions', request()->routeIs('admin.deletions')],
            'a_sub' => ['Landlord plans', route('admin.subscriptions'), 'bx-credit-card', 'Plans', request()->routeIs('admin.subscriptions')],
            'a_log' => ['Activity log', route('admin.activity'), 'bx-history', 'Activity', request()->routeIs('admin.activity')],
            'terms' => ['Terms and conditions', route('terms'), 'bx-file', 'Terms', request()->routeIs('terms')],
            'privacy' => ['Privacy notice', route('privacy'), 'bx-shield-quarter', 'Privacy', request()->routeIs('privacy')],
        };

        $out = ['key' => $key, 'label' => $label, 'url' => $url, 'icon' => $icon, 'short' => $short ?? $label, 'current' => $current];
        $status = ['l_rep_new' => 'Pending', 'l_rep_ip' => 'In Progress', 'a_ver' => 'verifications', 'a_rep' => 'reports', 'a_del' => 'deletions'][$key] ?? null;
        if ($status) {
            $out['status'] = $status;   // the menu shows how many are waiting (Done has no count)
            $out['countWord'] = str_starts_with($key, 'a_') ? ['waiting', 'waiting'] : ['request', 'requests'];
        }
        if ($key === 'l_rep') {
            $out['children'] = array_map(fn (string $k) => self::link($k), ['l_rep_new', 'l_rep_ip', 'l_rep_done']);
        }

        return $out;
    }

    /** Pending and In Progress repair requests in the landlord's own rooms: ['Pending' => n, 'In Progress' => n]. */
    private static function repairCounts(User $user): array
    {
        $rows = \App\Models\MaintenanceRequest::query()
            ->whereIn('status', ['Pending', 'In Progress'])
            ->whereIn('room_id', \App\Models\Room::where('owner_id', $user->user_id)->select('room_id'))
            ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        return ['Pending' => (int) ($rows['Pending'] ?? 0), 'In Progress' => (int) ($rows['In Progress'] ?? 0)];
    }

    /** Admin: how many verifications, reports and deletion requests wait (shown on the tabs; 0 shows nothing). */
    private static function adminCounts(): array
    {
        $c = AdminQueues::counts();

        return array_filter(['verifications' => $c['verifications'], 'reports' => $c['reports'], 'deletions' => $c['deletions']]);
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
