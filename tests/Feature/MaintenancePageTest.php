<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Part G — maintenance.php (landlord's Maintenance link).
 */
class MaintenancePageTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $u = User::create(['name' => 'X', 'age' => 30, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function request(User $tenant, Room $room, string $text, string $status, string $at): MaintenanceRequest
    {
        $r = MaintenanceRequest::create(['tenant_id' => $tenant->user_id, 'room_id' => $room->room_id, 'description' => $text, 'status' => $status]);
        $r->forceFill(['submitted_at' => $at])->save();

        return $r;
    }

    public function test_only_landlords_can_open_it(): void
    {
        $this->get('/landlord/maintenance')->assertRedirect(route('login'));
        $this->actingAs($this->user('t@gmail.com', 'tenant'))->get('/landlord/maintenance')->assertRedirect(route('login'));
    }

    public function test_empty_page(): void
    {
        $this->actingAs($this->user('l@gmail.com', 'landlord'))->get('/landlord/maintenance')
            ->assertOk()
            ->assertSee('No repair requests yet')
            ->assertDontSee('repairs-list', false)
            ->assertSee('href="' . route('landlord.dashboard') . '"', false);
    }

    public function test_each_list_shows_only_my_rooms_and_the_counts(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $tenant = $this->user('t@gmail.com', 'tenant');
        $mine = Room::create(['owner_id' => $me->user_id, 'room_name' => 'Mine', 'price' => 1, 'max_occupants' => 1]);
        $theirs = Room::create(['owner_id' => $this->user('o@gmail.com', 'landlord')->user_id, 'room_name' => 'Theirs', 'price' => 1, 'max_occupants' => 1]);

        foreach (range(1, 9) as $i) {
            $this->request($tenant, $mine, "Problem $i", $i % 3 === 0 ? 'Completed' : ($i % 3 === 1 ? 'Pending' : 'In Progress'), "2026-05-0$i 10:00:00");
        }
        $this->request($tenant, $theirs, 'Not my room', 'Pending', '2026-06-01 10:00:00');

        // New (default): oldest first (the longest wait on top).
        $this->actingAs($me)->get('/landlord/maintenance')->assertOk()
            ->assertSeeInOrder(['Problem 1<', 'Problem 4<', 'Problem 7<'], false)
            ->assertDontSee('Problem 2<', false)->assertDontSee('Problem 3<', false)
            ->assertDontSee('Not my room')
            ->assertSee('Sent May 7, 10:00 AM')
            ->assertSee('Waiting ')
            ->assertSee('3 new · 3 in progress · 3 done');   // counts in the page heading

        // In progress: oldest first.
        $this->get('/landlord/maintenance?status=In Progress')->assertOk()
            ->assertSeeInOrder(['Problem 2<', 'Problem 5<', 'Problem 8<'], false)
            ->assertDontSee('Problem 1<', false);

        // Done: newest first; nobody else's room, no "Show older" with only 3.
        $this->get('/landlord/maintenance?status=Completed')->assertOk()
            ->assertSeeInOrder(['Problem 9<', 'Problem 6<', 'Problem 3<'], false)
            ->assertDontSee('done=all');
    }

    public function test_done_list_shows_the_newest_and_show_older(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $tenant = $this->user('t@gmail.com', 'tenant');
        $mine = Room::create(['owner_id' => $me->user_id, 'room_name' => 'Mine', 'price' => 1, 'max_occupants' => 1]);
        foreach (range(1, 8) as $i) {
            $r = $this->request($tenant, $mine, "Done $i", 'Completed', "2026-05-0$i 10:00:00");
            $r->forceFill(['resolved_at' => "2026-05-0$i 12:00:00"])->save();
        }

        $this->actingAs($me)->get('/landlord/maintenance?status=Completed')->assertOk()
            ->assertSee('Done 8<', false)->assertSee('Done 3<', false)->assertDontSee('Done 2<', false)
            ->assertSee('done=all', false)->assertSee('Show older<span class="sr"> done requests (2 more)', false);
        $this->get('/landlord/maintenance?status=Completed&done=all')->assertOk()->assertSee('Done 1<', false)->assertDontSee('done=all', false);
    }

    public function test_old_address_redirects(): void
    {
        $this->get('/maintenance.php')->assertRedirect(route('landlord.maintenance'));
    }
}