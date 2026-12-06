<?php

namespace Tests\Feature\PhaseB;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Phase B: the 10 UI review issues (adviser options.md) and the CSP without inline scripts. */
class UiReviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', string $name = 'Kenneth Dela Cruz'): User
    {
        $u = User::create(['name' => $name, 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function world(): array
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $me = $this->user('k@gmail.com');
        $admin = $this->user('a@gmail.com', 'admin', 'Ana Admin');
        $room = Room::create(['owner_id' => $nora->user_id, 'room_name' => 'Lourdes Room 2B', 'price' => 4500, 'max_occupants' => 3, 'status' => 'Available', 'address' => '12 Lower Magsaysay']);
        $t = Tenancy::create(['user_id' => $me->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'status' => 'Active', 'monthly_rent' => 4500]);

        return [$nora, $me, $admin, $room, $t];
    }

    public function test_no_page_has_inline_scripts_or_handlers_and_the_csp_refuses_them(): void
    {
        [$nora, $me, $admin, $room, $t] = $this->world();
        $pages = [
            [null, ['/', '/rooms', '/rooms/' . $room->room_id, '/login', '/register', '/forgot-password', '/terms', '/privacy', '/how-it-works']],
            [$me, ['/tenant/dashboard', '/tenant/payments', '/tenant/repairs', '/tenant/applications', '/contracts/' . $t->tenant_id, '/contracts/' . $t->tenant_id . '/checklist', '/account']],
            [$nora, ['/landlord/dashboard', '/landlord/tenants', '/landlord/finance', '/landlord/contract', '/landlord/contract/preview', '/landlord/contracts/' . $t->tenant_id . '/edit', '/landlord/finance/report']],
            [$admin, ['/admin/dashboard', '/admin/verifications', '/admin/accounts']],
        ];
        foreach ($pages as [$who, $urls]) {
            foreach ($urls as $url) {
                $res = $who ? $this->actingAs($who)->get($url) : $this->get($url);
                $res->assertOk();
                $html = $res->getContent();
                $this->assertDoesNotMatchRegularExpression('/\son(click|error|load|change|submit|input)=/i', $html, "inline handler on $url");
                $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)(?![^>]*type="(application\/json|application\/ld\+json)")[^>]*>/i', $html, "inline script on $url");
                $this->assertStringNotContainsString("'unsafe-inline' https://unpkg.com", (string) $res->headers->get('Content-Security-Policy'));
            }
            $this->post('/logout');
        }
        $this->assertMatchesRegularExpression("/script-src 'self' https:\/\/unpkg\.com\/leaflet@1\.9\.4\//", SecurityHeaders::policy());
    }

    public function test_unpkg_is_pinned_to_the_package_paths_the_pages_load(): void
    {
        $policy = SecurityHeaders::policy();
        // The whole host is never allowed (any package there would be a script gadget).
        $this->assertDoesNotMatchRegularExpression('~https://unpkg\.com[ ;]~', $policy . ' ');
        $this->assertStringContainsString("script-src 'self' https://unpkg.com/leaflet@1.9.4/", $policy);
        $this->assertStringNotContainsString('boxicons', (string) str($policy)->after('script-src')->before(';'));

        // Every unpkg file the pages ask for is covered by a pinned path in the right directive.
        $html = $this->get('/')->getContent() . $this->get('/rooms')->getContent();
        preg_match_all('~https://unpkg\.com/[^"\'\s]+~', $html, $m);
        $this->assertNotEmpty($m[0]);
        foreach (array_unique($m[0]) as $url) {
            $this->assertTrue(str_starts_with($url, 'https://unpkg.com/' . SecurityHeaders::LEAFLET . '/')
                || str_starts_with($url, 'https://unpkg.com/' . SecurityHeaders::BOXICONS . '/'), "$url is not covered by the CSP");
        }
    }

    public function test_one_shared_top_bar_and_the_same_words_everywhere(): void
    {
        [$nora, $me, $admin, , $t] = $this->world();
        foreach ([[$me, '/contracts/' . $t->tenant_id], [$nora, '/landlord/finance'], [$admin, '/admin/dashboard'], [$me, '/tenant/repairs']] as [$who, $url]) {
            $this->actingAs($who)->get($url)->assertOk()->assertSee('data-public-nav', false)->assertSee('Log out')
                ->assertDontSee('Sign out')->assertDontSee('Back to Dashboard')->assertDontSee('>Maintenance<', false)->assertDontSee('>Finance<', false);
        }
        $this->actingAs($nora)->get('/landlord/dashboard')->assertSee('>Money<', false)->assertSee('>Contract format<', false)->assertSee('>Repairs<', false);
    }

    public function test_payment_confirmation_is_the_landlords_only(): void
    {
        [, $me] = $this->world();
        $this->actingAs($me)->get('/tenant/payments')->assertSee('Nora checks it')->assertDontSee('RSYNC team')->assertDontSee('admin');
    }

    public function test_home_and_sign_up_have_no_marketing_leftovers(): void
    {
        $this->world();
        $home = $this->get('/')->assertOk();
        foreach (['Hot</span>', 'Clean Booking System', 'Real-time Availability', 'bx-right-arrow-alt', 'bx-down-arrow-alt', 'Start your journey', '—'] as $old) {
            $home->assertDontSee($old, false);
        }
        $home->assertSee('For landlords: simple prices');
        $reg = $this->get('/register?role=landlord')->assertOk();
        foreach (['EMAIL', 'PASSWORD', 'Start your journey', '₱0/mo', 'Sign in'] as $old) {
            $reg->assertDontSee($old, false);
        }
        $reg->assertSee('Create account')->assertSee('Log in');
    }

    public function test_one_main_button_per_room_card(): void
    {
        [$nora, , , $room] = $this->world();
        $html = $this->actingAs($nora)->get('/landlord/dashboard')->assertOk()->getContent();
        preg_match('~<article class="rb" id="room-' . $room->room_id . '".*?</article>~s', $html, $card);
        $this->assertSame(1, substr_count($card[0], 'class="btn btn-dark"'));
        $this->assertStringContainsString('Add tenant', $card[0]);
        $this->assertStringContainsString('<details class="rb-menu">', $card[0]);
        $this->assertStringContainsString('Edit room', $card[0]);
        $this->assertStringContainsString('Delete room', $card[0]);

        // Someone waiting: the main button becomes Applicants.
        RoomApplication::create(['user_id' => $this->user('w@gmail.com')->user_id, 'room_id' => $room->room_id, 'status' => 'Pending', 'applied_at' => now()]);
        $html = $this->actingAs($nora)->get('/landlord/dashboard')->getContent();
        preg_match('~<article class="rb" id="room-' . $room->room_id . '".*?</article>~s', $html, $card);
        $this->assertSame(1, substr_count($card[0], 'class="btn btn-dark"'));
        $this->assertStringContainsString('See 1 applicant', $card[0]);
    }

    public function test_money_page_lists_first_and_folds_the_filters(): void
    {
        [$nora] = $this->world();
        $html = $this->actingAs($nora)->get('/landlord/finance')->assertOk()->assertDontSee('All shown')->getContent();
        $this->assertStringContainsString('<details class="fin-fold"', $html);
        $this->assertLessThan(strpos($html, 'id="f_q"'), strpos($html, 'class="fin-list-h"'));
    }

    public function test_status_words_are_the_short_set(): void
    {
        [$nora, $me, , , $t] = $this->world();
        $this->actingAs($nora)->get('/landlord/tenants')->assertSee('Waiting for Kenneth')->assertDontSee('Not accepted yet');
        $this->actingAs($me)->get('/tenant/payments')->assertDontSee('Waiting for confirmation');
    }
}
