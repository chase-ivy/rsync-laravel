<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use App\Notifications\ApplicationNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The Notices bell is in the landlord dashboard sidebar and in the public top bar.
 * Pages only count unread notices; the list comes from GET /notices when the bell opens.
 */
class NoticeBellTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'landlord'): User
    {
        $u = User::create(['name' => ucfirst(strtok($email, '@')) . ' Cruz', 'age' => 30, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function notice(User $to, string $title, ?string $url = null, bool $read = false, string $kind = 'applied'): string
    {
        $id = (string) Str::uuid();
        $to->notifications()->create([
            'id' => $id, 'type' => ApplicationNotice::class,
            'data' => ['kind' => $kind, 'title' => $title, 'message' => "Text of {$title}", 'url' => $url ?? route('landlord.applicants') . '#app-1'],
            'read_at' => $read ? now() : null,
        ]);
        $this->travel(1)->minutes();

        return $id;
    }

    public function test_bell_with_count_on_landlord_pages_and_public_navigation(): void
    {
        $l = $this->user('l@gmail.com');
        $this->notice($l, 'One');
        $this->notice($l, 'Two');
        $this->notice($l, 'Three');
        $this->notice($l, 'Old', read: true);

        foreach (['/landlord/dashboard', '/landlord/tenants', '/landlord/maintenance', '/landlord/applicants', '/'] as $url) {
            $page = $this->actingAs($l)->get($url)->assertOk();
            if ($url === '/') {
                $page->assertSeeInOrder(['class="pn-acct"', 'class="pn-bell"', 'class="pn-phone-ava"'], false);
            } else {
                $page->assertSeeInOrder(['id="landlord-sidebar"', 'class="pn-bell"'], false)
                    ->assertSee('href="' . route('landlord.dashboard') . '"', false)
                    ->assertSee('href="' . route('landlord.applicants') . '"', false);
            }
            $page->assertSee('aria-label="Notices, 3 new"', false)
                ->assertSee('aria-expanded="false" aria-controls="pn-notices"', false)
                ->assertSee('<span class="pn-badge" data-nt-badge aria-hidden="true">3</span>', false);
        }

        $s = $this->user('s@gmail.com', 'sublessor');
        $this->actingAs($s)->get('/landlord/dashboard')->assertSee('aria-label="Notices"', false)->assertDontSee('data-nt-badge', false);

        // Tenants keep their dashboard card; admins and guests get no bell.
        $this->actingAs($this->user('t@gmail.com', 'tenant'))->get('/rooms')->assertOk()->assertDontSee('pn-bell', false);
        $this->actingAs($this->user('a@gmail.com', 'admin'))->get('/')->assertOk()->assertDontSee('pn-bell', false);
        auth()->logout();
        $this->get('/')->assertOk()->assertDontSee('pn-bell', false);
    }

    public function test_my_rooms_has_no_notices_card_and_counts_once(): void
    {
        $l = $this->user('l@gmail.com');
        $this->notice($l, 'One');
        Room::create(['owner_id' => $l->user_id, 'room_name' => 'Black Room', 'price' => 5600, 'max_occupants' => 1, 'address' => '69 Upper Magsaysay Ave']);

        DB::enableQueryLog();
        $page = $this->actingAs($l)->get('/landlord/dashboard')->assertOk();
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $page->assertDontSee('id="notices"', false)->assertDontSee('landlord-notice-list', false)->assertDontSee('Text of One');
        $onNotifications = array_values(array_filter($queries, fn ($q) => str_contains($q, '"notifications"')));
        $this->assertCount(1, $onNotifications, 'only the unread count');
        $this->assertStringContainsString('count(*)', $onNotifications[0]);
    }

    public function test_list_endpoint_pages_and_only_shows_my_own(): void
    {
        $l = $this->user('l@gmail.com');
        foreach (range(1, 12) as $i) {
            $this->notice($l, "Notice {$i}", read: $i <= 2);
        }
        $this->notice($this->user('o@gmail.com'), 'Not mine');
        $this->notice($l, 'New message', kind: 'message');

        $first = $this->actingAs($l)->getJson('/notices')->assertOk()
            ->assertJsonPath('unread', 11)
            ->assertJsonPath('more', true)
            ->assertJsonCount(10, 'items')
            ->assertJsonPath('items.0.title', 'New message')
            ->assertJsonPath('items.0.icon', 'bx-message-rounded-dots')
            ->assertJsonPath('items.0.unread', true)
            ->assertJsonPath('items.1.icon', 'bx-user-plus')
            ->assertJsonPath('items.1.text', 'Text of Notice 12');
        $this->assertStringStartsWith(url('/notices/'), $first->json('items.0.url'));
        $this->assertSame('3 minutes ago', $first->json('items.1.time'));

        $this->getJson('/notices?skip=10')->assertOk()->assertJsonPath('more', false)->assertJsonCount(3, 'items')
            ->assertJsonPath('items.2.title', 'Notice 1')->assertJsonPath('items.2.unread', false);
        $this->getJson('/notices?skip=abc')->assertOk()->assertJsonCount(10, 'items');
        $this->assertStringNotContainsString('Not mine', $this->getJson('/notices?skip=0')->getContent() . $this->getJson('/notices?skip=10')->getContent());

        auth()->logout();
        $this->getJson('/notices')->assertUnauthorized();
        $this->get('/notices')->assertRedirect(route('login'));
    }

    public function test_opening_a_notice_marks_it_read_and_goes_to_its_page(): void
    {
        $l = $this->user('l@gmail.com');
        $id = $this->notice($l, 'One', route('landlord.tenants') . '?chat=t5#tenancy-5');
        $evil = $this->notice($l, 'Evil', 'https://evil.example/phish');
        $other = $this->notice($this->user('o@gmail.com'), 'Theirs');

        $this->actingAs($l)->get('/notices/' . $id)->assertRedirect(route('landlord.tenants') . '?chat=t5#tenancy-5');
        $this->assertNotNull($l->notifications()->find($id)->read_at);
        $this->get('/notices/' . $evil)->assertRedirect(route('landlord.dashboard'));   // only addresses on this site
        foreach (['//evil.example/x', '/\\evil.example', "/\t/evil.example", 'javascript:alert(1)', url('/') . '@evil.example', url('/') . '.evil.example/'] as $url) {
            $this->get('/notices/' . $this->notice($l, 'Evil', $url))->assertRedirect(route('landlord.dashboard'));
        }

        $this->get('/notices/' . $other)->assertNotFound();
        $this->assertNull(\Illuminate\Notifications\DatabaseNotification::find($other)->read_at);
        $this->get('/notices/not-a-uuid')->assertNotFound();
    }

    public function test_mark_all_as_read(): void
    {
        $l = $this->user('l@gmail.com');
        $o = $this->user('o@gmail.com');
        $this->notice($l, 'One');
        $this->notice($l, 'Two');
        $this->notice($o, 'Theirs');

        $this->actingAs($l)->postJson('/notices/read')->assertOk()->assertJson(['status' => 'success', 'unread' => 0]);
        $this->assertSame(0, $l->unreadNotifications()->count());
        $this->assertSame(1, $o->unreadNotifications()->count());

        $page = $this->get('/landlord/dashboard')->assertSee('aria-label="Notices"', false)->getContent();
        $this->assertMatchesRegularExpression('/data-nt-mark\s+hidden/', $page);   // no "Mark all as read" when nothing is new

        auth()->logout();
        $this->postJson('/notices/read')->assertUnauthorized();
    }
}
