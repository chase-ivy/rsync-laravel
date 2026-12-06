<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\RoomImage;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Privacy fixes found by QA: "Add tenant" offers only verified applicants of that room (not every tenant account),
 * the room's Applicants window shows names without emails, and deleting a room also deletes its photo files.
 */
class LandlordPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role, ?string $name = null): User
    {
        $u = User::create(['name' => $name ?? ucfirst(strtok($email, '@')), 'age' => 30, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function room(User $owner, string $name): Room
    {
        return Room::create(['owner_id' => $owner->user_id, 'room_name' => $name, 'price' => 4000, 'description' => 'x', 'status' => 'Available', 'max_occupants' => 2, 'address' => '12 Session Rd']);
    }

    private function assign(User $landlord, Room $room, User $tenant)
    {
        return $this->actingAs($landlord)->post('/landlord/tenants/assign', [
            'room_id' => $room->room_id, 'user_id' => $tenant->user_id, 'start_date' => '2026-12-01', 'end_date' => '2027-06-01',
        ]);
    }

    public function test_add_tenant_lists_only_verified_applicants_of_my_rooms(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $other = $this->user('other@gmail.com', 'landlord');
        $mine = $this->room($me, 'Mine');
        $theirs = $this->room($other, 'Theirs');

        $verified = $this->user('ana@gmail.com', 'tenant', 'Ana Verified');
        $pending = $this->user('ben@gmail.com', 'tenant', 'Ben Pending');
        $stranger = $this->user('cy@gmail.com', 'tenant', 'Cy Stranger');
        $elsewhere = $this->user('di@gmail.com', 'tenant', 'Di Elsewhere');
        RoomApplication::create(['user_id' => $verified->user_id, 'room_id' => $mine->room_id, 'status' => 'Verified', 'applied_at' => now()]);
        RoomApplication::create(['user_id' => $pending->user_id, 'room_id' => $mine->room_id, 'status' => 'Pending', 'applied_at' => now()]);
        RoomApplication::create(['user_id' => $elsewhere->user_id, 'room_id' => $theirs->room_id, 'status' => 'Verified', 'applied_at' => now()]);

        $html = $this->actingAs($me)->get('/landlord/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString('Ana Verified', $html);
        $this->assertStringNotContainsString('Ben Pending', $html);
        $this->assertStringNotContainsString('Cy Stranger', $html);
        $this->assertStringNotContainsString('Di Elsewhere', $html);
    }

    public function test_assign_needs_a_verified_application_to_that_room(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $room = $this->room($me, 'Room 1');
        $otherRoom = $this->room($me, 'Room 2');
        $msg = ['status' => 'error', 'message' => 'Only people who applied to this room and were verified can be added.'];

        $stranger = $this->user('cy@gmail.com', 'tenant');
        $this->assign($me, $room, $stranger)->assertExactJson($msg);

        $pending = $this->user('ben@gmail.com', 'tenant');
        RoomApplication::create(['user_id' => $pending->user_id, 'room_id' => $room->room_id, 'status' => 'Pending', 'applied_at' => now()]);
        $this->assign($me, $room, $pending)->assertExactJson($msg);

        $wrongRoom = $this->user('di@gmail.com', 'tenant');
        RoomApplication::create(['user_id' => $wrongRoom->user_id, 'room_id' => $otherRoom->room_id, 'status' => 'Verified', 'applied_at' => now()]);
        $this->assign($me, $room, $wrongRoom)->assertExactJson($msg);

        $this->assertSame(0, Tenancy::count());

        $ok = $this->user('ana@gmail.com', 'tenant');
        RoomApplication::create(['user_id' => $ok->user_id, 'room_id' => $room->room_id, 'status' => 'Verified', 'applied_at' => now()]);
        RoomApplication::create(['user_id' => $ok->user_id, 'room_id' => $otherRoom->room_id, 'status' => 'Verified', 'applied_at' => now()]);   // from Zhoul09's branch
        $this->assign($me, $room, $ok)->assertExactJson(['status' => 'success']);
        // Phase B: the same person may rent a second room, but never the same room twice at once.
        $this->assign($me, $otherRoom, $ok)->assertExactJson(['status' => 'success']);
        $this->assign($me, $room, $ok)->assertExactJson(['status' => 'error', 'message' => $ok->name . ' already rents this room.']);
        $this->assertSame(2, Tenancy::where('user_id', $ok->user_id)->where('status', 'Active')->count());
    }

    /**
     * Option C: the landlord of the room sees the email (and phone, Facebook) while the application is open,
     * because the tenant agreed to it in the Apply window. Rejected: hidden again. Never at the top level.
     */
    public function test_room_applicants_window_shows_contact_only_while_open(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $room = $this->room($me, 'Room 1');
        $t = $this->user('ana@gmail.com', 'tenant', 'Ana');
        $app = RoomApplication::create(['user_id' => $t->user_id, 'room_id' => $room->room_id, 'status' => 'Pending', 'applied_at' => now()]);

        $res = $this->actingAs($me)->post('/landlord/rooms/applicants', ['room_id' => $room->room_id]);
        $res->assertJsonPath('0.name', 'Ana')->assertJsonMissingPath('0.email')->assertJsonPath('0.contact.email', 'ana@gmail.com');

        $app->update(['status' => 'Rejected']);
        $res = $this->actingAs($me)->post('/landlord/rooms/applicants', ['room_id' => $room->room_id]);
        $res->assertJsonPath('0.contact', null);
        $this->assertStringNotContainsString('ana@gmail.com', $res->getContent());
    }

    public function test_deleting_a_room_deletes_its_photo_files(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $room = $this->room($me, 'Room 1');
        File::ensureDirectoryExists(public_path('images'));
        $name = 'qa-test-' . uniqid() . '.jpg';
        File::put(public_path('images/' . $name), 'x');
        RoomImage::create(['room_id' => $room->room_id, 'filename' => $name, 'sort_order' => 0]);

        try {
            $this->actingAs($me)->post('/landlord/rooms/delete', ['room_id' => $room->room_id])->assertExactJson(['status' => 'deleted']);
            $this->assertFileDoesNotExist(public_path('images/' . $name));
            $this->assertNull(Room::find($room->room_id));
        } finally {
            File::delete(public_path('images/' . $name));
        }
    }

    public function test_cannot_delete_another_landlords_room_or_its_photos(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $other = $this->user('other@gmail.com', 'landlord');
        $theirs = $this->room($other, 'Theirs');
        File::ensureDirectoryExists(public_path('images'));
        $name = 'qa-test-' . uniqid() . '.jpg';
        File::put(public_path('images/' . $name), 'x');
        RoomImage::create(['room_id' => $theirs->room_id, 'filename' => $name, 'sort_order' => 0]);

        try {
            $this->actingAs($me)->post('/landlord/rooms/delete', ['room_id' => $theirs->room_id])->assertJsonPath('status', 'error');
            $this->assertFileExists(public_path('images/' . $name));
        } finally {
            File::delete(public_path('images/' . $name));
        }
    }
}
