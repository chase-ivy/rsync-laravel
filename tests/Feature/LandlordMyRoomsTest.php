<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\RoomImage;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * "My rooms" (the landlord dashboard, design option B): room cards, the header summary, the shared top bar on
 * every landlord page, and the Add / Edit room window coming back with the typed values after a server check fails.
 */
class LandlordMyRoomsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role, ?string $name = null): User
    {
        $u = User::create(['name' => $name ?? ucfirst(strtok($email, '@')), 'age' => 30, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function room(User $owner, string $name, int $max = 2, array $extra = []): Room
    {
        return Room::create($extra + ['owner_id' => $owner->user_id, 'room_name' => $name, 'price' => 4500, 'description' => 'x', 'status' => 'Available', 'max_occupants' => $max, 'address' => '12 Lower Magsaysay Ave']);
    }

    private function live(User $tenant, Room $room): Tenancy
    {
        return Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-05-01', 'end_date' => '2026-11-01', 'status' => 'Active']);
    }

    private function apply(User $tenant, Room $room, string $status = 'Pending'): void
    {
        RoomApplication::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'status' => $status, 'applied_at' => now()]);
    }

    public function test_cards_show_my_rooms_with_move_out_applicants_and_delete(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $other = $this->user('other@gmail.com', 'landlord');
        $kobe = $this->user('kobe@gmail.com', 'tenant', 'Kobe Cruz');
        $mine = $this->room($me, 'Room 619', 3);
        $theirs = $this->room($other, 'Their Secret Room');
        RoomImage::create(['room_id' => $mine->room_id, 'filename' => 'cover.jpg', 'sort_order' => 0]);
        $tenancy = $this->live($kobe, $mine);
        $this->live($this->user('t2@gmail.com', 'tenant', 'Other Tenant'), $theirs);

        $html = $this->actingAs($me)->get('/landlord/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('<h2 id="room-' . $mine->room_id . '-name">Room 619</h2>', $html);
        $this->assertStringNotContainsString('Their Secret Room', $html);
        $this->assertStringNotContainsString('<strong>Other Tenant</strong>', $html);
        // Living here: the tenant, the contract dates and their own Move out button (same tenant id as before).
        $this->assertStringContainsString('<strong>Kobe Cruz</strong><span>May 1 – Nov 1, 2026</span>', $html);
        $this->assertStringContainsString('data-move-out="' . $tenancy->tenant_id . '"', $html);
        $this->assertStringContainsString('Move out<span class="sr"> Kobe Cruz</span>', $html);
        $this->assertStringNotContainsString('Remove Tenant', $html);
        // The other actions of the card.
        $this->assertStringContainsString('data-assign="' . $mine->room_id . '"', $html);
        $this->assertStringContainsString('data-applicants="' . $mine->room_id . '"', $html);
        $this->assertStringContainsString('data-delete-room="' . $mine->room_id . '" data-room-name="Room 619"', $html);
        $this->assertStringContainsString('data-edit', $html);
        $this->assertStringContainsString('1 of 3', $html);
        $this->assertStringContainsString('<span class="dot av">Available</span>', $html);
        // Old table and browser confirm() are gone.
        $this->assertStringNotContainsString('<table', $html);
        $this->assertStringNotContainsString('confirm(', $html);
    }

    public function test_full_room_says_room_is_full_and_rooms_without_address_link_to_edit(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $full = $this->room($me, 'Solo Room', 1, ['status' => 'Occupied']);
        $this->live($this->user('t@gmail.com', 'tenant'), $full);
        $noAddress = $this->room($me, 'Room 2', 2, ['address' => null]);

        $this->actingAs($me)->get('/landlord/dashboard')->assertOk()
            ->assertSee('<span class="dot oc">Full</span>', false)
            ->assertSee('<span class="rb-full-note">Room is full</span>', false)
            ->assertDontSee('data-assign="' . $full->room_id . '"', false)
            ->assertSee('No address yet.')
            ->assertSee('data-add-address="' . $noAddress->room_id . '"', false);
    }

    public function test_summary_counts_rooms_free_spaces_and_applicants_waiting(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $a = $this->room($me, 'Room A', 3);   // 1 tenant → 2 free
        $b = $this->room($me, 'Room B', 1);   // full → 0 free
        $this->room($me, 'Room C', 2);        // 2 free
        $this->live($this->user('t1@gmail.com', 'tenant'), $a);
        $this->live($this->user('t2@gmail.com', 'tenant'), $b);
        $this->apply($this->user('p1@gmail.com', 'tenant'), $a);
        $this->apply($this->user('p2@gmail.com', 'tenant'), $a);
        $this->apply($this->user('p3@gmail.com', 'tenant'), $b, 'Rejected');   // answered: not waiting
        $other = $this->room($this->user('o@gmail.com', 'landlord'), 'Not mine', 5);
        $this->apply($this->user('p4@gmail.com', 'tenant'), $other);

        $this->actingAs($me)->get('/landlord/dashboard')->assertOk()
            ->assertSee('<strong>3 rooms</strong> · 4 free spaces · 2 applicants waiting', false)
            ->assertSee('<span class="count">2</span> waiting', false);
    }

    public function test_every_landlord_page_has_the_shared_top_bar(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $room = $this->room($me, 'Room 1');
        $tenancy = $this->live($this->user('t@gmail.com', 'tenant'), $room);

        $pages = [
            'landlord.dashboard' => route('landlord.dashboard'),
            'landlord.applicants' => route('landlord.applicants'),
            'landlord.tenants' => route('landlord.tenants'),
            'landlord.maintenance' => route('landlord.maintenance'),
            'landlord.contract' => route('landlord.contract'),
            'landlord.contracts.edit' => route('landlord.contracts.edit', $tenancy->tenant_id),
        ];
        $links = [route('landlord.dashboard'), route('landlord.applicants'), route('landlord.tenants'), route('landlord.maintenance', ['status' => 'Pending']), route('landlord.maintenance', ['status' => 'In Progress']), route('landlord.maintenance', ['status' => 'Completed']), route('landlord.contract'), route('landlord.reviews'), route('landlord.subscription'), route('account')];

        foreach ($pages as $name => $url) {
            $html = $this->actingAs($me)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('data-public-nav', $html, $name);
            $this->assertStringContainsString('<a class="pn-skip" href="#main">', $html, $name);
            $this->assertStringContainsString('<main id="main"', $html, $name);
            $this->assertStringNotContainsString('class="nav-actions"', $html, $name);   // the old black button row
            foreach ($links as $link) {
                $this->assertStringContainsString('href="' . $link . '"', $html, "$name links to $link");
            }
        }

        // The current page is marked in the tabs: My rooms on the dashboard, Repairs on the maintenance page.
        $this->get(route('landlord.dashboard'))->assertSee('href="' . route('landlord.dashboard') . '" aria-current="page"><i class="bx bx-door-open" aria-hidden="true"></i>My rooms', false);
        // Repairs is a drop-down: its button is marked, and so is the list being shown (New by default).
        $this->get(route('landlord.maintenance'))->assertSee('aria-expanded="false" aria-controls="pn-drop-l_rep" aria-current="page"', false)
            ->assertSee('href="' . route('landlord.maintenance', ['status' => 'Pending']) . '" aria-current="page"', false);
    }

    public function test_add_room_error_comes_back_with_the_typed_values_on_the_right_step(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');

        // A bad address: step 1, the typed values are kept.
        $this->actingAs($me)->post('/landlord/rooms', [
            'room_name' => 'Room "305"', 'address' => 'abc', 'price' => '3900', 'max_occupants' => '3',
            'price_type' => 'whole_room', 'amenities' => ['wifi'], 'description' => 'Near SLU, five minutes by jeepney. Quiet street, no pets.',
        ])->assertRedirect(route('landlord.dashboard'))->assertSessionHasErrors('address');

        $this->get('/landlord/dashboard')->assertOk()
            ->assertSee('data-reopen="1"', false)
            ->assertSee('value="Room &quot;305&quot;"', false)
            ->assertSee('value="abc"', false)
            ->assertSee('value="3900"', false)
            ->assertSee('value="3"', false)
            ->assertSee('id="add_pt_whole_room" required checked', false)
            ->assertSee('id="add_am_wifi" checked', false)
            ->assertSee('>Near SLU, five minutes by jeepney. Quiet street, no pets.</textarea>', false)
            ->assertSee('<p class="f-err" id="add_address_err" >Please enter the full address of the room (street and barangay).</p>', false);

        // No photo: step 2.
        $this->post('/landlord/rooms', ['room_name' => 'Room 306', 'address' => '12 Lower Magsaysay Ave', 'price' => '3900', 'max_occupants' => '2', 'description' => 'Quiet room near the school, with a bed, a study table and a window. No pets.']);
        $this->get('/landlord/dashboard')->assertSee('data-reopen="2"', false)->assertSee('Please choose them again.');

        // Nothing was saved, and a fresh page has an empty, closed window again.
        $this->assertSame(0, Room::count());
        $this->get('/landlord/dashboard')->assertDontSee('data-reopen', false)->assertDontSee('value="Room 306"', false);
    }

    public function test_edit_room_error_reopens_that_room_with_the_typed_values(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $room = $this->room($me, 'Room 7');

        $this->actingAs($me)->post('/landlord/rooms/update', ['room_id' => $room->room_id, 'room_name' => 'Room 7B', 'address' => '', 'price' => '5000', 'max_occupants' => '2'])
            ->assertSessionHasErrors('address');

        $this->get('/landlord/dashboard')->assertOk()
            ->assertSee('data-reopen="' . $room->room_id . '"', false)
            ->assertSee('&quot;room_name&quot;:&quot;Room 7B&quot;', false)
            ->assertSee('data-err-field="address"', false);
        $this->assertSame('Room 7', $room->fresh()->room_name);
    }

    /** From Zhoul09's branch: a room can't be made smaller than the number of people living there. */
    public function test_room_capacity_cannot_be_lowered_below_current_active_occupancy(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $room = $this->room($me, 'Shared Room', 3);
        $this->live($this->user('t1@gmail.com', 'tenant'), $room);
        $this->live($this->user('t2@gmail.com', 'tenant'), $room);

        $this->actingAs($me)->post('/landlord/rooms/update', [
            'room_id' => $room->room_id, 'room_name' => 'Shared Room', 'address' => '12 Lower Magsaysay Ave',
            'price' => '4500', 'max_occupants' => '1',
        ])->assertSessionHasErrors('max_occupants')
            ->assertSessionHas('msg', 'err:2 tenants live in this room now, so it must have space for at least 2 people.');

        $this->assertSame(3, $room->fresh()->max_occupants);
        $this->assertSame('Shared Room', $room->fresh()->room_name);

        $this->actingAs($me)->post('/landlord/rooms/update', [
            'room_id' => $room->room_id, 'room_name' => 'Shared Room', 'address' => '12 Lower Magsaysay Ave',
            'price' => '4500', 'max_occupants' => '2',
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $room->fresh()->max_occupants);
    }
}
