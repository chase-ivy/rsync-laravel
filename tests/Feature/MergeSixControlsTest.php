<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\MaintenanceRequest;
use App\Models\Review;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\RoomInquiry;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Merge 6: contract controls (feature/lease-admin-update), repair severity and repair terms (repair-reports/contracts),
 * account suspension (feature/lease-admin-update), and the stricter rating / question rules added while porting
 * final-updates.
 */
class MergeSixControlsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role, string $name = 'Person One'): User
    {
        $u = User::create(['name' => $name, 'age' => 25, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function room(User $owner, array $o = []): Room
    {
        return Room::create($o + ['owner_id' => $owner->user_id, 'room_name' => 'Room 201', 'price' => 4000, 'status' => 'Available', 'max_occupants' => 2]);
    }

    private function templateForm(array $o = []): array
    {
        return $o + ['repairs_policy' => 'landlord', 'advance_months' => '1', 'deposit_months' => '2', 'deposit' => '',
            'early_payment_days' => '5', 'grace_period_days' => '3', 'late_fee_type' => 'fixed', 'late_fee_value' => '150',
            'deposit_return_days' => '30', 'termination_notice_days' => '60', 'terms' => "Rule one", 'house_rules' => "Quiet please",
            'repair_terms' => ['property_condition' => "Check the room together.\nTake photos."]];
    }

    // ───── contract controls ─────

    public function test_contract_controls_are_saved_copied_onto_the_contract_and_printed(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord', 'Lara Landlord');
        $this->actingAs($landlord)->get(route('landlord.contract'))->assertOk()->assertSee('Money</h2>', false)->assertSee('Utilities and house rules')->assertSee('Repairs and damage')->assertSee('Ending the contract')->assertSee('Your own repair wording');
        $this->post(route('landlord.contract.save'), $this->templateForm())->assertRedirect(route('landlord.contract'));
        $tpl = $landlord->contractTemplate()->first();
        $this->assertSame([2, 5, 3, 'fixed', 150.0, 30, 60], [$tpl->deposit_months, $tpl->early_payment_days, $tpl->grace_period_days, $tpl->late_fee_type, $tpl->late_fee_value, $tpl->deposit_return_days, $tpl->termination_notice_days]);
        $this->assertSame(['Check the room together.', 'Take photos.'], $tpl->repair_terms['property_condition']);

        // Assigning a tenant copies them; the deposit in months becomes money from this contract's rent.
        $tenant = $this->user('t@gmail.com', 'tenant', 'Tina Tenant');
        $room = $this->room($landlord);
        RoomApplication::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'status' => 'Verified', 'applied_at' => now()]);
        $this->postJson(route('landlord.tenants.assign'), ['room_id' => $room->room_id, 'user_id' => $tenant->user_id, 'start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addMonths(6)->toDateString()])->assertOk();
        $t = Tenancy::firstOrFail();
        $this->assertSame([8000.0, 2, 60, 'fixed'], [$t->deposit, $t->deposit_months, $t->termination_notice_days, $t->late_fee_type]);

        $this->get(route('contracts.show', $t->tenant_id))->assertOk()
            ->assertSee('₱8,000.00')->assertSee('2 months of rent')->assertSee('Within 30 days after you move out')
            ->assertSee('up to 5 days before', false)->assertSee('3 days after the due date')
            ->assertSee('₱150, once')->assertSee("60 days' written notice", false)
            ->assertSee('Condition at move-in')->assertSee('Take photos.')->assertSee('Charges for damage');
    }

    public function test_bad_controls_are_refused_and_older_forms_still_work(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($landlord)->post(route('landlord.contract.save'), $this->templateForm(['late_fee_type' => 'percent', 'late_fee_value' => '150']))->assertSessionHasErrors('late_fee_value');
        $this->post(route('landlord.contract.save'), $this->templateForm(['late_fee_type' => 'fixed', 'late_fee_value' => '']))->assertSessionHasErrors('late_fee_value');
        $this->post(route('landlord.contract.save'), $this->templateForm(['termination_notice_days' => '7']))->assertSessionHasErrors('termination_notice_days');
        $this->assertNull($landlord->contractTemplate()->first());
        // A form without the new fields (older page) still saves; nothing new is chosen for them.
        $this->post(route('landlord.contract.save'), ['repairs_policy' => 'tenant', 'deposit' => '3000', 'advance_months' => '1', 'terms' => 'A', 'house_rules' => 'B'])->assertRedirect(route('landlord.contract'));
        $tpl = $landlord->contractTemplate()->first();
        $this->assertSame([3000.0, null, null], [(float) $tpl->deposit, $tpl->deposit_months, $tpl->termination_notice_days]);
    }

    // ───── repair severity ─────

    public function test_tenant_picks_how_serious_and_the_landlord_sees_the_most_serious_first(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $tenant = $this->user('t@gmail.com', 'tenant', 'Tina Tenant');
        $room = $this->room($landlord);
        Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addMonths(5)->toDateString(), 'status' => 'Active']);

        $this->actingAs($tenant)->get(route('tenant.repairs'))->assertOk()->assertSee('How serious is it?')->assertSee('Emergency');
        $this->post(route('tenant.maintenance.store'), ['room_id' => $room->room_id, 'description' => 'Loose cabinet handle', 'severity' => 'Low'])->assertRedirect();
        $this->post(route('tenant.maintenance.store'), ['room_id' => $room->room_id, 'description' => 'Sparks from the outlet', 'severity' => 'Emergency']);
        $this->post(route('tenant.maintenance.store'), ['room_id' => $room->room_id, 'description' => 'No severity sent']);
        $this->post(route('tenant.maintenance.store'), ['room_id' => $room->room_id, 'description' => 'Bad value', 'severity' => 'Apocalypse'])->assertSessionHas('msg', 'err:Please choose how serious the problem is from the list.');
        $this->assertSame(['Low', 'Emergency', 'Medium'], MaintenanceRequest::orderBy('request_id')->pluck('severity')->all());

        $this->actingAs($landlord)->get(route('landlord.maintenance', ['status' => 'Pending']))->assertOk()
            ->assertSeeInOrder(['Sparks from the outlet', 'No severity sent', 'Loose cabinet handle']);
    }

    // ───── suspension ─────

    public function test_admin_suspends_and_restores_an_account_and_it_is_logged(): void
    {
        $admin = $this->user('a@gmail.com', 'admin', 'Ada Admin');
        $landlord = $this->user('l@gmail.com', 'landlord', 'Lara Landlord');

        $this->actingAs($admin)->get(route('admin.accounts'))->assertOk()->assertSee('l@gmail.com');
        $this->post(route('admin.accounts.suspend', $landlord->user_id), ['reason' => 'Scam reports'])->assertRedirect();
        $this->assertNotNull($landlord->fresh()->account_suspended_at);
        $this->assertSame(1, AdminAuditLog::where('action', 'account.suspended')->count());
        $this->get(route('admin.accounts'))->assertSee('Suspended')->assertSee('Scam reports');
        $this->get(route('admin.activity'))->assertOk()->assertSee('Suspended l@gmail.com.');   // Phase A: the log has its own page
        // An admin cannot suspend themselves or another admin.
        $this->post(route('admin.accounts.suspend', $admin->user_id))->assertSessionHas('msg', 'err:That account cannot be suspended here.');

        // The suspended person is logged out on the next page and cannot log in.
        $this->actingAs($landlord->fresh())->get(route('landlord.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
        auth()->logout();
        $this->post('/login', ['email' => 'l@gmail.com', 'password' => 'secret123'])->assertSee('This account is suspended');
        $this->assertGuest();

        $this->actingAs($admin)->post(route('admin.accounts.restore', $landlord->user_id))->assertRedirect();
        $this->assertNull($landlord->fresh()->account_suspended_at);
        auth()->logout();
        $this->post('/login', ['email' => 'l@gmail.com', 'password' => 'secret123'])->assertRedirect(route('landlord.dashboard'));

        // Only admins.
        $this->actingAs($landlord)->post(route('admin.accounts.suspend', $admin->user_id))->assertRedirect(route('login'));
    }

    // ───── ratings: one per stay, only a stay that started ─────

    public function test_only_a_started_stay_can_rate_and_each_stay_rates_once(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('t@gmail.com', 'tenant', 'Tina Tenant');
        // A contract that has not started yet cannot rate.
        $future = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => now()->addMonth()->toDateString(), 'end_date' => now()->addMonths(6)->toDateString(), 'status' => 'Active']);
        $this->actingAs($tenant)->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 5])->assertSessionHas('review_err');
        $this->assertSame(0, Review::count());

        // A finished stay rates; sending again edits it.
        $future->delete();
        $first = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2025-06-01', 'end_date' => '2025-12-01', 'status' => 'Left']);
        $this->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 3]);
        $this->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 4]);
        $this->assertSame(1, Review::count());
        $this->assertSame($first->tenant_id, Review::first()->tenancy_id);

        // Coming back for a second stay: one more review (about the new stay).
        Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addMonths(5)->toDateString(), 'status' => 'Active']);
        $this->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 5]);
        $this->assertSame(2, Review::count());
        $this->assertSame(['avg' => 4.5, 'count' => 2], Review::summary('room', $room->room_id));

        // A hidden review cannot be edited back by its writer.
        Review::query()->update(['hidden_at' => now()]);
        $this->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 1])->assertSessionHas('review_err', fn ($m) => str_contains($m, 'hid your earlier review'));

        // Landlords never rate (their own room or anyone).
        $this->actingAs($landlord)->post('/reviews', ['type' => 'landlord', 'room_id' => $room->room_id, 'rating' => 5])->assertSessionHas('review_err');
    }

    // ───── "Ask the landlord": privacy and spam ─────

    public function test_guest_question_keeps_the_landlord_private_and_stops_repeats(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord', 'Lara Landlord');
        $landlord->forceFill(['contact_number' => '09171234567'])->save();
        $room = $this->room($landlord);

        // The page shows the form but never the landlord's email or phone.
        $this->get(route('rooms.show', $room->room_id))->assertOk()->assertSee('Ask the landlord')
            ->assertDontSee('l@gmail.com')->assertDontSee('09171234567');

        $url = route('rooms.inquire', $room->room_id);
        $form = ['name' => 'Vic <b>Visitor</b>', 'contact' => 'vic@example.com', 'message' => 'Is the room still open this month?'];
        $this->post($url, $form)->assertSessionHas('inquiry_msg');
        $this->post($url, $form)->assertSessionHas('inquiry_msg');   // same question again: not saved twice
        $this->assertSame(1, RoomInquiry::count());

        // Sent faster than a person can type: looks fine, nothing saved.
        $this->post($url, ['t' => encrypt(time())] + $form + ['message' => 'Another question right away?'])->assertSessionHas('inquiry_msg');
        $this->assertSame(1, RoomInquiry::count());

        // The visitor's name is escaped on the landlord's page.
        $this->actingAs($landlord)->get(route('landlord.applicants'))->assertOk()
            ->assertSee('Vic &lt;b&gt;Visitor&lt;/b&gt;', false)->assertDontSee('Vic <b>Visitor</b>', false);
    }
}
