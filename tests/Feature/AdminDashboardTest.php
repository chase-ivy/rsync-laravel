<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\MaintenanceRequest;
use App\Models\MessageReport;
use App\Models\Payment;
use App\Models\Report;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase A: the admin is a platform operator only. The to-do home (adviser option 3A), Verifications of landlords'
 * documents, and NO access to tenants' money, contracts, repairs or IDs (the old Financial Summary, Verify Payments,
 * Transaction Monitoring, Finance, Tenants and Maintenance pages and their forms are gone: 404).
 */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', bool $emailVerified = true, string $name = 'Kobe'): User
    {
        $user = User::create(['name' => $name, 'age' => 21, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        if ($emailVerified) {
            $user->markEmailAsVerified();
        }

        return $user;
    }

    private function admin(): User
    {
        return $this->user('admin@gmail.com', 'admin', true, 'Ana Admin');
    }

    /** A landlord who sent documents and waits for a check. */
    private function pendingLandlord(string $email = 'l@gmail.com', string $name = 'Lara Landlord', string $role = 'landlord'): User
    {
        $u = $this->user($email, $role, true, $name);
        $u->forceFill(['verified' => false, 'business_permit' => 'p.pdf', 'business_permit_uploaded_at' => now()])->save();

        return $u;
    }

    public function test_only_admins_can_open_it_and_admins_land_there_after_login(): void
    {
        $this->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->actingAs($this->user('t@gmail.com'))->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->actingAs($this->user('l@gmail.com', 'landlord'))->get('/admin/dashboard')->assertRedirect(route('login'));

        $this->admin();
        $this->post('/logout');
        $this->post('/login', ['email' => 'admin@gmail.com', 'password' => 'secret123'])->assertRedirect(route('admin.dashboard'));
        $this->get('/admin')->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/dashboard')->assertOk()
            ->assertSee('Ana', false)->assertSee('Verifications')->assertSee('Reports')->assertSee('Deletion requests')
            ->assertSee('Suspended accounts')->assertSee('The platform at a glance')
            ->assertSee('data-public-nav', false)   // the shared top bar
            ->assertDontSee('Financial Summary')->assertDontSee('Verify Payments')->assertDontSee('Transaction Monitoring');
    }

    public function test_admins_are_not_kept_logged_in(): void
    {
        $this->admin();
        $res = $this->post('/login', ['email' => 'admin@gmail.com', 'password' => 'secret123', 'remember' => '1']);
        $res->assertRedirect(route('admin.dashboard'));
        $this->assertEmpty(array_filter($res->headers->getCookies(), fn ($c) => str_starts_with($c->getName(), 'remember_')));
    }

    public function test_nobody_can_register_as_admin(): void
    {
        $this->post('/register', [
            'email' => 'sneaky@gmail.com', 'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'role' => 'admin', 'agree' => '1',
        ]);
        $this->assertNull(User::where('email', 'sneaky@gmail.com')->first());
    }

    public function test_home_shows_counts_only_and_no_money(): void
    {
        $landlord = $this->user('owner@gmail.com', 'landlord', true, 'Owner');
        $tenant = $this->user('t@gmail.com', 'tenant', true, 'Tina Tenant');
        $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => 'Room A', 'price' => 4321, 'max_occupants' => 2, 'status' => 'Available']);
        $t = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active', 'monthly_rent' => 4321]);
        Payment::create(['user_id' => $tenant->user_id, 'tenancy_id' => $t->tenant_id, 'amount' => 98765, 'date' => now()->toDateString(), 'status' => 'Verified']);
        $this->pendingLandlord();

        $html = $this->actingAs($this->admin())->get('/admin/dashboard')->assertOk()->getContent();
        $this->assertStringContainsString('<b>1</b><strong>Verifications</strong>', $html);
        $this->assertStringContainsString('Lara Landlord', $html);
        $this->assertStringContainsString('<b>1</b><span>Running contracts</span>', $html);
        foreach (['₱', '98,765', '98765', '4,321', 'Tina Tenant'] as $secret) {
            $this->assertStringNotContainsString($secret, $html, $secret);
        }
    }

    public function test_removed_admin_pages_and_forms_answer_404_and_change_nothing(): void
    {
        $admin = $this->admin();
        $tenant = $this->user('t@gmail.com');
        $room = Room::create(['room_name' => 'R', 'price' => 3000, 'max_occupants' => 2]);
        $c = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $p = Payment::create(['user_id' => $tenant->user_id, 'amount' => 5000, 'date' => now()->toDateString(), 'status' => 'Pending']);
        $req = MaintenanceRequest::create(['tenant_id' => $tenant->user_id, 'room_id' => $room->room_id, 'description' => 'Fix', 'status' => 'Pending']);

        foreach (['/admin/finance', '/admin/tenants', '/admin/maintenance', '/admin/transactions/export.csv', '/admin/transactions/report'] as $url) {
            $this->actingAs($admin)->get($url)->assertNotFound();
        }
        $this->post('/admin/payments/' . $p->payment_id . '/verify')->assertNotFound();
        $this->post('/admin/contracts/update', ['tenant_id' => $c->tenant_id, 'start_date' => '2026-02-01', 'end_date' => '2027-02-01'])->assertNotFound();
        $this->post('/admin/contracts/status', ['tenant_id' => $c->tenant_id, 'payment_status' => 'Delayed'])->assertNotFound();
        $this->post('/admin/transactions', ['user_id' => $tenant->user_id, 'type' => 'Deposit', 'amount' => '100', 'date' => '2026-05-01', 'status' => 'Pending'])->assertNotFound();
        $this->post('/admin/transactions/paid', ['transaction_id' => '202605-RM01'])->assertNotFound();
        $this->post('/admin/maintenance/status', ['request_id' => $req->request_id, 'status' => 'Completed'])->assertNotFound();

        $this->assertSame('Pending', $p->fresh()->status);
        $this->assertSame('2026-01-01', $c->fresh()->start_date->toDateString());
        $this->assertNotSame('Delayed', $c->fresh()->payment_status);
        $this->assertSame(0, Transaction::count());
        $this->assertSame('Pending', $req->fresh()->status);

        // The admin cannot open the tenant's contract either (need-to-know).
        $this->get(route('contracts.show', $c->tenant_id))->assertForbidden();
        // Old addresses of those pages go to the admin home.
        foreach (['/report.php', '/maintainance.php', '/tenants.php'] as $old) {
            $this->get($old)->assertRedirect(route('admin.dashboard'));
        }
    }

    public function test_verifications_list_only_landlords_with_documents_and_approve_makes_rooms_public(): void
    {
        $lara = $this->pendingLandlord();
        $sub = $this->pendingLandlord('s@gmail.com', 'Sam Sublessor', 'sublessor');
        $this->user('t@gmail.com', 'tenant', true, 'Tess Tenant');                  // tenants are never reviewed
        $this->user('n@gmail.com', 'landlord', true, 'Nico Nothing')->forceFill(['verified' => false])->save();   // sent nothing
        $room = Room::create(['owner_id' => $lara->user_id, 'room_name' => 'Lara Room', 'price' => 3000, 'max_occupants' => 2, 'status' => 'Available']);
        $admin = $this->admin();

        $this->get('/rooms')->assertDontSee('Lara Room');   // not approved yet: hidden

        $this->actingAs($admin)->get('/admin/verifications')->assertOk()
            ->assertSee('Lara Landlord')->assertSee('Sam Sublessor')
            ->assertDontSee('Tess Tenant')->assertDontSee('Nico Nothing')
            ->assertSee(route('account.permit.show', $lara->user_id), false);

        $this->post(route('admin.users.approve', $lara->user_id))->assertRedirect(route('admin.verifications'));
        $this->assertTrue($lara->fresh()->verified);
        $this->get('/rooms')->assertSee('Lara Room');   // cache cleared: public at once
        $this->assertSame(1, AdminAuditLog::where('action', 'user.approved')->count());

        $this->post(route('admin.users.reject', $sub->user_id));
        $this->assertNotNull($sub->fresh()->verification_rejected_at);
        $this->assertNotNull(User::find($sub->user_id));   // nothing deleted
        $this->get('/admin/verifications')->assertDontSee('id="u' . $sub->user_id . '"', false);

        // Tenants and admins cannot be approved or rejected.
        $tess = User::where('email', 't@gmail.com')->first();
        $this->post(route('admin.users.approve', $tess->user_id))->assertSessionHas('msg', 'err:That account is not waiting for a check.');
        $this->post(route('admin.users.reject', $admin->user_id))->assertSessionHas('msg', 'err:That account is not waiting for a check.');
        $this->assertFalse($tess->fresh()->verified);
    }

    public function test_grandfathered_landlords_are_listed_and_the_approval_can_be_taken_back(): void
    {
        $old = $this->user('old@gmail.com', 'landlord', true, 'Olga Oldlisting');
        $old->forceFill(['verified' => true, 'approved_without_documents_at' => now()])->save();
        Room::create(['owner_id' => $old->user_id, 'room_name' => 'Olga Room', 'price' => 3000, 'max_occupants' => 2, 'status' => 'Available']);
        $this->get('/rooms')->assertSee('Olga Room');

        $this->actingAs($this->admin())->get('/admin/verifications')->assertSee('Approved before document checks')->assertSee('Olga Oldlisting');
        $this->post(route('admin.users.reject', $old->user_id));
        $this->assertFalse($old->fresh()->verified);
        $this->assertNull($old->fresh()->approved_without_documents_at);
        $this->get('/rooms')->assertDontSee('Olga Room');
    }

    public function test_every_admin_form_writes_one_activity_line(): void
    {
        $admin = $this->admin();
        $tenant = $this->user('t@gmail.com');
        $landlord = $this->pendingLandlord();
        $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => 'R', 'price' => 3000, 'max_occupants' => 2]);
        $report = Report::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'type' => 'listing', 'subject' => 'Fake', 'message' => 'Not real at all', 'status' => 'Pending']);
        $stay = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $msg = \App\Models\ApplicationMessage::create(['tenancy_id' => $stay->tenant_id, 'sender_id' => $landlord->user_id, 'body' => 'Pay me first']);
        $mr = MessageReport::forceCreate(['message_id' => $msg->id, 'reporter_id' => $tenant->user_id, 'reason' => 'scam']);
        $review = \App\Models\Review::create(['user_id' => $tenant->user_id, 'type' => 'site', 'target_key' => 'site', 'rating' => 1, 'comment' => 'x']);

        $this->actingAs($admin);
        $posts = [
            route('admin.users.approve', $landlord->user_id) => [],
            route('admin.reports.status', $report->report_id) => ['status' => 'Resolved'],
            route('admin.messages.dismiss', $mr->id) => [],
            route('admin.messages.dismiss', 99999) => [],            // nothing to dismiss: still logged
            route('admin.feedback.hide', $review->id) => ['hidden' => 1],
            route('admin.accounts.suspend', $tenant->user_id) => ['reason' => 'Spam'],
            route('admin.accounts.restore', $tenant->user_id) => [],
            route('admin.users.reject', 99999) => [],                // refused: still logged by the backstop
        ];
        foreach ($posts as $url => $data) {
            $before = AdminAuditLog::count();
            $this->post($url, $data);
            $this->assertSame($before + 1, AdminAuditLog::count(), $url);
        }
        $this->get('/admin/activity')->assertOk()->assertSee('Dismissed message report')->assertSee('admin.users.reject');
    }

    public function test_landlord_plans_show_status_without_amounts(): void
    {
        $l = $this->user('plan@gmail.com', 'landlord', true, 'Paolo Plan');
        \App\Models\Subscription::startFromSignUp($l, 'professional');

        $html = $this->actingAs($this->admin())->get('/admin/subscriptions')->assertOk()->assertSee('Paolo Plan')->assertSee('Professional')->assertSee('Free trial')->getContent();
        $this->assertStringNotContainsString('399', $html);
        $this->assertStringNotContainsString('₱', $html);
    }

    public function test_unverified_admin_can_look_but_not_act(): void
    {
        $admin = $this->user('a2@gmail.com', 'admin', false);
        $landlord = $this->pendingLandlord();

        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
        $this->actingAs($admin)->post(route('admin.users.approve', $landlord->user_id))->assertRedirect(route('verification.notice'));
        $this->assertFalse($landlord->fresh()->verified);
    }

    public function test_old_address_redirects(): void
    {
        $this->get('/admin_dashboard.php')->assertRedirect(route('admin.dashboard'));
    }

    public function test_make_admin_command(): void
    {
        $u = $this->user('Kenneth@Gmail.com');

        $this->artisan('rsync:make-admin', ['email' => 'nobody@gmail.com'])->assertFailed();

        $this->artisan('rsync:make-admin', ['email' => 'kenneth@gmail.com'])
            ->expectsConfirmation('Make this user an admin?', 'no')->assertSuccessful();
        $this->assertSame('tenant', $u->fresh()->role);

        $this->artisan('rsync:make-admin', ['email' => 'kenneth@gmail.com'])
            ->expectsConfirmation('Make this user an admin?', 'yes')->assertSuccessful();
        $this->assertSame('admin', $u->fresh()->role);
        $this->assertSame(1, AdminAuditLog::where('action', 'admin.created')->count());

        $this->artisan('rsync:make-admin', ['email' => 'kenneth@gmail.com'])
            ->expectsOutput('Kenneth@Gmail.com is already an admin.')->assertSuccessful();

        // Someone who owns rooms keeps their role: the admin needs a separate account (review M8).
        $owner = $this->user('owner@gmail.com', 'landlord');
        Room::create(['owner_id' => $owner->user_id, 'room_name' => 'Mine', 'price' => 1000, 'max_occupants' => 1]);
        $this->artisan('rsync:make-admin', ['email' => 'owner@gmail.com'])->assertFailed();
        $this->assertSame('landlord', $owner->fresh()->role);
    }

    public function test_verification_search_ignores_case_and_treats_wildcards_as_text(): void
    {
        $this->pendingLandlord('a@gmail.com', 'Alice 100% Owner');
        $this->pendingLandlord('b@gmail.com', 'Ben_Owner');
        $this->pendingLandlord('c@gmail.com', 'Cora Plain');
        $admin = $this->admin();

        $this->actingAs($admin)->get('/admin/verifications?q=ALICE')->assertOk()->assertSee('Alice 100% Owner')->assertDontSee('Cora Plain');
        $this->actingAs($admin)->get('/admin/verifications?q=' . rawurlencode('%'))->assertOk()->assertSee('Alice 100% Owner')->assertDontSee('Cora Plain');
        $this->actingAs($admin)->get('/admin/verifications?q=_')->assertOk()->assertSee('Ben_Owner')->assertDontSee('Cora Plain');
        $this->actingAs($admin)->get('/admin/verifications?q[]=x')->assertOk()->assertSee('Cora Plain');
        $this->assertSame('%a!_b!%c!!d\\%', \App\Support\AdminSearch::pattern('A_b%c!d\\'));
    }
}
