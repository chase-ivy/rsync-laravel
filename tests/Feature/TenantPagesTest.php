<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\ContractNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The tenant's pages under the shared top bar (Option A "One home screen"): My room with Needs your attention,
 * and the Payments, Repairs and Applications pages.
 */
class TenantPagesTest extends TestCase
{
    use RefreshDatabase;

    private User $landlord;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-02 10:00', 'Asia/Manila'));
        $this->landlord = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
    }

    private function user(string $email, string $role = 'tenant', string $name = 'Kenneth Dela Cruz'): User
    {
        $u = User::create(['name' => $name, 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function rent(User $u, string $start = '2026-12-01', string $end = '2027-01-01', array $extra = []): Tenancy
    {
        $room = Room::create(['owner_id' => $this->landlord->user_id, 'room_name' => 'Black Room', 'price' => 5600, 'max_occupants' => 2, 'status' => 'Available', 'address' => '69 Upper Magsaysay Ave']);

        return Tenancy::create(['user_id' => $u->user_id, 'room_id' => $room->room_id, 'start_date' => $start, 'end_date' => $end, 'status' => 'Active', 'monthly_rent' => 5600] + $extra);
    }

    /** The "Needs your attention" list of My room. */
    private function attention(User $u): string
    {
        $html = $this->actingAs($u)->get('/tenant/dashboard')->assertOk()->getContent();
        preg_match('~<section class="card todo".*?</section>~s', $html, $m);

        return $m[0] ?? '';
    }

    // ───────────── Top bar ─────────────

    public function test_every_tenant_page_has_the_tenant_tabs_the_bell_and_marks_its_tab(): void
    {
        $me = $this->user('k@gmail.com');
        $me->notifyNow(ContractNotice::for($this->rent($me), ContractNotice::NEW), ['database']);

        foreach (['tenant.dashboard' => 'My room', 'tenant.payments' => 'Payments', 'tenant.repairs' => 'Repairs', 'tenant.applications' => 'Applications'] as $route => $label) {
            $html = $this->actingAs($me)->get(route($route))->assertOk()
                ->assertSeeInOrder(['>My room</a>', '>Payments</a>', '>Repairs</a>', '>Applications</a>', '>Find a room</a>'], false)
                ->assertSeeInOrder(['class="pn-acct"', 'class="pn-bell"', 'class="pn-phone-ava"'], false)
                ->assertSee('aria-label="Notices, 1 new"', false)
                ->assertDontSee('class="side"', false)          // the old left menu is gone
                ->assertDontSee('Browse Rooms')
                ->getContent();
            $this->assertMatchesRegularExpression('~<a class="pn-tl" href="' . preg_quote(route($route), '~') . '" aria-current="page"><i[^>]*></i>' . $label . '</a>~', $html);
            $this->assertSame(1, substr_count($html, 'class="pn-tl" href="' . route($route) . '" aria-current="page"'));
        }
    }

    public function test_the_new_pages_are_for_tenants_only(): void
    {
        foreach (['/tenant/payments', '/tenant/repairs', '/tenant/applications'] as $url) {
            auth()->logout();
            $this->get($url)->assertRedirect(route('login'));
            foreach (['landlord', 'sublessor', 'admin'] as $role) {
                $this->actingAs($this->user($role . substr(md5($url), 0, 6) . '@gmail.com', $role))->get($url)->assertRedirect(route('login'));
            }
            $this->actingAs($this->user('t' . substr(md5($url), 0, 6) . '@gmail.com'))->get($url)->assertOk();
        }
    }

    // ───────────── My room ─────────────

    public function test_my_room_shows_the_room_card(): void
    {
        $me = $this->user('k@gmail.com');
        $t = $this->rent($me, extra: ['accepted_at' => '2026-11-29 09:00:00']);

        $this->actingAs($me)->get('/tenant/dashboard')->assertOk()
            ->assertSee('<h1>Hi, Kenneth</h1>', false)
            ->assertDontSee('Good morning')->assertDontSee('in Baguio')   // no date or time of day any more
            ->assertSee('Black Room')->assertSee('69 Upper Magsaysay Ave')->assertSee('Renting now')
            ->assertSee('₱5,600')
            ->assertSee('Dec 1, 2026 to Jan 1, 2027')->assertSee('30 days left')
            ->assertSee('You accepted the contract on Nov 29, 2026')
            ->assertSee('Message Nora')->assertDontSee('Message landlord')
            ->assertSee('href="' . route('contracts.show', $t->tenant_id) . '"', false)
            ->assertSee('href="' . route('tenant.repairs') . '#repair-form"', false);
    }

    public function test_a_stay_that_has_not_started_says_starts_in_n_days(): void
    {
        $me = $this->user('k@gmail.com');
        $this->rent($me, '2026-12-07', '2027-01-07');

        $this->actingAs($me)->get('/tenant/dashboard')->assertSee('Starts in 5 days')->assertSee('Starts soon')->assertDontSee('days left');
    }

    public function test_attention_rent_due_today_until_a_payment_is_recorded(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 09:00', 'Asia/Manila'));
        $me = $this->user('k@gmail.com');
        $this->rent($me, extra: ['accepted_at' => now()]);

        $list = $this->attention($me);
        $this->assertStringContainsString('Rent is due today', $list);
        $this->assertStringContainsString('₱5,600 for December. Paid already? Record it so Nora can confirm it.', $list);
        $this->assertStringContainsString('href="' . route('tenant.payments') . '">Record payment</a>', $list);
        $this->assertStringNotContainsString('RSYNC', $list);   // the landlord confirms payments, never the RSYNC team

        Payment::create(['user_id' => $me->user_id, 'amount' => 5600, 'date' => '2026-12-01', 'status' => 'Pending']);
        $this->assertStringNotContainsString('Rent is', $this->attention($me));
    }

    public function test_attention_rent_overdue_and_due_soon(): void
    {
        $me = $this->user('k@gmail.com');
        $this->rent($me, '2026-10-05', '2027-04-05', ['accepted_at' => now()]);

        // Today is Dec 2: Nov 5 passed without a payment.
        $this->assertStringContainsString('Rent was due on Nov 5', $this->attention($me));

        // Paid for Nov 5: the next one (Dec 5) is in 3 days.
        Payment::create(['user_id' => $me->user_id, 'amount' => 5600, 'date' => '2026-11-04', 'status' => 'Verified']);
        $list = $this->attention($me);
        $this->assertStringContainsString('Rent is due in 3 days', $list);
        $this->assertStringContainsString('due Sat, Dec 5', $list);
    }

    public function test_attention_contract_not_accepted(): void
    {
        $me = $this->user('k@gmail.com');
        $t = $this->rent($me);
        Payment::create(['user_id' => $me->user_id, 'amount' => 5600, 'date' => '2026-12-01', 'status' => 'Pending']);

        $list = $this->attention($me);
        $this->assertStringContainsString('Review and accept your contract', $list);
        $this->assertStringContainsString('href="' . route('contracts.show', $t->tenant_id) . '">Review and accept</a>', $list);
        $this->actingAs($me)->get('/tenant/dashboard')->assertSee('You have not accepted the contract yet.')->assertSee('Accept contract');

        $t->update(['accepted_at' => now()]);
        $this->assertStringNotContainsString('Review and accept', $this->attention($me));
    }

    public function test_attention_repair_with_a_reply_or_in_progress(): void
    {
        $me = $this->user('k@gmail.com');
        $t = $this->rent($me, extra: ['accepted_at' => now()]);
        Payment::create(['user_id' => $me->user_id, 'amount' => 5600, 'date' => '2026-12-01', 'status' => 'Pending']);
        $new = MaintenanceRequest::create(['tenant_id' => $me->user_id, 'room_id' => $t->room_id, 'description' => 'Light is out', 'status' => 'Pending']);

        // A new request nobody answered yet is not something for the tenant to do.
        $this->assertStringNotContainsString('Light is out', $this->attention($me));

        $new->forceFill(['landlord_note' => 'I will <check> it'])->save();
        $list = $this->attention($me);
        $this->assertStringContainsString('Nora replied about a repair', $list);
        $this->assertStringContainsString('Nora replied: “I will &lt;check&gt; it”', $list);
        $this->assertStringContainsString('href="' . route('tenant.repairs') . '#repair-' . $new->request_id . '">See repair</a>', $list);

        $new->forceFill(['status' => 'In Progress'])->save();
        $this->assertStringContainsString('Your repair is in progress', $this->attention($me));

        $new->forceFill(['status' => 'Completed'])->save();
        $this->assertStringNotContainsString('repair', strtolower(strip_tags($this->attention($me))));
    }

    public function test_attention_nothing_to_do(): void
    {
        $me = $this->user('k@gmail.com');
        $this->rent($me, extra: ['accepted_at' => now()]);
        Payment::create(['user_id' => $me->user_id, 'amount' => 5600, 'date' => '2026-12-01', 'status' => 'Verified']);

        $list = $this->attention($me);
        $this->assertStringContainsString("You're all set.", html_entity_decode($list, ENT_QUOTES));
        $this->assertStringNotContainsString('<ul class="todo-list">', $list);
    }

    public function test_attention_viewing_time_from_the_landlord_when_not_renting(): void
    {
        $me = $this->user('k@gmail.com');
        $room = Room::create(['owner_id' => $this->landlord->user_id, 'room_name' => 'Pine Loft 2', 'price' => 5200, 'max_occupants' => 2, 'status' => 'Available']);
        $app = RoomApplication::create(['user_id' => $me->user_id, 'room_id' => $room->room_id, 'status' => 'Pending', 'applied_at' => now()]);
        $app->forceFill(['viewing_at' => '2026-12-05 16:00:00', 'viewing_status' => 'changed', 'viewing_proposed_by' => 'landlord'])->save();

        $this->actingAs($me)->get('/tenant/dashboard')
            ->assertSee('You are not renting a room yet')
            ->assertSee('The landlord suggests a viewing time')
            ->assertSee('Pine Loft 2: Sat, Dec 5 · 4:00 PM. Accept it or pick another time.')
            ->assertSee('href="' . route('tenant.applications') . '#application-' . $app->application_id . '"', false)
            ->assertSee('See all applications');
    }

    // ───────────── Forms go back to their page ─────────────

    public function test_forms_come_back_to_their_own_page(): void
    {
        $me = $this->user('k@gmail.com');
        $t = $this->rent($me);
        $room = Room::create(['owner_id' => $this->landlord->user_id, 'room_name' => 'Pine Loft 2', 'price' => 5200, 'max_occupants' => 2, 'status' => 'Available']);
        $app = RoomApplication::create(['user_id' => $me->user_id, 'room_id' => $room->room_id, 'status' => 'Pending', 'applied_at' => now()]);

        $this->actingAs($me)->post(route('tenant.payments.store'), ['amount' => '5600', 'date' => '2026-12-01'])->assertRedirect(route('tenant.payments'));
        $this->post(route('tenant.payments.store'), ['amount' => '', 'date' => '2026-12-01'])->assertRedirect(route('tenant.payments'))->assertSessionHasInput('date', '2026-12-01');
        $this->post(route('tenant.maintenance.store'), ['room_id' => $t->room_id, 'description' => 'Leak'])->assertRedirect(route('tenant.repairs'));
        $this->post(route('tenant.maintenance.store'), ['room_id' => $t->room_id, 'description' => ''])->assertRedirect(route('tenant.repairs'));
        $this->post(route('tenant.applications.viewing.propose', $app->application_id), ['viewing_date' => '2026-12-04', 'viewing_time' => '10:00'])
            ->assertRedirect(route('tenant.applications'));
        $this->post(route('tenant.applications.viewing.propose', $app->application_id), ['viewing_date' => '', 'viewing_time' => ''])
            ->assertRedirect(route('tenant.applications'))->assertSessionHas('viewing_reopen', $app->application_id);
        $this->post(route('tenant.applications.cancel', $app->application_id))->assertRedirect(route('tenant.applications'));
        $this->get('/tenant/applications')->assertSee('was cancelled');
    }

    // ───────────── Old links ─────────────

    public function test_old_section_links_lead_to_the_new_pages(): void
    {
        $me = $this->user('k@gmail.com');
        $html = $this->actingAs($me)->get('/tenant/dashboard')->getContent();

        // The hash never reaches the server: resources/js/tenant-dashboard.js sends #payments, #maintenance and
        // #applications on to their pages (keeping ?chat=). Phase B: no inline script any more (CSP).
        preg_match('~<head>.*</head>~s', $html, $head);
        $this->assertStringNotContainsString('<script>', $head[0]);
        $js = file_get_contents(resource_path('js/tenant-dashboard.js'));
        foreach (['payments', 'maintenance', 'applications'] as $hash) {
            $this->assertStringContainsString($hash . ':', $js);
        }
        $this->assertStringContainsString('location.replace(', $js);
    }

    public function test_contract_notice_opens_the_contract(): void
    {
        $me = $this->user('k@gmail.com');
        $t = $this->rent($me);
        $me->notifyNow(ContractNotice::for($t, ContractNotice::NEW), ['database']);
        $n = $me->notifications()->firstOrFail();
        $this->assertArrayNotHasKey('url', $n->data);
        $this->assertSame($t->tenant_id, $n->data['tenancy_id']);

        $this->actingAs($me)->get(route('notices.open', $n->id))->assertRedirect(route('contracts.show', $t->tenant_id));
        $this->assertNotNull($n->fresh()->read_at);

        // A notice with neither a link nor a contract still goes home.
        $me->notifications()->create(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'X', 'data' => ['title' => 'Hi']]);
        $other = $me->notifications()->where('type', 'X')->firstOrFail();
        $this->get(route('notices.open', $other->id))->assertRedirect(route('tenant.dashboard'));
    }
}
