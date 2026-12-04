<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * GET /landlord/applicants: every applicant to the landlord's own rooms on one page, newest first,
 * with the same Verify / Reject / Assign actions (and checks) as each room's Applicants window.
 */
class LandlordApplicantsPageTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $u = User::create(['name' => ucfirst(strtok($email, '@')), 'age' => 30, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();
        if ($u->isOwner()) $this->giveOwnerContractPolicy($u);

        return $u;
    }

    private function room(User $owner, string $name, int $max = 2): Room
    {
        return Room::create(['owner_id' => $owner->user_id, 'room_name' => $name, 'price' => 3000, 'max_occupants' => $max, 'status' => 'Available']);
    }

    private function apply(User $tenant, Room $room, string $status, string $when): RoomApplication
    {
        return RoomApplication::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'status' => $status, 'applied_at' => $when]);
    }

    public function test_shows_applicants_of_my_rooms_only_newest_first(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $other = $this->user('other@gmail.com', 'landlord');
        $a = $this->room($me, 'Room A');
        $b = $this->room($me, 'Room B');
        $theirs = $this->room($other, 'Their Room');
        $this->apply($this->user('old@gmail.com', 'tenant'), $a, 'Pending', '2026-10-01 09:00:00');
        $this->apply($this->user('new@gmail.com', 'tenant'), $b, 'Pending', '2026-11-20 09:00:00');
        $this->apply($this->user('stranger@gmail.com', 'tenant'), $theirs, 'Pending', '2026-11-21 09:00:00');

        $this->actingAs($me)->get('/landlord/applicants')
            ->assertOk()
            ->assertSee('Applicants')
            ->assertSeeInOrder(['New', 'Room B', 'Old', 'Room A'])
            ->assertSee('2 applications')
            ->assertDontSee('Stranger')
            ->assertDontSee('Their Room');

        // The other landlord sees only their own applicant.
        $this->actingAs($other)->get('/landlord/applicants')->assertSee('Stranger')->assertDontSee('Room A');
    }

    public function test_actions_match_the_status(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $room = $this->room($me, 'Room A', 1);
        $full = $this->room($me, 'Full Room', 1);
        $pending = $this->apply($this->user('pending@gmail.com', 'tenant'), $room, 'Pending', '2026-11-01');
        $verified = $this->apply($this->user('verified@gmail.com', 'tenant'), $room, 'Verified', '2026-11-02');
        $this->apply($this->user('late@gmail.com', 'tenant'), $full, 'Verified', '2026-11-03');
        Tenancy::create(['user_id' => $this->user('lives@gmail.com', 'tenant')->user_id, 'room_id' => $full->room_id, 'start_date' => '2026-06-01', 'end_date' => '2026-12-01', 'status' => 'Active']);
        $this->apply($this->user('no@gmail.com', 'tenant'), $room, 'Rejected', '2026-11-04');

        $html = $this->actingAs($me)->get('/landlord/applicants')->getContent();

        $this->assertStringContainsString('data-verify data-app="' . $pending->application_id . '" data-room="' . $room->room_id . '"', $html);
        $this->assertStringContainsString('data-reject data-app="' . $pending->application_id . '"', $html);
        $this->assertStringContainsString('data-assign data-room="' . $room->room_id . '" data-user="' . $verified->user_id . '"', $html);
        $this->assertStringContainsString('Room is full', $html);   // Late applied to a full room: no Assign button
        $this->assertSame(1, substr_count($html, 'data-assign data-room'));
        $this->assertStringContainsString('data-url-verify="' . route('landlord.applications.verify') . '"', $html);
        $this->assertStringContainsString('data-url-assign="' . route('landlord.tenants.assign') . '"', $html);
    }

    public function test_the_page_actions_work_and_only_on_my_rooms(): void
    {
        Notification::fake();
        $me = $this->user('me@gmail.com', 'landlord');
        $other = $this->user('other@gmail.com', 'landlord');
        $room = $this->room($me, 'Room A');
        $tenant = $this->user('kobe@gmail.com', 'tenant');
        $app = $this->apply($tenant, $room, 'Pending', '2026-11-01');

        // Another landlord can't verify my applicant.
        $this->actingAs($other)->postJson('/landlord/applications/verify', ['application_id' => $app->application_id, 'room_id' => $room->room_id])
            ->assertJson(['status' => 'error']);
        $this->assertSame('Pending', $app->fresh()->status);

        $this->actingAs($me)->postJson('/landlord/applications/verify', ['application_id' => $app->application_id, 'room_id' => $room->room_id, 'user_id' => $tenant->user_id])
            ->assertJson(['status' => 'success']);
        $this->assertSame('Verified', $app->fresh()->status);

        // Now "Assign to room" is offered, and assigning starts the contract.
        $this->actingAs($me)->get('/landlord/applicants')->assertSee('Assign to room');
        $this->actingAs($me)->postJson('/landlord/tenants/assign', ['room_id' => $room->room_id, 'user_id' => $tenant->user_id, 'start_date' => '2026-12-01', 'end_date' => '2027-05-31'])
            ->assertJson(['status' => 'success']);
        $this->assertTrue(Tenancy::where('user_id', $tenant->user_id)->where('room_id', $room->room_id)->where('status', 'Active')->exists());
        $this->actingAs($me)->get('/landlord/applicants')->assertSee('Already lives here');

        $second = $this->apply($this->user('second@gmail.com', 'tenant'), $room, 'Pending', '2026-11-02');
        $this->actingAs($me)->postJson('/landlord/applications/reject', ['application_id' => $second->application_id, 'room_id' => $room->room_id])
            ->assertJson(['status' => 'success']);
        $this->assertSame('Rejected', $second->fresh()->status);
    }

    public function test_only_landlords_and_sublessors_can_open_it(): void
    {
        $this->get('/landlord/applicants')->assertRedirect(route('login'));
        $this->actingAs($this->user('t@gmail.com', 'tenant'))->get('/landlord/applicants')->assertRedirect(route('login'));
        $this->actingAs($this->user('a@gmail.com', 'admin'))->get('/landlord/applicants')->assertRedirect(route('login'));
        $this->actingAs($this->user('s@gmail.com', 'sublessor'))->get('/landlord/applicants')->assertOk()->assertSee('No applications yet.');
    }
}
