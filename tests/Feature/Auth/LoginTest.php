<?php

namespace Tests\Feature\Auth;

use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Step 2 — behaviour of login.php / logout.php / oopPHP::login(), now in Laravel.
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    /** Create a user exactly like the legacy app did: password_hash(PASSWORD_DEFAULT), cost 10. */
    private function makeUser(string $email, string $role, string $password = 'secret123'): int
    {
        return DB::table('users')->insertGetId([
            'name' => ucfirst($role) . ' User',
            'age' => 21,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT, ['cost' => 10]),
            'role' => $role,
        ], 'user_id');
    }

    public function test_login_page_shows_the_form_with_csrf_token(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('<h1>Log in</h1>', false)
            ->assertSee('Log in to see your room, rent and messages.')
            ->assertSee('>Log in</button>', false)
            ->assertSee('>Back to home</a>', false)
            ->assertDontSee('Back to Home')
            ->assertDontSee('role="alert"', false)
            ->assertSee('name="_token"', false)
            ->assertDontSee('alert(', false);
    }

    public function test_tenant_goes_to_tenant_dashboard(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');

        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123'])
            ->assertRedirect(route('tenant.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_keep_me_logged_in_sets_the_remember_cookie(): void
    {
        $id = $this->makeUser('keep@gmail.com', 'tenant');

        $res = $this->post('/login', ['email' => 'keep@gmail.com', 'password' => 'secret123', 'remember' => '1']);
        $res->assertRedirect();
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));
        $this->assertNotNull($cookie, 'remember cookie was not set');
        $this->assertNotNull(DB::table('users')->where('user_id', $id)->value('remember_token'));
    }

    public function test_without_the_box_there_is_no_remember_cookie(): void
    {
        $this->makeUser('nokeep@gmail.com', 'tenant');

        $res = $this->post('/login', ['email' => 'nokeep@gmail.com', 'password' => 'secret123']);
        $res->assertRedirect();
        $this->assertNull(collect($res->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_')));
    }

    public function test_page_has_the_keep_me_logged_in_box(): void
    {
        $this->get('/login')->assertOk()->assertSee('name="remember"', false)->assertSee('Keep me logged in');
    }

    public function test_landlord_goes_to_landlord_dashboard(): void
    {
        $this->makeUser('mae@gmail.com', 'landlord');

        $this->post('/login', ['email' => 'mae@gmail.com', 'password' => 'secret123'])
            ->assertRedirect(route('landlord.dashboard'));
    }

    public function test_sublessor_goes_to_the_landlord_dashboard(): void
    {
        $this->makeUser('sub@gmail.com', 'sublessor');

        $this->post('/login', ['email' => 'sub@gmail.com', 'password' => 'secret123'])
            ->assertRedirect(route('landlord.dashboard'));   // sublessors rent out rooms too
    }

    public function test_email_is_case_insensitive_like_the_old_database(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');

        $this->post('/login', ['email' => 'KOBE@Gmail.com', 'password' => 'secret123'])
            ->assertRedirect(route('tenant.dashboard'));
    }

    public function test_wrong_password_shows_an_error_on_the_page_not_an_alert(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');

        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'wrong'])
            ->assertOk()
            ->assertDontSee('alert(', false)
            ->assertSee('role="alert"', false)
            ->assertSee("That email and password don&#039;t match. Try again or reset your password.", false)
            ->assertSee('value="kobe@gmail.com"', false)             // the email stays typed
            ->assertSeeInOrder(['id="pw"', 'autofocus'], false);   // the cursor goes to the password
        $this->assertGuest();
    }

    public function test_unknown_email_shows_the_same_error(): void
    {
        $this->post('/login', ['email' => 'nobody@gmail.com', 'password' => 'x'])
            ->assertOk()
            ->assertSee("That email and password don&#039;t match.", false)
            ->assertDontSee('alert(', false);
        $this->assertGuest();
    }

    public function test_five_wrong_tries_lock_the_login_for_a_minute(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');

        for ($i = 1; $i <= 4; $i++) {
            $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'wrong'])
                ->assertSee("don&#039;t match", false)->assertDontSee('Too many tries');
        }
        // 5th wrong try: locked, and the page says how long to wait.
        $this->post('/login', ['email' => 'Kobe@Gmail.com', 'password' => 'wrong'])
            ->assertOk()
            ->assertSee('Too many tries. Please wait 1 minute and try again.')
            ->assertSee('data-lock-seconds="60"', false);

        // Even the right password is refused while locked (email in any capitals), with the real seconds left.
        $this->travel(15)->seconds();
        $this->post('/login', ['email' => 'KOBE@gmail.com', 'password' => 'secret123'])
            ->assertSee('Too many tries. Please wait 45 seconds and try again.');
        $this->assertGuest();

        // Another person (other IP) is not locked out by these tries.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
            ->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123'])
            ->assertRedirect(route('tenant.dashboard'));
        $this->post('/logout');

        // After the minute: the right password works.
        $this->travel(46)->seconds();
        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123'])
            ->assertRedirect(route('tenant.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_a_successful_login_clears_the_wrong_tries(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');

        for ($i = 1; $i <= 4; $i++) {
            $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'wrong']);
        }
        $this->assertSame(4, RateLimiter::attempts('login-tries:kobe@gmail.com|127.0.0.1'));

        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123'])
            ->assertRedirect(route('tenant.dashboard'));
        $this->assertSame(0, RateLimiter::attempts('login-tries:kobe@gmail.com|127.0.0.1'));
        $this->post('/logout');

        // So 4 more wrong tries are still not a lock.
        for ($i = 1; $i <= 4; $i++) {
            $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'wrong'])->assertDontSee('Too many tries');
        }
    }

    public function test_links_are_dark_text_links(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('<a class="forgot-link" href="' . route('password.request') . '">Forgot password?</a>', false)
            ->assertSee('Don\'t have an account? <a href="' . route('register') . '">Create one</a>', false)
            ->assertDontSee('←');
    }

    public function test_login_does_not_rewrite_the_stored_password_hash(): void
    {
        $id = $this->makeUser('kobe@gmail.com', 'tenant');
        $before = DB::table('users')->where('user_id', $id)->value('password');

        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123']);

        $this->assertSame($before, DB::table('users')->where('user_id', $id)->value('password'));
    }

    public function test_session_id_changes_after_login(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');
        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123']);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_logout_asks_first_then_ends_the_session_with_a_message(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');
        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123']);
        $this->assertAuthenticated();

        // The link only shows the question; the person is still logged in and can cancel.
        $this->get('/logout')->assertOk()->assertSee('Log out of RSYNC?')->assertSee('Cancel');
        $this->assertAuthenticated();

        $this->post('/logout')->assertRedirect(route('login'))->assertSessionHas('status', 'You have been logged out.');
        $this->assertGuest();
    }

    public function test_logout_page_without_a_login_goes_to_the_login_page(): void
    {
        $this->get('/logout')->assertRedirect(route('login'));
    }

    public function test_logged_in_people_do_not_see_the_login_form_again(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');
        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123']);

        $this->get('/login')->assertRedirect(route('tenant.dashboard'));
    }

    public function test_private_pages_are_not_cached_by_the_browser(): void
    {
        $this->makeUser('kobe@gmail.com', 'tenant');
        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123']);

        $this->assertStringContainsString('no-store', $this->get('/tenant/dashboard')->headers->get('Cache-Control'));
    }

    public function test_wrong_role_page_ends_on_the_own_dashboard_with_a_message(): void
    {
        $this->makeUser('mae@gmail.com', 'landlord');
        $this->post('/login', ['email' => 'mae@gmail.com', 'password' => 'secret123']);

        $this->get('/tenant/dashboard')->assertRedirect(route('login'))->assertSessionHas('msg', 'err:You do not have access to that page.');
        $this->followingRedirects()->get('/tenant/dashboard')->assertSee('You do not have access to that page.');
    }

    public function test_tenant_dashboard_is_only_for_tenants(): void
    {
        $this->get('/tenant/dashboard')->assertRedirect(route('login'));

        $this->makeUser('mae@gmail.com', 'landlord');
        $this->post('/login', ['email' => 'mae@gmail.com', 'password' => 'secret123']);
        $this->get('/tenant/dashboard')->assertRedirect(route('login'));
        $this->post('/logout');

        $this->makeUser('kobe@gmail.com', 'tenant');
        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123']);
        $this->get('/tenant/dashboard')->assertOk()->assertSee('<h1>Hi, Tenant</h1>', false);
    }

    public function test_landlord_dashboard_is_only_for_landlords(): void
    {
        $this->get('/landlord/dashboard')->assertRedirect(route('login'));

        $this->makeUser('kobe@gmail.com', 'tenant');
        $this->post('/login', ['email' => 'kobe@gmail.com', 'password' => 'secret123']);
        $this->get('/landlord/dashboard')->assertRedirect(route('login'));
    }

    public function test_password_reset_message_is_shown_once(): void
    {
        $this->withSession(['reset_success' => 'Password updated. Please sign in.'])
            ->get('/login')
            ->assertSee('Password updated. Please sign in.');

        $this->get('/login')->assertDontSee('Password updated. Please sign in.');
    }

    public function test_old_php_addresses_redirect(): void
    {
        $this->get('/login.php')->assertRedirect('/login')->assertStatus(301);
        $this->get('/logout.php')->assertRedirect('/logout')->assertStatus(301);
    }

    public function test_left_side_uses_the_picture_in_public_brand_when_there_is_one(): void
    {
        $file = public_path('brand/login.jpg');
        $had = is_file($file);
        $backup = $had ? file_get_contents($file) : null;

        try {
            @unlink($file);
            $this->get('/login')->assertOk()
                ->assertDontSee('brand/login.jpg')
                ->assertDontSee('Access your dashboard')        // the left side is only a picture now
                ->assertSee('<label for="email">Email</label>', false);

            @mkdir(dirname($file), 0777, true);
            file_put_contents($file, 'x');
            $this->get('/login')->assertOk()->assertSee('brand/login.jpg?v=', false);
        } finally {
            $had ? file_put_contents($file, $backup) : @unlink($file);
        }
    }

    private function addRoom(string $name, int $price, string $address, int $max = 2): void
    {
        Room::create(['room_name' => $name, 'price' => $price, 'description' => 'x', 'status' => 'Available', 'max_occupants' => $max, 'address' => $address]);
    }

    public function test_picture_shows_the_three_live_room_numbers(): void
    {
        $this->addRoom('A', 3000, '1 Road, Brgy. Lourdes');
        $this->addRoom('B', 5000, '2 Road, Brgy. Aurora Hill', 4);
        $this->addRoom('C', 2500, '3 Road, Brgy. Lourdes', 1);
        $this->addRoom('D', 4000, '4 Road, Brgy. Irisan');

        $this->get('/login')->assertOk()
            ->assertSee('class="photo-stats"', false)
            ->assertSeeInOrder(['<b>4</b>', 'rooms with a free slot right now', '<b>₱2,500</b>', 'lowest rent per person', '<b>3</b>', 'barangays around Baguio'], false)
            ->assertDontSee('class="is-line"', false);

        // The numbers are also there after a wrong password.
        $this->post('/login', ['email' => 'nobody@gmail.com', 'password' => 'wrong'])->assertSee('rooms with a free slot right now');
    }

    public function test_small_numbers_are_replaced_by_plain_lines(): void
    {
        // No listed rooms: no numbers at all, three plain lines instead.
        $this->get('/login')->assertOk()
            ->assertSee('Back up the hill')
            ->assertDontSee('<b>', false)
            ->assertSeeInOrder(['Boarding houses and bed spaces in Baguio', 'Set a viewing time with the landlord', 'Pay and track rent in one place']);

        // 3 rooms in 2 barangays: the room count shows, the barangay count (2) does not.
        $this->addRoom('A', 3000, '1 Road, Brgy. Lourdes');
        $this->addRoom('B', 5000, '2 Road, Brgy. Aurora Hill', 4);
        $this->addRoom('C', 2500, '3 Road, Brgy. Lourdes', 1);
        $this->get('/login')->assertOk()
            ->assertSeeInOrder(['<b>3</b>', 'rooms with a free slot right now', '<b>₱2,500</b>', 'Pay and track rent in one place'], false)
            ->assertDontSee('barangays around Baguio')
            ->assertDontSee('<b>2</b>', false);
    }

    public function test_two_rooms_are_not_shown_as_a_number(): void
    {
        $this->addRoom('A', 3000, '1 Road, Brgy. Lourdes');
        $this->addRoom('B', 4000, '2 Road, Brgy. Irisan');

        $this->get('/login')->assertOk()
            ->assertDontSee('rooms with a free slot right now')
            ->assertSeeInOrder(['Boarding houses and bed spaces in Baguio', '<b>₱3,000</b>', 'Pay and track rent in one place'], false);
    }

    public function test_login_form_sits_in_a_white_card(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();
        // One card (main.signin): its top row has the logo and Back to home, then the form.
        $this->assertMatchesRegularExpression('~<main class="signin">\s*<div class="signin-top">\s*<a href="' . preg_quote(route('home'), '~') . '" class="box-logo"[^>]*>RS<span>Y</span>NC</a>\s*<a href="' . preg_quote(route('home'), '~') . '" class="back-link">Back to home</a>\s*</div>\s*<form method="POST" action="' . preg_quote(route('login.attempt'), '~') . '" class="signin-form">~', $html);
        $css = file_get_contents(resource_path('css/auth.css'));
        $this->assertStringContainsString('.page-login .signin{max-width:460px;min-height:0;background:#fff;border:1px solid rgba(0,0,0,.10);border-radius:20px;', $css);
        $this->assertStringContainsString('.page-login .right{align-items:center;', $css);   // centred up and down
        $this->assertStringNotContainsString('gradient', substr($css, strpos($css, '/* Login card')));

        // The wrong-password box is inside the card.
        $html = $this->post('/login', ['email' => 'nobody@gmail.com', 'password' => 'wrong'])->getContent();
        $this->assertMatchesRegularExpression('~<main class="signin">.*class="login-error".*</main>~s', $html);
    }
}
