<?php

namespace Tests\Feature\PhaseB;

use App\Models\Bill;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase B (adviser option 1A): one account, several rooms. Replaces OneRoomPerTenantTest.
 * New rules: a tenant may hold several Active contracts, but never two for the same room at once.
 * Every tenant page is scoped to the chosen contract (?room=), and a number that is not the tenant's own is ignored.
 */
class MultiRoomTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', string $name = 'Kenneth Dela Cruz'): User
    {
        $user = User::create(['name' => $name, 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $user->forceFill(['birthday' => '2004-01-01', 'contact_number' => '09171234567'])->save();
        $user->markEmailAsVerified();

        return $user;
    }

    private function room(string $name, User $owner, int $price = 4500, int $max = 2): Room
    {
        return Room::create(['room_name' => $name, 'price' => $price, 'description' => 'x', 'status' => 'Available', 'max_occupants' => $max, 'owner_id' => $owner->user_id]);
    }

    private function rent(User $tenant, Room $room, string $status = 'Active', array $extra = []): Tenancy
    {
        return Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'status' => $status, 'monthly_rent' => $room->price] + $extra);
    }

    /** Kenneth rents Lourdes Room 2B from Nora and Session Road Bed 3 from Ramon. */
    private function twoRooms(): array
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $ramon = $this->user('ramon@gmail.com', 'landlord', 'Ramon Reyes');
        $me = $this->user('k@gmail.com');
        $a = $this->rent($me, $this->room('Lourdes Room 2B', $nora, 4500));
        $b = $this->rent($me, $this->room('Session Road Bed 3', $ramon, 2800));

        return [$me, $a, $b, $nora, $ramon];
    }

    // ---- The rules ----

    public function test_a_tenant_with_a_room_can_apply_for_another_room(): void
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $me = $this->user('k@gmail.com');
        $this->rent($me, $this->room('Room 101', $nora));
        $other = $this->room('Room 202', $nora);

        $this->actingAs($me)->post('/rooms/apply', ['room_id' => $other->room_id])->assertJsonPath('status', 'success');
        $this->assertSame(1, RoomApplication::count());
    }

    public function test_a_tenant_cannot_apply_for_the_room_they_already_rent(): void
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $me = $this->user('k@gmail.com');
        $mine = $this->room('Room 101', $nora);
        $this->rent($me, $mine);

        $this->actingAs($me)->post('/rooms/apply', ['room_id' => $mine->room_id])
            ->assertExactJson(['status' => 'error', 'message' => 'You already rent this room.']);
        $this->assertSame(0, RoomApplication::count());
    }

    public function test_room_page_and_lists_offer_apply_for_other_rooms_only(): void
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $me = $this->user('k@gmail.com');
        $mine = $this->room('Room 101', $nora);
        $other = $this->room('Room 202', $nora);
        $this->rent($me, $mine);

        $this->actingAs($me)->get('/rooms/' . $mine->room_id)->assertSee('You live here')->assertDontSee('Apply now');
        $this->actingAs($me)->get('/rooms/' . $other->room_id)->assertSee('Apply now')->assertDontSee('You already have a room');
        $html = $this->actingAs($me)->get('/')->getContent();
        $this->assertStringContainsString('data-apply="' . $other->room_id . '"', $html);
        $this->assertStringNotContainsString('data-apply="' . $mine->room_id . '"', $html);
    }

    public function test_landlord_can_add_a_tenant_who_rents_elsewhere_but_not_twice_to_one_room(): void
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $ramon = $this->user('ramon@gmail.com', 'landlord', 'Ramon Reyes');
        $me = $this->user('k@gmail.com', 'tenant', 'Kobe');
        $this->rent($me, $this->room('Room 101', $nora));
        $mine = $this->room('Room 305', $ramon, 4500, 3);
        RoomApplication::create(['user_id' => $me->user_id, 'room_id' => $mine->room_id, 'status' => 'Verified', 'applied_at' => now()]);
        $form = ['room_id' => $mine->room_id, 'user_id' => $me->user_id, 'start_date' => '2026-12-10', 'end_date' => '2027-06-10'];

        $this->actingAs($ramon)->post('/landlord/tenants/assign', $form)->assertExactJson(['status' => 'success']);
        $this->actingAs($ramon)->post('/landlord/tenants/assign', $form)->assertExactJson(['status' => 'error', 'message' => 'Kobe already rents this room.']);
        $this->assertSame(2, Tenancy::where('user_id', $me->user_id)->where('status', 'Active')->count());
        $this->assertSame(1, $mine->tenancies()->count());
    }

    public function test_after_the_old_stay_ended_the_same_room_can_be_rented_again(): void
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $me = $this->user('k@gmail.com', 'tenant', 'Kobe');
        $room = $this->room('Room 101', $nora);
        $this->rent($me, $room, 'Left');
        RoomApplication::create(['user_id' => $me->user_id, 'room_id' => $room->room_id, 'status' => 'Verified', 'applied_at' => now()]);

        $this->actingAs($nora)->post('/landlord/tenants/assign', ['room_id' => $room->room_id, 'user_id' => $me->user_id, 'start_date' => '2026-12-10', 'end_date' => '2027-06-10'])
            ->assertExactJson(['status' => 'success']);
    }

    // ---- One room: nothing changes ----

    public function test_one_room_shows_no_room_buttons(): void
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $me = $this->user('k@gmail.com');
        $this->rent($me, $this->room('Room 101', $nora));

        foreach (['/tenant/dashboard', '/tenant/payments', '/tenant/repairs'] as $url) {
            $this->actingAs($me)->get($url)->assertOk()->assertDontSee('aria-label="Your rooms"', false)->assertDontSee('Which room is this for?');
        }
        $this->actingAs($me)->get('/tenant/dashboard')->assertSee('>My room<', false)->assertSee('Message Nora')->assertSee('Needs your attention<', false);
    }

    // ---- Two rooms ----

    public function test_two_rooms_get_room_buttons_with_counts_and_my_rooms(): void
    {
        [$me, $a, $b] = $this->twoRooms();   // neither contract accepted: one to-do each

        $page = $this->actingAs($me)->get('/tenant/dashboard')->assertOk()
            ->assertSee('aria-label="Your rooms"', false)
            ->assertSee('>My rooms<', false)
            ->assertSee('href="' . route('tenant.dashboard', ['room' => $a->tenant_id]) . '" aria-current="page"', false)
            ->assertSee('href="' . route('tenant.dashboard', ['room' => $b->tenant_id]) . '"', false)
            ->assertSee('Needs your attention for this room')
            ->assertSee('Message Nora')->assertDontSee('Message Ramon');
        $this->assertSame(2, substr_count($page->getContent(), 'class="rs-nb"'));

        $this->actingAs($me)->get('/tenant/dashboard?room=' . $b->tenant_id)->assertOk()
            ->assertSee('Message Ramon')->assertDontSee('Message Nora')
            ->assertSee('Read the rental contract for Session Road Bed 3')
            ->assertDontSee('Read the rental contract for Lourdes Room 2B');
    }

    public function test_forms_without_a_chosen_room_ask_which_room(): void
    {
        [$me, $a] = $this->twoRooms();

        $this->actingAs($me)->get('/tenant/payments')->assertSee('Which room is this for?')->assertSee('All rooms');
        $this->actingAs($me)->get('/tenant/repairs')->assertSee('Which room is this for?');
        $this->actingAs($me)->get('/tenant/payments?room=' . $a->tenant_id)->assertDontSee('Which room is this for?')
            ->assertSee('<input type="hidden" name="tenancy_id" value="' . $a->tenant_id . '">', false)
            ->assertSee('Nora checks it');
    }

    public function test_payment_is_saved_on_the_chosen_contract_and_needs_a_choice(): void
    {
        [$me, $a, $b] = $this->twoRooms();

        $this->actingAs($me)->post('/tenant/payments', ['amount' => 2800, 'date' => now()->toDateString()])
            ->assertSessionHas('msg', 'err:Please choose which room this payment is for.');
        $this->assertSame(0, Payment::count());

        $this->actingAs($me)->post('/tenant/payments', ['tenancy_id' => $b->tenant_id, 'amount' => 2800, 'date' => now()->toDateString()])
            ->assertRedirect(route('tenant.payments', ['room' => $b->tenant_id]))
            ->assertSessionHas('msg', 'Payment recorded. Ramon checks it, and then it shows as Confirmed.');
        $this->assertSame($b->tenant_id, (int) Payment::first()->tenancy_id);
    }

    public function test_a_tenant_cannot_post_to_another_persons_or_an_ended_contract(): void
    {
        [$me, $a, , $nora] = $this->twoRooms();
        $other = $this->user('o@gmail.com', 'tenant', 'Olivia Other');
        $theirs = $this->rent($other, $this->room('Room 9', $nora));
        $ended = $this->rent($me, $this->room('Old Room', $nora), 'Left');

        foreach ([$theirs->tenant_id, $ended->tenant_id, 'abc', -1] as $bad) {
            $this->actingAs($me)->post('/tenant/payments', ['tenancy_id' => $bad, 'amount' => 100, 'date' => now()->toDateString()])
                ->assertSessionHas('msg', 'err:Please choose one of the rooms you rent.');
            $this->actingAs($me)->post('/tenant/maintenance', ['tenancy_id' => $bad, 'description' => 'Leak'])
                ->assertSessionHas('msg', 'err:Please choose which room this is for.');
        }
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, MaintenanceRequest::count());
    }

    public function test_repair_goes_to_the_chosen_room(): void
    {
        [$me, $a, $b] = $this->twoRooms();

        $this->actingAs($me)->post('/tenant/maintenance', ['description' => 'Leak'])->assertSessionHas('msg', 'err:Please choose which room this is for.');
        $this->actingAs($me)->post('/tenant/maintenance', ['tenancy_id' => $b->tenant_id, 'description' => 'Broken window'])
            ->assertRedirect(route('tenant.repairs', ['room' => $b->tenant_id]))
            ->assertSessionHas('msg', 'Repair request sent. Ramon was told.');
        $this->assertSame($b->room_id, (int) MaintenanceRequest::first()->room_id);
    }

    public function test_pages_show_only_the_chosen_rooms_payments_bills_and_repairs(): void
    {
        [$me, $a, $b] = $this->twoRooms();
        Payment::create(['user_id' => $me->user_id, 'tenancy_id' => $a->tenant_id, 'amount' => 4511, 'date' => '2026-11-01', 'status' => 'Verified']);
        Payment::create(['user_id' => $me->user_id, 'tenancy_id' => $b->tenant_id, 'amount' => 2822, 'date' => '2026-11-02', 'status' => 'Pending']);
        Bill::create(['tenancy_id' => $a->tenant_id, 'type' => 'water', 'label' => 'Lourdes water', 'amount' => 333, 'due_date' => now()->addDays(10)->toDateString(), 'status' => 'unpaid']);
        Bill::create(['tenancy_id' => $b->tenant_id, 'type' => 'water', 'label' => 'Session water', 'amount' => 444, 'due_date' => now()->addDays(10)->toDateString(), 'status' => 'unpaid']);
        MaintenanceRequest::create(['tenant_id' => $me->user_id, 'room_id' => $a->room_id, 'description' => 'Lourdes leak', 'status' => 'Pending']);
        MaintenanceRequest::create(['tenant_id' => $me->user_id, 'room_id' => $b->room_id, 'description' => 'Session door', 'status' => 'Pending']);

        $this->actingAs($me)->get('/tenant/payments?room=' . $a->tenant_id)
            ->assertSee('₱4,511')->assertDontSee('₱2,822')->assertSee('Lourdes water')->assertDontSee('Session water');
        $this->actingAs($me)->get('/tenant/payments?room=' . $b->tenant_id)
            ->assertSee('₱2,822')->assertSee('Waiting for Ramon')->assertDontSee('₱4,511')->assertSee('Session water')->assertDontSee('Lourdes water');
        $this->actingAs($me)->get('/tenant/payments')->assertSee('₱4,511')->assertSee('₱2,822');   // All rooms
        $this->actingAs($me)->get('/tenant/repairs?room=' . $b->tenant_id)->assertSee('Session door')->assertDontSee('Lourdes leak');
    }

    public function test_another_persons_contract_number_shows_nothing_of_theirs(): void
    {
        [$me, $a, , $nora] = $this->twoRooms();
        $other = $this->user('o@gmail.com', 'tenant', 'Olivia Other');
        $theirs = $this->rent($other, $this->room('Secret Room', $nora, 9999));
        Payment::create(['user_id' => $other->user_id, 'tenancy_id' => $theirs->tenant_id, 'amount' => 7777, 'date' => '2026-11-01', 'status' => 'Pending']);
        MaintenanceRequest::create(['tenant_id' => $other->user_id, 'room_id' => $theirs->room_id, 'description' => 'Their private leak', 'status' => 'Pending']);

        foreach (['/tenant/dashboard', '/tenant/payments', '/tenant/repairs'] as $url) {
            $this->actingAs($me)->get($url . '?room=' . $theirs->tenant_id)->assertOk()
                ->assertDontSee('Secret Room')->assertDontSee('₱7,777')->assertDontSee('Their private leak')
                ->assertDontSee('name="tenancy_id" value="' . $theirs->tenant_id . '"', false);
        }
    }

    public function test_attention_items_say_the_landlords_name_and_link_to_the_room(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01 09:00', 'Asia/Manila'));
        [$me, $a, $b] = $this->twoRooms();
        $a->update(['accepted_at' => now()]);
        $b->update(['accepted_at' => now()]);

        $this->actingAs($me)->get('/tenant/dashboard?room=' . $b->tenant_id)->assertOk()
            ->assertSee('Rent is due today for Session Road Bed 3')
            ->assertSee('Paid already? Record it so Ramon can confirm it.')
            ->assertSee('href="' . route('tenant.payments', ['room' => $b->tenant_id]) . '"', false)
            ->assertDontSee('Your landlord confirms it');
    }
}
