<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The top bar of the public pages (partials/public-nav): plain words, the user's own pages when logged in,
 * the current page marked, an account menu that opens on click, and the phone tabs + Menu.
 */
class PublicNavTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', ?string $name = 'Kobe Bryant'): User
    {
        $u = User::create(['name' => $name, 'age' => 22, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    /** The desktop tab with this label, as HTML (or null). */
    private function tab(string $html, string $label): ?string
    {
        return preg_match('~<a class="pn-tl"[^>]*>(?:(?!</a>).)*' . preg_quote($label, '~') . '</a>~s', $html, $m) ? $m[0] : null;
    }

    public function test_guest_sees_the_public_pages_and_log_in_and_sign_up(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        foreach (['Home', 'Find a room', 'How it works', 'For landlords'] as $label) {
            $this->assertNotNull($this->tab($html, $label), "tab $label");
        }
        $this->assertStringContainsString('href="' . route('login') . '">Log in</a>', $html);
        $this->assertStringContainsString('href="' . route('register') . '">Sign up</a>', $html);
        $this->assertStringContainsString('href="' . route('how') . '"', $html);
        $this->assertStringContainsString('href="' . route('home') . '#plans"', $html);
        // No account menu and none of the logged-in pages.
        $this->assertStringNotContainsString('pn-acct-menu', $html);
        $this->assertStringNotContainsString(route('account'), $html);
        $this->assertStringNotContainsString('My room', $html);
        $this->assertStringNotContainsString('>Dashboard<', $html);
    }

    public function test_the_current_page_is_marked(): void
    {
        $home = $this->get('/')->getContent();
        $this->assertStringContainsString('aria-current="page"', $this->tab($home, 'Home'));
        $this->assertStringNotContainsString('aria-current', $this->tab($home, 'Find a room'));

        $rooms = $this->get('/rooms')->getContent();
        $this->assertStringContainsString('aria-current="page"', $this->tab($rooms, 'Find a room'));
        $this->assertStringNotContainsString('aria-current', $this->tab($rooms, 'Home'));

        // One room counts as "Find a room".
        $room = Room::create(['room_name' => 'Room 201', 'price' => 4500, 'description' => 'x', 'max_occupants' => 2]);
        $this->assertStringContainsString('aria-current="page"', $this->tab($this->get('/rooms/' . $room->room_id)->getContent(), 'Find a room'));

        $how = $this->get('/how-it-works')->assertOk()->assertSee('How RSYNC works')->getContent();
        $this->assertStringContainsString('aria-current="page"', $this->tab($how, 'How it works'));
    }

    public function test_tenant_sees_the_public_pages_and_an_account_menu_with_their_pages(): void
    {
        $html = $this->actingAs($this->user('t@gmail.com'))->get('/rooms')->getContent();

        // The top bar stays the public one: the tenant's pages are in the left panel of the tenant area.
        foreach (['Home', 'Find a room', 'How it works'] as $label) {
            $this->assertNotNull($this->tab($html, $label), "tab $label");
        }
        foreach (['My room', 'Payment', 'Payment history', 'Maintenance request', 'Your repairs', 'Applications'] as $label) {
            $this->assertNull($this->tab($html, $label), "no tab $label");
        }

        // Account menu: a button that opens a hidden menu with every tenant page, Account and Log out.
        $this->assertStringContainsString('<button type="button" class="pn-acct-btn" data-pn-toggle aria-expanded="false" aria-controls="pn-acct-menu">', $html);
        $pages = [route('tenant.dashboard'), route('tenant.payments'), route('tenant.payment-history'), route('tenant.maintenance'), route('tenant.repairs'), route('tenant.applications')];
        $pattern = '~<div class="pn-pop" id="pn-acct-menu" hidden>.*' . implode('.*', array_map(fn ($url) => preg_quote($url, '~'), $pages))
            . '.*' . preg_quote(route('account'), '~') . '.*' . preg_quote(route('logout'), '~') . '.*Log out~s';
        $this->assertMatchesRegularExpression($pattern, $html);
        foreach (['My room', 'Payment', 'Payment history', 'Maintenance request', 'Your repairs', 'Applications'] as $label) {
            $this->assertStringContainsString('>' . $label . '</a>', $html, "menu $label");
        }
        $this->assertStringContainsString('Kobe B.', $html);
        $this->assertStringContainsString('Tenant · t@gmail.com', $html);

        // No guest buttons, no landlord or admin pages.
        $this->assertStringNotContainsString('>Log in</a>', $html);
        $this->assertStringNotContainsString('>Sign up</a>', $html);
        $this->assertStringNotContainsString(route('landlord.applicants'), $html);
        $this->assertStringNotContainsString(route('admin.finance'), $html);
    }

    public function test_landlord_and_sublessor_see_the_landlord_pages(): void
    {
        foreach (['landlord', 'sublessor'] as $role) {
            $html = $this->actingAs($this->user("$role@gmail.com", $role))->get('/')->getContent();

            $this->assertStringContainsString('href="' . route('landlord.dashboard') . '"', $this->tab($html, 'My rooms'));
            $this->assertStringContainsString('href="' . route('landlord.applicants') . '"', $this->tab($html, 'Applicants'));
            $this->assertStringContainsString('href="' . route('landlord.tenants') . '"', $this->tab($html, 'Tenants'));
            $this->assertStringContainsString('href="' . route('landlord.maintenance') . '"', $this->tab($html, 'Repairs'));
            $this->assertStringContainsString('Rental contract', $html);
            $this->assertStringNotContainsString('#payments', $html);
            $this->assertStringNotContainsString('>Log in</a>', $html);
        }
    }

    public function test_admin_sees_the_admin_pages_in_plain_words(): void
    {
        $html = $this->actingAs($this->user('a@gmail.com', 'admin'))->get('/')->getContent();

        $this->assertStringContainsString('href="' . route('admin.dashboard') . '"', $this->tab($html, 'Overview'));
        $this->assertStringContainsString('href="' . route('admin.dashboard') . '#users"', $this->tab($html, 'Verify users'));
        $this->assertNotNull($this->tab($html, 'Finance'));
        $this->assertStringNotContainsString('>Dashboard<', $html);
    }

    public function test_someone_without_a_name_yet_sees_the_first_part_of_their_email(): void
    {
        $user = $this->user('new.student@gmail.com', 'tenant');
        \Illuminate\Support\Facades\DB::table('users')->where('user_id', $user->user_id)->update(['name' => null]);   // as right after signing up

        $this->actingAs($user->fresh())->get('/')
            ->assertSee('<span class="pn-name">new.student</span>', false)
            ->assertSee('Tenant · new.student@gmail.com');
    }

    public function test_phone_tabs_and_menu(): void
    {
        $guest = $this->get('/')->getContent();
        $this->assertStringContainsString('<button type="button" class="pn-tab" data-pn-toggle aria-expanded="false" aria-controls="pn-sheet">', $guest);
        $this->assertStringContainsString('<div class="pn-sheet" id="pn-sheet" role="dialog" aria-modal="true" aria-label="Menu" hidden>', $guest);
        $this->assertStringContainsString('data-pn-close', $guest);
        $this->assertMatchesRegularExpression('~<div class="pn-sheet-foot">\s*<a class="pn-btn pn-line" href="' . preg_quote(route('login'), '~') . '">Log in</a>\s*<a class="pn-btn pn-dark" href="' . preg_quote(route('register'), '~') . '">Sign up</a>~', $guest);

        $tenant = $this->actingAs($this->user('t@gmail.com'))->get('/')->getContent();
        $this->assertMatchesRegularExpression('~<nav class="pn-tabs".*Home.*Find room.*Account.*Menu</button>~s', $tenant);
        $this->assertMatchesRegularExpression('~<div class="pn-sheet-foot">\s*<a class="pn-btn pn-line" href="' . preg_quote(route('logout'), '~') . '">~', $tenant);
    }
}
