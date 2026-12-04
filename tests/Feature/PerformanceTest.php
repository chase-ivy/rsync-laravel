<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\RoomImage;
use App\Models\Tenancy;
use App\Models\Transaction;
use App\Models\User;
use App\Support\RoomFilters;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Speed work for remote Supabase: fewer queries and smaller pages, same features.
 * Pagination, the cached room list (and when it is cleared), one UPDATE for read notices,
 * indexes, lazy images, the verification email after the response, and smaller photos.
 */
class PerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', bool $verified = true): User
    {
        $u = User::create(['name' => ucfirst(strtok($email, '@')), 'age' => 30, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        if ($verified) {
            $u->markEmailAsVerified();
        }

        return $u;
    }

    private function room(string $name, array $extra = []): Room
    {
        return Room::create(array_merge([
            'room_name' => $name, 'price' => 3000, 'description' => 'Nice', 'status' => 'Available',
            'max_occupants' => 2, 'address' => '1 Kisad Rd, Brgy. Kisad',
        ], $extra));
    }

    private function queriesDuring(callable $fn): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $fn();
        $log = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return $log;
    }

    // ---------------------------------------------------------------- pagination

    public function test_rooms_page_shows_24_cards_a_page_and_keeps_the_filters(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->room(sprintf('Room %02d', $i), ['max_occupants' => $i <= 27 ? 2 : 1]);
        }

        $first = $this->get('/rooms')->assertOk();
        $this->assertSame(24, substr_count($first->getContent(), 'class="card"'));
        $first->assertSee('30 rooms', false)->assertSee('showing 24')->assertSee('Page 1 of 2')
            ->assertSee('/rooms?page=2#rooms', false);

        $second = $this->get('/rooms?page=2')->assertOk();
        $this->assertSame(6, substr_count($second->getContent(), 'class="card"'));
        $second->assertSee('Room 01')->assertDontSee('Room 30')->assertSee('rel="prev"', false);

        // A filter stays in the page links; a page past the end shows the last page.
        $this->get('/rooms?type=two')->assertOk()->assertSee('type=two&amp;page=2', false);
        $this->assertSame(6, substr_count($this->get('/rooms?page=9')->getContent(), 'class="card"'));

        // Few rooms: no page links at all.
        Room::where('room_id', '>', 5)->get()->each->delete();
        $this->get('/rooms')->assertOk()->assertDontSee('class="pager"', false);
    }

    public function test_admin_lists_are_paged_and_totals_still_count_everything(): void
    {
        $admin = $this->user('admin@gmail.com', 'admin');
        $room = $this->room('Room A', ['max_occupants' => 100]);
        $tenants = collect(range(1, 30))->map(fn ($i) => $this->user("t$i@gmail.com"));
        foreach ($tenants as $i => $t) {
            Tenancy::create(['room_id' => $room->room_id, 'user_id' => $t->user_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
            MaintenanceRequest::create(['tenant_id' => $t->user_id, 'room_id' => $room->room_id, 'description' => "Issue $i", 'status' => $i < 10 ? 'Completed' : 'Pending']);
            Transaction::create(['transaction_id' => sprintf('202605-RM%02d', $i + 1), 'type' => 'Rental Payment', 'amount' => 100, 'date' => '2026-05-01', 'status' => 'Completed']);
        }
        foreach (range(1, 28) as $i) {
            $this->user("new$i@gmail.com", 'tenant', false);   // unverified: listed in Verify Users
        }

        $m = $this->actingAs($admin)->get('/admin/maintenance')->assertOk();
        $m->assertSee('<strong>Total Requests:</strong> 30', false)->assertSee('<strong>Completed:</strong> 10', false)
            ->assertSee('<strong>Pending:</strong> 20', false)->assertSee('Page 1 of 2');
        $this->assertSame(50, substr_count($m->getContent(), '<td>MR-') + substr_count($m->getContent(), '<td>MSR-'));
        $this->actingAs($admin)->get('/admin/maintenance?page=2')->assertOk()->assertSee('Page 2 of 2');

        $t = $this->actingAs($admin)->get('/admin/tenants')->assertOk();
        $t->assertSee('58 tenant accounts')->assertSee('tenants_page=2', false)->assertSee('contracts_page=2', false)->assertSee('status_page=2', false);
        // Every running contract is still in the Update Contract select.
        $this->assertSame(30, substr_count($t->getContent(), 'data-start="2026-01-01"'));
        $this->actingAs($admin)->get('/admin/tenants?tenants_page=2&contracts_page=2')->assertOk()
            ->assertSee('Page 2 of 3')->assertSee('contracts_page=2&amp;tenants_page=1#tenants', false);

        $f = $this->actingAs($admin)->get('/admin/finance')->assertOk();
        $this->assertSame(25, substr_count($f->getContent(), '<td>202605-RM'));
        $f->assertSee('/admin/finance?page=2#transactions', false);

        $d = $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
        $d->assertSee('users_page=2', false);
        $this->actingAs($admin)->get('/admin/dashboard?users_page=3')->assertOk()->assertSee('New28')->assertDontSee('t1@gmail.com');
    }

    // ---------------------------------------------------------------- cached room list

    public function test_live_search_uses_the_cached_list_without_queries_or_a_session(): void
    {
        $this->room('Pine Loft');
        $this->getJson('/rooms/suggest?q=pine')->assertOk();   // fills the cache

        $res = null;
        $queries = $this->queriesDuring(function () use (&$res) {
            $res = $this->getJson('/rooms/suggest?q=pine');
        });
        $res->assertOk()->assertJsonFragment(['label' => 'Pine Loft']);
        $this->assertSame([], $queries);
        $this->assertNull($res->headers->getCookies()[0] ?? null, 'no session cookie for the live search');
    }

    public function test_room_list_cache_is_cleared_when_rooms_photos_or_tenancies_change(): void
    {
        $labels = fn (string $q) => array_column($this->getJson('/rooms/suggest?q=' . $q)->json(), 'label');

        $room = $this->room('Maple House', ['max_occupants' => 1]);
        $this->assertSame(['Maple House'], $labels('maple'));

        // A change the app does not know about (straight SQL) is not seen while cached: the cache is used.
        DB::table('rooms')->insert(['room_name' => 'Maple Annex', 'price' => 1, 'status' => 'Available', 'max_occupants' => 1]);
        $this->assertSame(['Maple House'], $labels('maple'));

        // Created / updated / deleted rooms show up at once.
        $this->room('Maple Corner');
        $this->assertEqualsCanonicalizing(['Maple House', 'Maple Annex', 'Maple Corner'], $labels('maple'));
        $room->update(['room_name' => 'Oak House']);
        $this->assertSame(['Oak House'], $labels('oak'));
        Room::where('room_name', 'Maple Corner')->first()->delete();
        $this->assertSame(['Maple Annex'], $labels('maple'));

        // A tenancy that fills the room hides it; ending it shows it again.
        $tenant = $this->user('t@gmail.com');
        $stay = Tenancy::create(['room_id' => $room->room_id, 'user_id' => $tenant->user_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $this->assertSame([], $labels('oak'));
        $stay->update(['status' => 'Left']);
        $this->assertSame(['Oak House'], $labels('oak'));

        // A new cover photo is shown on the cards straight away.
        RoomImage::create(['room_id' => $room->room_id, 'filename' => 'cover-new.jpg', 'sort_order' => 0]);
        $this->get('/rooms')->assertSee('cover-new.jpg');
    }

    public function test_home_rooms_and_login_share_one_cached_query(): void
    {
        $this->room('Cedar Room');
        $this->get('/')->assertOk()->assertSee('Cedar Room');   // fills the cache

        foreach (['/', '/rooms', '/login', '/rooms?area=Kisad&max=5000'] as $url) {
            $queries = $this->queriesDuring(fn () => $this->get($url)->assertOk());
            $this->assertSame([], array_filter($queries, fn ($q) => str_contains($q, '"rooms"')), "$url reads the cached list");
        }
        $this->assertSame(['rooms' => 1, 'lowest' => 3000.0, 'areas' => 1], RoomFilters::stats());
    }

    // ---------------------------------------------------------------- notices

    public function test_opening_the_contract_marks_its_notices_read_with_one_update(): void
    {
        $tenant = $this->user('t@gmail.com');
        $room = $this->room('Room 7');
        $mine = Tenancy::create(['room_id' => $room->room_id, 'user_id' => $tenant->user_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $notice = fn (int $id) => $tenant->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'contract', 'data' => ['tenancy_id' => $id]]);
        foreach (range(1, 5) as $i) {
            $notice($mine->tenant_id);
        }
        $other = $notice($mine->tenant_id + 100);

        $queries = $this->queriesDuring(fn () => $this->actingAs($tenant)->get('/contracts/' . $mine->tenant_id)->assertOk());

        $this->assertCount(1, array_filter($queries, fn ($q) => str_starts_with($q, 'update "notifications"')));
        $this->assertSame(1, $tenant->unreadNotifications()->count());
        $this->assertNull($other->fresh()->read_at);
    }

    // ---------------------------------------------------------------- indexes

    public function test_performance_indexes_exist(): void
    {
        foreach ([
            'tenants' => ['tenants_room_id_status_index', 'tenants_user_id_status_index'],
            'room_images' => ['room_images_room_id_sort_order_image_id_index'],
            'notifications' => ['notifications_notifiable_read_at_index'],
            'payments' => ['payments_status_date_index', 'payments_user_id_status_index'],
            'maintenance_requests' => ['maintenance_requests_status_submitted_at_index'],
            'users' => ['users_role_index'],
            'transactions' => ['transactions_date_index'],
        ] as $table => $indexes) {
            foreach ($indexes as $index) {
                $this->assertTrue(Schema::hasIndex($table, $index), "$table.$index");
            }
        }
        $this->assertTrue(Schema::hasIndex('tenants', ['room_id', 'status']));
        $this->assertTrue(Schema::hasIndex('room_images', ['room_id', 'sort_order', 'image_id']));
    }

    // ---------------------------------------------------------------- images and assets

    public function test_room_photos_are_lazy_with_a_size(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room('Room 9', ['owner_id' => $landlord->user_id]);
        foreach (['a.jpg', 'b.jpg', 'c.jpg'] as $i => $file) {
            RoomImage::create(['room_id' => $room->room_id, 'filename' => $file, 'sort_order' => $i]);
        }
        $lazy = fn (string $html, string $file, string $size) => $this->assertMatchesRegularExpression(
            '/<img src="[^"]*' . preg_quote($file, '/') . '" alt="" loading="lazy" decoding="async" ' . $size . '/', $html);

        $dash = $this->actingAs($landlord)->get('/landlord/dashboard')->getContent();
        $lazy($dash, 'a.jpg', 'width="120" height="84"');   // the cover on the room card
        $page = $this->get('/rooms/' . $room->room_id)->getContent();
        $lazy($page, 'b.jpg', 'width="72" height="56"');
        $this->assertMatchesRegularExpression('/<img src="[^"]*a\.jpg" id="mainImgEl"/', $page, 'the big photo is not lazy');
        $lazy($this->get('/rooms')->getContent(), 'a.jpg', 'width="400" height="250"');
    }

    public function test_cdn_styles_do_not_block_the_page_and_leaflet_is_deferred(): void
    {
        $this->room('Pinned', ['latitude' => 16.41, 'longitude' => 120.59]);

        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>', $html);
        $this->assertStringContainsString('<link rel="preload" as="style" href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" onload=', $html);
        $this->assertStringContainsString('<script defer src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"', $html);
        $this->assertStringNotContainsString('boxicons@latest', $html);
        $this->assertDoesNotMatchRegularExpression('/<link[^>]+rel="stylesheet"[^>]*>(?!<\/noscript>)/', preg_replace('/<noscript>.*?<\/noscript>/s', '', $html));

        // No pins: no Leaflet at all.
        Room::query()->update(['latitude' => null, 'longitude' => null]);
        RoomFilters::forgetListed();
        $this->assertStringNotContainsString('leaflet', $this->get('/rooms')->getContent());
    }

    public function test_big_uploaded_photos_are_made_smaller_on_the_server_when_gd_is_there(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is not installed');
        }
        if (! function_exists('exif_read_data')) {
            // Without exif the app can't tell if a JPEG is rotated, so it keeps the original on purpose.
            $this->markTestSkipped('The exif extension is not installed');
        }
        $public = sys_get_temp_dir() . '/rsync-perf-public-' . uniqid();
        File::makeDirectory($public . '/images', 0755, true);
        $this->app->usePublicPath($public);

        // A noisy 2400x1800 photo (hundreds of kB, like a phone picture).
        $im = imagecreatetruecolor(2400, 1800);
        for ($y = 0; $y < 1800; $y += 4) {
            for ($x = 0; $x < 2400; $x += 4) {
                imagefilledrectangle($im, $x, $y, $x + 3, $y + 3, mt_rand(0, 0xFFFFFF));
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'big') . '.jpg';
        imagejpeg($im, $path, 90);
        $this->assertGreaterThan(300 * 1024, filesize($path));

        $landlord = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($landlord)->post('/landlord/rooms', [
            'room_name' => 'Big Photo Room', 'address' => '12 Lower Magsaysay Ave, Brgy. Lourdes', 'price' => '3900', 'max_occupants' => '2', 'description' => 'Quiet room near the school, with a bed, a study table and a window. No pets.',
            'images' => [new UploadedFile($path, 'phone.jpg', 'image/jpeg', null, true)],
        ])->assertRedirect('/landlord/dashboard');

        $stored = $public . '/images/' . RoomImage::value('filename');
        [$w, $h] = getimagesize($stored);
        $this->assertSame([1600, 1200], [$w, $h]);
        $this->assertLessThan(filesize($path), filesize($stored));
        File::deleteDirectory($public);
    }

    // ---------------------------------------------------------------- login

    public function test_verification_email_on_login_is_sent_after_the_response(): void
    {
        Notification::fake();
        $user = $this->user('new@gmail.com', 'tenant', false);
        $sentBeforeResponse = null;
        Event::listen(RequestHandled::class, function () use (&$sentBeforeResponse, $user) {
            $sentBeforeResponse = Notification::sent($user, VerifyEmail::class)->count();
        });

        $this->post('/login', ['email' => 'new@gmail.com', 'password' => 'secret123'])->assertRedirect();

        $this->assertSame(0, $sentBeforeResponse, 'the response is ready before the email is sent');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }
}
