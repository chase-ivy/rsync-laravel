<?php

namespace Tests\Feature;

use App\Models\Report;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Subscription;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Final-defense features: subscription plans (subscribe, upgrade, downgrade, cancel) and reports of listings / landlords. */
class SubscriptionAndReportsTest extends TestCase
{
    use RefreshDatabase;

    private string $publicDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publicDir = sys_get_temp_dir() . '/rsync-test-public-' . uniqid();
        File::makeDirectory($this->publicDir . '/images', 0755, true);
        $this->app->usePublicPath($this->publicDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicDir);
        parent::tearDown();
    }

    private function user(string $email, string $role): User
    {
        $u = User::create(['name' => 'Person One', 'age' => 30, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function room(User $owner, string $name = 'Room 201'): Room
    {
        return Room::create(['owner_id' => $owner->user_id, 'room_name' => $name, 'price' => 4000, 'status' => 'Available', 'max_occupants' => 2]);
    }

    private function roomForm(string $name): array
    {
        return ['room_name' => $name, 'address' => '12 Lower Magsaysay Ave', 'price' => '3900', 'max_occupants' => '2',
            'description' => 'Quiet room near the school, with a bed, a study table and a window. No pets.', 'images' => [UploadedFile::fake()->image('c.jpg')]];
    }

    // ───── plans ─────

    public function test_prices_follow_the_srs(): void
    {
        $this->assertSame(0.0, Subscription::price('starter', 'monthly'));
        $this->assertSame(399.0, Subscription::price('professional', 'monthly'));
        $this->assertSame(699.0, Subscription::price('enterprise', 'monthly'));
        $this->assertSame(3830.4, Subscription::price('professional', 'annual'));   // 399 x 12 less 20%
    }

    public function test_subscribe_then_upgrade_then_downgrade_then_cancel(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($me)->get('/landlord/subscription')->assertOk()->assertSee('You have not chosen a plan yet')->assertSee('Choose Professional');

        // Subscribe (yearly).
        $this->post('/landlord/subscription/subscribe', ['plan' => 'professional', 'billing' => 'annual'])->assertRedirect(route('landlord.subscription'))->assertSessionHas('sub_msg', 'You are subscribed to Professional, starting today.');
        $sub = Subscription::firstOrFail();
        $this->assertSame(['professional', 'annual', 'Active', 3830.4], [$sub->plan, $sub->billing, $sub->status, $sub->amount]);
        $this->assertNotNull($sub->renews_at);
        $this->get('/landlord/subscription')->assertSee('Your plan')->assertSee('Upgrade to Enterprise')->assertSee('Downgrade to Starter')->assertSee('Renews');

        // Subscribing again while active is refused; the way to change is upgrade / downgrade.
        $this->post('/landlord/subscription/subscribe', ['plan' => 'enterprise'])->assertSessionHas('sub_err');

        // Upgrade only goes up.
        $this->post('/landlord/subscription/upgrade', ['plan' => 'starter'])->assertSessionHas('sub_err', 'Please choose a bigger plan than your current one.');
        $this->post('/landlord/subscription/upgrade', ['plan' => 'enterprise', 'billing' => 'monthly'])->assertSessionHas('sub_msg');
        $this->assertSame('enterprise', $sub->fresh()->plan);
        $this->assertSame(699.0, $sub->fresh()->amount);

        // Downgrade only goes down, and not below the rooms already listed.
        $this->post('/landlord/subscription/downgrade', ['plan' => 'enterprise'])->assertSessionHas('sub_err', 'Please choose a smaller plan than your current one.');
        $this->room($me, 'A');
        $this->room($me, 'B');
        $this->post('/landlord/subscription/downgrade', ['plan' => 'starter'])->assertSessionHas('sub_err', fn ($e) => str_contains($e, 'You have 2 rooms but Starter allows 1'));
        $this->assertSame('enterprise', $sub->fresh()->plan);
        Room::where('room_name', 'B')->delete();
        // Merge: a downgrade waits for the end of the paid month (the paid plan keeps working until then).
        $this->post('/landlord/subscription/downgrade', ['plan' => 'starter'])->assertSessionHas('sub_msg', fn ($m) => str_contains($m, 'Your plan changes to Starter on'));
        $this->assertSame(['enterprise', 'starter'], [$sub->fresh()->plan, $sub->fresh()->pending_plan]);
        $this->get('/landlord/subscription')->assertSee('Changes to <b>Starter</b>', false)->assertSee('Keep Enterprise');
        // "Keep Enterprise" undoes it; downgrading again puts it back.
        $this->post('/landlord/subscription/keep')->assertSessionHas('sub_msg', 'You keep your Enterprise plan.');
        $this->assertNull($sub->fresh()->pending_plan);
        $this->post('/landlord/subscription/downgrade', ['plan' => 'starter']);
        // When the month is over, the plan is Starter.
        $this->travel(32)->days();
        $this->get('/landlord/subscription')->assertOk();
        $this->assertSame(['starter', 0.0, null, null], [$sub->fresh()->plan, $sub->fresh()->amount, $sub->fresh()->renews_at, $sub->fresh()->pending_plan]);

        // Cancel needs the confirm box. The free plan ends today.
        $this->post('/landlord/subscription/cancel')->assertSessionHas('sub_err', 'Please tick the box to confirm that you want to cancel.');
        $this->post('/landlord/subscription/cancel', ['confirm' => '1'])->assertSessionHas('sub_msg');
        $this->assertSame('Cancelled', $sub->fresh()->status);
        $this->get('/landlord/subscription')->assertSee('Ended')->assertSee('Choose Professional');
        $this->post('/landlord/subscription/cancel', ['confirm' => '1'])->assertSessionHas('sub_err', 'You have no active subscription to cancel.');

        // After cancelling, subscribe again.
        $this->post('/landlord/subscription/subscribe', ['plan' => 'starter'])->assertSessionHas('sub_msg');
        $this->assertSame('Active', $sub->fresh()->status);
    }

    public function test_a_cancelled_paid_plan_works_until_the_end_of_the_paid_period(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($me)->post('/landlord/subscription/subscribe', ['plan' => 'professional']);
        $this->post('/landlord/subscription/cancel', ['confirm' => '1'])->assertSessionHas('sub_msg', fn ($m) => str_contains($m, 'It keeps working until'));
        $sub = Subscription::firstOrFail();
        $this->assertTrue($sub->isActive());
        $this->assertNotNull($sub->ends_at);
        $this->post('/landlord/rooms', $this->roomForm('R1'))->assertSessionHas('msg', 'Room added successfully.');

        // Choosing the same plan again while it still runs undoes the cancel.
        $this->post('/landlord/subscription/subscribe', ['plan' => 'professional'])->assertSessionHas('sub_msg', fn ($m) => str_contains($m, 'continues'));
        $this->assertSame('Active', $sub->fresh()->status);
        $this->assertNull($sub->fresh()->ends_at);

        // Cancel again and let the month pass: no new rooms, the old one stays.
        $this->post('/landlord/subscription/cancel', ['confirm' => '1']);
        $this->travel(32)->days();
        $this->post('/landlord/rooms', $this->roomForm('R2'))->assertSessionHas('msg', fn ($m) => str_contains($m, 'subscription has ended'));
        $this->assertSame(1, Room::count());
    }

    public function test_the_plan_chosen_at_sign_up_is_saved_with_the_free_trial(): void
    {
        $this->post('/register', ['email' => 'new@gmail.com', 'password' => 'Secret123!x', 'password_confirmation' => 'Secret123!x', 'role' => 'landlord', 'plan' => 'Professional', 'agree' => '1']);
        $user = User::firstWhere('email', 'new@gmail.com');
        $this->assertNotNull($user);
        $sub = Subscription::firstWhere('user_id', $user->user_id);
        $this->assertSame(['professional', 'Active', 'monthly'], [$sub->plan, $sub->status, $sub->billing]);
        $this->assertTrue($sub->onTrial());

        $this->post('/register', ['email' => 'tn@gmail.com', 'password' => 'Secret123!x', 'password_confirmation' => 'Secret123!x', 'role' => 'tenant', 'agree' => '1']);
        $this->assertSame(1, Subscription::count());   // tenants have no plan
    }

    public function test_unknown_plans_are_refused_and_tenants_cannot_open_the_page(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($me)->post('/landlord/subscription/subscribe', ['plan' => 'platinum'])->assertSessionHas('sub_err', 'Please choose a plan.');
        $this->assertSame(0, Subscription::count());
        $this->actingAs($this->user('t@gmail.com', 'tenant'))->get('/landlord/subscription')->assertRedirect();
    }

    public function test_the_plan_decides_whether_a_room_can_be_added(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');

        // No plan chosen yet: not limited (older accounts keep working).
        $this->actingAs($me)->post('/landlord/rooms', $this->roomForm('R1'));
        $this->post('/landlord/rooms', $this->roomForm('R2'));
        $this->assertSame(2, Room::count());
        Room::query()->delete();

        // Starter = 1 room.
        $this->post('/landlord/subscription/subscribe', ['plan' => 'starter']);
        $this->post('/landlord/rooms', $this->roomForm('R1'))->assertSessionHas('msg', 'Room added successfully.');
        $this->post('/landlord/rooms', $this->roomForm('R2'))->assertSessionHas('msg', fn ($m) => str_contains($m, 'Your Starter plan allows 1 room'));
        $this->assertSame(1, Room::count());

        // Upgrading lifts the limit.
        $this->post('/landlord/subscription/upgrade', ['plan' => 'professional']);
        $this->post('/landlord/rooms', $this->roomForm('R2'))->assertSessionHas('msg', 'Room added successfully.');

        // Cancelled and the paid month is over: no new rooms, the old ones stay.
        $this->post('/landlord/subscription/cancel', ['confirm' => '1']);
        $this->travel(32)->days();
        $this->post('/landlord/rooms', $this->roomForm('R3'))->assertSessionHas('msg', fn ($m) => str_contains($m, 'subscription has ended'));
        $this->assertSame(2, Room::count());
    }

    // ───── reports ─────

    public function test_a_tenant_reports_a_listing_and_cannot_report_twice(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $tenant = $this->user('t@gmail.com', 'tenant');

        $this->get('/rooms/' . $room->room_id)->assertOk()->assertSee('Report a problem')->assertSee('to report it');
        $this->post('/reports', ['type' => 'listing', 'room_id' => $room->room_id, 'reason' => 'fake', 'message' => 'The photos are not of this room.'])->assertRedirect(route('login'));

        $this->actingAs($tenant)->get('/rooms/' . $room->room_id)->assertSee('Report this listing')->assertSee('Report the landlord');
        $this->post('/reports', ['type' => 'listing', 'room_id' => $room->room_id, 'reason' => 'fake', 'message' => 'The photos are not of this room.'])
            ->assertRedirect(route('rooms.show', $room->room_id) . '#report')->assertSessionHas('report_msg');
        $r = Report::firstOrFail();
        $this->assertSame(['listing', 'Fake or misleading listing', 'Pending', $tenant->user_id], [$r->type, $r->subject, $r->status, $r->user_id]);

        $this->post('/reports', ['type' => 'listing', 'room_id' => $room->room_id, 'reason' => 'price', 'message' => 'Another report on the same room.'])
            ->assertSessionHas('report_err', 'You already sent a report about this. The admin is still looking at it.');
        $this->assertSame(1, Report::count());

        // The reason and the text are checked.
        $other = $this->room($room->owner, 'Other');
        $this->post('/reports', ['type' => 'listing', 'room_id' => $other->room_id, 'reason' => 'nope', 'message' => 'Long enough message here'])->assertSessionHas('report_err', 'Please choose a reason from the list.');
        $this->post('/reports', ['type' => 'listing', 'room_id' => $other->room_id, 'reason' => 'fake', 'message' => 'short'])->assertSessionHas('report_err');
        $this->assertSame(1, Report::count());
    }

    public function test_only_a_tenant_who_dealt_with_the_room_can_report_its_landlord(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $stranger = $this->user('s@gmail.com', 'tenant');
        $renter = $this->user('t@gmail.com', 'tenant');
        Tenancy::create(['user_id' => $renter->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'status' => 'Active']);
        $body = ['type' => 'landlord', 'room_id' => $room->room_id, 'reason' => 'unfair', 'message' => 'Charged me a fee that was not in the contract.'];

        $this->actingAs($stranger)->post('/reports', $body)->assertSessionHas('report_err', 'You can report a landlord after you applied for or rented one of their rooms.');
        $this->assertSame(0, Report::count());

        $this->actingAs($renter)->post('/reports', $body)->assertSessionHas('report_msg');
        $this->assertSame('landlord', Report::first()->type);

        // Landlords and admins cannot send reports.
        $this->actingAs($landlord)->post('/reports', $body)->assertSessionHas('report_err', 'Only tenants can send reports.');
    }

    public function test_admin_reads_and_handles_reports(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        foreach (['a', 'b', 'c'] as $i) {
            $t = $this->user("$i@gmail.com", 'tenant');
            $this->actingAs($t)->post('/reports', ['type' => 'listing', 'room_id' => $room->room_id, 'reason' => 'rented', 'message' => 'It was already rented when I asked.']);
        }
        $this->assertSame(3, Report::count());

        $admin = $this->user('adm@gmail.com', 'admin');
        $this->actingAs($admin)->get('/admin/reports')->assertOk()->assertSee('Room is already rented')->assertSee('Flagged: 3 open reports');

        $id = Report::first()->report_id;
        $this->post("/admin/reports/$id/status", ['status' => 'Reviewed'])->assertRedirect();
        $this->assertSame('Reviewed', Report::find($id)->status);
        $this->post("/admin/reports/$id/status", ['status' => 'Resolved']);
        $this->assertSame('Resolved', Report::find($id)->status);
        $this->post("/admin/reports/$id/status", ['status' => 'Deleted'])->assertSessionHas('msg', 'err:Please choose Reviewed or Resolved.');
        $this->get('/admin/reports?status=open')->assertOk()->assertDontSee('Flagged: 3');   // only 2 open now

        $this->actingAs($landlord)->get('/admin/reports')->assertRedirect(route('login'));
    }
}
