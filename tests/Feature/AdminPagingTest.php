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
        for ($i = 0; $i < 25; $i++) {   // 20 per page: 2 pages
            \App\Models\Review::create(['user_id' => $tenant->user_id, 'type' => 'site', 'target_key' => "site:x$i", 'rating' => 4, 'comment' => "Nice $i"]);
        }

        $this->actingAs($admin)->get('/admin/feedback?page=99')->assertRedirect(url('/admin/feedback?page=2'));
        $this->actingAs($admin)->get('/admin/feedback?page=2')->assertOk()->assertSee('Nice 0');
        $this->actingAs($admin)->get('/admin/activity?page=7')->assertRedirect(url('/admin/activity?page=1'));
    }

    public function test_after_an_action_the_admin_stays_on_the_same_page_or_the_home(): void
    {
        $admin = $this->user('admin@gmail.com', 'admin');
        $tenant = $this->user('t@gmail.com', 'tenant');
        $review = \App\Models\Review::create(['user_id' => $tenant->user_id, 'type' => 'site', 'target_key' => 'site:y', 'rating' => 1, 'comment' => 'Spam']);

        $from = url('/admin/feedback?page=2');
        $this->actingAs($admin)->from($from)->post(route('admin.feedback.hide', $review->id), ['hidden' => 1])->assertRedirect($from);

        // The same buttons on the to-do home bring the admin back to the home page.
        $owner = $this->user('o@gmail.com', 'landlord');
        $owner->forceFill(['verified' => false, 'business_permit' => 'p.pdf'])->save();
        $this->actingAs($admin)->from(route('admin.dashboard'))->post(route('admin.users.approve', $owner->user_id))->assertRedirect(route('admin.dashboard'));

        // Coming from somewhere else goes to the full list.
        $this->actingAs($admin)->from(url('/rooms'))->post(route('admin.feedback.hide', $review->id), ['hidden' => 0])->assertRedirect(route('admin.feedback'));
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
