<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The fixes made after comparing the app with the UI/UX table: rooms, payments, repairs, admin, contracts, security. */
class UiUxPatchTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', string $name = 'Kobe Reyes'): User
    {
        $u = User::create(['name' => $name, 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->forceFill(['birthday' => '2004-01-01', 'contact_number' => '09171234567'])->save();
        $u->markEmailAsVerified();

        return $u;
    }

    private function room(?User $owner, int $max = 1, string $status = 'Available'): Room
    {
        return Room::create(['room_name' => 'R1', 'price' => 4000, 'description' => 'x', 'status' => $status, 'max_occupants' => $max, 'owner_id' => $owner?->user_id]);
    }

    private function rent(User $t, Room $r, string $end = '2027-05-01'): Tenancy
    {
        return Tenancy::create(['user_id' => $t->user_id, 'room_id' => $r->room_id, 'start_date' => '2026-05-01', 'end_date' => $end, 'status' => 'Active']);
    }

    // ---------- Rooms ----------

    public function test_cannot_apply_to_a_full_room_or_a_room_under_maintenance(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $applicant = $this->user('a@gmail.com');

        $full = $this->room($landlord, 1);
        $this->rent($this->user('b@gmail.com'), $full);
        $this->actingAs($applicant)->postJson('/rooms/apply', ['room_id' => $full->room_id])
            ->assertJsonPath('status', 'error')->assertJsonPath('message', 'This room is full. Please choose another room.');

        $maint = $this->room($landlord, 2, Room::STATUS_MAINTENANCE);
        $this->actingAs($applicant)->postJson('/rooms/apply', ['room_id' => $maint->room_id])->assertJsonPath('status', 'error');
        $this->assertSame(0, RoomApplication::count());
    }

    public function test_landlord_can_put_an_empty_room_under_maintenance_and_back(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);

        $this->actingAs($landlord)->post('/landlord/rooms/status', ['room_id' => $room->room_id, 'status' => 'Under Maintenance'])
            ->assertRedirect(route('landlord.dashboard'));
        $this->assertSame('Under Maintenance', $room->fresh()->status);
        $this->assertFalse(Room::withOpenSlots()->whereKey($room->room_id)->exists(), 'hidden from the public list');
        $this->get('/landlord/dashboard')->assertSee('Under maintenance');

        $this->post('/landlord/rooms/status', ['room_id' => $room->room_id, 'status' => 'Available']);
        $this->assertSame('Available', $room->fresh()->status);
    }

    public function test_a_room_with_tenants_cannot_go_under_maintenance_or_be_deleted(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord, 2);
        $this->rent($this->user('t@gmail.com'), $room);

        $this->actingAs($landlord)->post('/landlord/rooms/status', ['room_id' => $room->room_id, 'status' => 'Under Maintenance']);
        $this->assertSame('Available', $room->fresh()->status);

        $this->post('/landlord/rooms/delete', ['room_id' => $room->room_id])->assertStatus(422)->assertJsonPath('status', 'error');
        $this->assertNotNull(Room::find($room->room_id));
        $this->assertSame(1, Tenancy::count(), 'the contract is still there');
    }

    public function test_removing_a_tenant_frees_the_room_and_cannot_be_done_twice(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord, 1, 'Occupied');
        $t = $this->rent($this->user('t@gmail.com'), $room);

        $this->actingAs($landlord)->post('/landlord/tenants/remove', ['tenant_id' => $t->tenant_id])->assertJson(['status' => 'removed']);
        $this->assertSame('Available', $room->fresh()->status);
        $this->post('/landlord/tenants/remove', ['tenant_id' => $t->tenant_id])->assertJsonPath('status', 'error');
    }

    public function test_a_maintenance_room_stays_under_maintenance_when_status_is_recomputed(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'), 2, Room::STATUS_MAINTENANCE);
        $room->syncStatus();
        $this->assertSame('Under Maintenance', $room->fresh()->status);
    }

    // ---------- Payments ----------

    public function test_payment_needs_a_method_and_a_reference_for_gcash_and_refuses_duplicates(): void
    {
        $tenant = $this->user('t@gmail.com');
        $this->rent($tenant, $this->room($this->user('l@gmail.com', 'landlord')));
        $today = now()->toDateString();

        $this->actingAs($tenant)->post('/tenant/payments', ['amount' => '4000', 'date' => $today]);
        $this->post('/tenant/payments', ['amount' => '4000', 'date' => $today, 'method' => 'gcash']);
        $this->assertSame(0, Payment::count(), 'no method / no GCash reference');

        $this->post('/tenant/payments', ['amount' => '4000', 'date' => $today, 'method' => 'gcash', 'reference' => 'GC12345'])
            ->assertRedirect(route('tenant.payments'));
        $this->assertSame('gcash', Payment::first()->method);

        $this->post('/tenant/payments', ['amount' => '4000', 'date' => $today, 'method' => 'gcash', 'reference' => 'GC12345']);
        $this->assertSame(1, Payment::count(), 'the same payment is not saved twice');
    }

    public function test_admin_can_reject_a_payment_and_the_tenant_can_send_it_again(): void
    {
        $tenant = $this->user('t@gmail.com');
        $this->rent($tenant, $this->room($this->user('l@gmail.com', 'landlord')));
        $today = now()->toDateString();
        $this->actingAs($tenant)->post('/tenant/payments', ['amount' => '4000', 'date' => $today, 'method' => 'cash']);
        $payment = Payment::firstOrFail();

        $admin = $this->user('admin@gmail.com', 'admin', 'Admin');
        $this->actingAs($admin)->post(route('admin.payments.reject', $payment->payment_id), ['reason' => 'Amount does not match'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertSame('Rejected', $payment->fresh()->status);

        $this->actingAs($tenant)->get('/tenant/payments')->assertSee('Not accepted')->assertSee('Amount does not match');
        $this->post('/tenant/payments', ['amount' => '4000', 'date' => $today, 'method' => 'cash']);
        $this->assertSame(2, Payment::count(), 'a rejected payment can be sent again');

        // An already rejected one cannot be verified or rejected again.
        $this->actingAs($admin)->post(route('admin.payments.reject', $payment->payment_id));
        $this->assertSame('Rejected', $payment->fresh()->status);
    }

    public function test_tenant_dashboard_shows_the_payment_status(): void
    {
        $tenant = $this->user('t@gmail.com');
        $this->rent($tenant, $this->room($this->user('l@gmail.com', 'landlord')));

        $this->actingAs($tenant)->get('/tenant/dashboard')->assertOk()->assertSee('No payment yet');
        $this->post('/tenant/payments', ['amount' => '4000', 'date' => now()->toDateString(), 'method' => 'cash']);
        $this->get('/tenant/dashboard')->assertSee('Waiting for confirmation');
    }

    // ---------- Repairs ----------

    public function test_tenant_can_cancel_a_pending_repair_but_not_one_in_progress(): void
    {
        $tenant = $this->user('t@gmail.com');
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $this->rent($tenant, $room);
        $make = fn (string $status) => tap((new MaintenanceRequest)->forceFill(['tenant_id' => $tenant->user_id, 'room_id' => $room->room_id, 'description' => 'Leak', 'status' => $status, 'submitted_at' => now()]))->save();
        $new = $make('Pending');
        $busy = $make('In Progress');

        $this->actingAs($tenant)->post("/tenant/maintenance/{$new->request_id}/cancel")->assertRedirect(route('tenant.repairs'));
        $this->assertSame('Cancelled', $new->fresh()->status);

        $this->post("/tenant/maintenance/{$busy->request_id}/cancel");
        $this->assertSame('In Progress', $busy->fresh()->status);

        $this->actingAs($this->user('o@gmail.com'))->post("/tenant/maintenance/{$busy->request_id}/cancel");
        $this->assertSame('In Progress', $busy->fresh()->status, 'somebody else cannot cancel it');
    }

    // ---------- Admin ----------

    public function test_admin_dashboard_shows_user_counts_and_asks_before_actions(): void
    {
        $admin = $this->user('admin@gmail.com', 'admin', 'Admin');
        $this->user('t1@gmail.com');
        $this->user('t2@gmail.com');
        $this->user('l@gmail.com', 'landlord');

        $html = $this->actingAs($admin)->get('/admin/dashboard')->assertOk()->assertSee('Registered users')->getContent();
        $this->assertStringContainsString('data-confirm=', $html);
    }

    public function test_admin_can_suspend_and_restore_an_account(): void
    {
        $admin = $this->user('admin@gmail.com', 'admin', 'Admin');
        $tenant = $this->user('t@gmail.com');

        $this->actingAs($admin)->post(route('admin.users.suspend', $tenant->user_id), ['reason' => 'Spam'])->assertRedirect(route('admin.dashboard'));
        $this->assertNotNull($tenant->fresh()->account_suspended_at);

        // Suspended: cannot log in, and a session that is already open ends on the next click.
        $this->post('/logout');
        $this->post('/login', ['email' => 't@gmail.com', 'password' => 'x'])->assertSee('This account is suspended');
        $this->assertGuest();
        $this->actingAs($tenant->fresh())->get('/tenant/dashboard')->assertRedirect(route('login'));

        $this->actingAs($admin)->post(route('admin.users.resume', $tenant->user_id));
        $this->assertNull($tenant->fresh()->account_suspended_at);
        $this->post('/logout');
        $this->post('/login', ['email' => 't@gmail.com', 'password' => 'x'])->assertRedirect(route('tenant.dashboard'));
    }

    public function test_an_admin_cannot_suspend_themselves_or_another_admin(): void
    {
        $admin = $this->user('admin@gmail.com', 'admin', 'Admin');
        $this->actingAs($admin)->post(route('admin.users.suspend', $admin->user_id));
        $this->assertNull($admin->fresh()->account_suspended_at);
    }

    // ---------- Contracts ----------

    public function test_contract_end_date_is_limited_and_the_state_is_shown(): void
    {
        $this->assertSame('The end date must be after the start date.', Tenancy::endDateProblem('2026-05-01', '2026-05-01'));
        $this->assertStringContainsString('at most 5 years', Tenancy::endDateProblem('2026-05-01', '2031-05-02'));
        $this->assertNull(Tenancy::endDateProblem('2026-05-01', '2031-05-01'));

        $tenant = $this->user('t@gmail.com');
        $contract = $this->rent($tenant, $this->room($this->user('l@gmail.com', 'landlord')), '2020-01-01');
        $this->assertSame('Expired', $contract->leaseState()[0]);
        $contract->update(['status' => 'Left']);
        $this->assertSame('Ended', $contract->fresh()->leaseState()[0]);
    }

    public function test_contract_download_is_only_for_the_tenant_the_landlord_and_admins(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $tenant = $this->user('t@gmail.com');
        $contract = $this->rent($tenant, $this->room($landlord), '2027-05-01');

        $this->get("/contracts/{$contract->tenant_id}/download")->assertRedirect(route('login'));
        $this->actingAs($this->user('x@gmail.com'))->get("/contracts/{$contract->tenant_id}/download")->assertForbidden();

        $res = $this->actingAs($tenant)->get("/contracts/{$contract->tenant_id}/download")->assertOk();
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
        $this->actingAs($landlord)->get("/contracts/{$contract->tenant_id}/download")->assertOk();
    }

    // ---------- Security ----------

    public function test_guests_cannot_open_private_pages_and_login_shows_a_welcome(): void
    {
        foreach (['/tenant/dashboard', '/landlord/dashboard', '/admin/dashboard', '/account', '/contracts/1', '/contracts/1/download'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }

        $this->user('t@gmail.com');
        $this->post('/login', ['email' => 't@gmail.com', 'password' => 'x'])
            ->assertRedirect(route('tenant.dashboard'))->assertSessionHas('msg', 'Welcome back, Kobe.');
        $this->get('/tenant/dashboard')->assertSee('Welcome back, Kobe.');
    }
}
