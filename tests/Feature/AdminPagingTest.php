<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use App\Support\RoomFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Paged admin lists: pages past the end, staying on the same page after an action, and the room-list cache. */
class AdminPagingTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $u = User::create(['name' => 'Kobe', 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    public function test_a_page_past_the_end_goes_to_the_last_page(): void
    {
        $admin = $this->user('admin@gmail.com', 'admin');
        $tenant = $this->user('t@gmail.com', 'tenant');
        $room = Room::create(['room_name' => 'R', 'price' => 3000, 'max_occupants' => 2]);
        for ($i = 0; $i < 30; $i++) {   // 25 per page → 2 pages
            MaintenanceRequest::create(['tenant_id' => $tenant->user_id, 'room_id' => $room->room_id, 'description' => "Fix $i", 'status' => 'Pending']);
        }

        $this->actingAs($admin)->get('/admin/maintenance?page=99')->assertRedirect(url('/admin/maintenance?page=2'));
        $this->actingAs($admin)->get('/admin/maintenance?page=2')->assertOk()->assertSee('Fix 0');
        $this->actingAs($admin)->get('/admin/finance?page=5')->assertRedirect(url('/admin/finance?page=1#transactions'));
    }

    public function test_after_an_action_the_admin_stays_on_the_same_page(): void
    {
        $admin = $this->user('admin@gmail.com', 'admin');
        $tenant = $this->user('t@gmail.com', 'tenant');
        $room = Room::create(['room_name' => 'R', 'price' => 3000, 'max_occupants' => 2]);
        $req = MaintenanceRequest::create(['tenant_id' => $tenant->user_id, 'room_id' => $room->room_id, 'description' => 'Fix', 'status' => 'Pending']);

        $from = url('/admin/maintenance?page=2');
        $this->actingAs($admin)->from($from)->post('/admin/maintenance/status', ['request_id' => $req->request_id, 'status' => 'In Progress'])
            ->assertRedirect($from);

        // Coming from somewhere else still goes to the plain list.
        $this->actingAs($admin)->from(url('/rooms'))->post('/admin/maintenance/status', ['request_id' => $req->request_id, 'status' => 'Completed'])
            ->assertRedirect(route('admin.maintenance'));
    }

    public function test_room_list_cache_is_cleared_when_a_tenant_is_removed(): void
    {
        $owner = $this->user('owner@gmail.com', 'landlord');
        $room = Room::create(['room_name' => 'Solo', 'price' => 3000, 'max_occupants' => 1, 'status' => 'Occupied', 'owner_id' => $owner->user_id]);
        $tenant = $this->user('t@gmail.com', 'tenant');
        $t = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'Active']);

        $this->assertNotContains('Solo', RoomFilters::listed()->pluck('room_name'));   // full: hidden, and now cached

        $this->actingAs($owner)->post('/landlord/tenants/remove', ['tenant_id' => $t->tenant_id])->assertExactJson(['status' => 'removed']);

        $this->assertContains('Solo', RoomFilters::listed()->pluck('room_name'));      // free again, shown at once
    }
}
