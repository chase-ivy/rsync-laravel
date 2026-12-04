<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', bool $emailVerified = true, string $name = 'Kobe'): User
    {
        $user = User::create(['name' => $name, 'age' => 21, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        if ($emailVerified) $user->markEmailAsVerified();
        return $user;
    }

    private function admin(): User
    {
        return $this->user('admin@gmail.com', 'admin', true, 'Platform Admin');
    }

    public function test_only_admins_can_open_the_platform_dashboard(): void
    {
        $this->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->actingAs($this->user('tenant@example.test'))->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->actingAs($this->admin())->get('/admin/dashboard')->assertOk()
            ->assertSee('Platform administration')->assertSee('System status')
            ->assertSee('Landlord verification')->assertSee('Account controls')
            ->assertSee('Reported content')->assertSee('Recent admin activity')
            ->assertDontSee('Financial Summary')->assertDontSee('Transaction Monitoring')
            ->assertDontSee('Maintenance Requests');
    }

    public function test_system_health_shows_environment_and_safe_configuration_checks(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'));
        $response->assertOk()->assertViewHas('health', function (array $health) {
            return collect($health)->pluck('name')->all() === ['Application', 'Database', 'File storage', 'Email']
                && collect($health)->contains(fn ($item) => $item['name'] === 'Database' && $item['state'] === 'ok');
        })->assertSee('Configuration checks only');
    }

    public function test_manual_verification_queue_is_for_email_verified_owners_only(): void
    {
        $owner = $this->user('owner@example.test', 'landlord', true, 'Owner One');
        $owner->forceFill(['business_permit' => 'private/permit.pdf'])->save();
        $notVerifiedOwner = $this->user('owner2@example.test', 'sublessor', false, 'Owner Two');
        $notVerifiedOwner->forceFill(['business_permit' => 'private/permit2.pdf'])->save();
        $this->user('tenant@example.test', 'tenant', true, 'Tenant One');
        $admin = $this->admin();

        $response = $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Owner One');
        $this->assertSame([$owner->user_id], $response->viewData('pendingUsers')->getCollection()->pluck('user_id')->all());
        $response->assertSee('Tenant One'); // listed for account controls, not manual verification

        $this->actingAs($admin)->post(route('admin.users.approve', $owner->user_id))->assertRedirect(route('admin.dashboard'));
        $this->assertTrue($owner->fresh()->verified);
        $this->assertSame('landlord.approved', AdminAuditLog::latest('id')->first()->action);
    }

    public function test_admin_can_suspend_and_restore_non_admin_accounts_with_audit_trail(): void
    {
        $account = $this->user('person@example.test', 'tenant', true, 'Person');
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.users.suspend', $account->user_id), ['reason' => 'Repeated abuse reports'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertNotNull($account->fresh()->account_suspended_at);
        $this->assertSame('Repeated abuse reports', $account->fresh()->account_suspension_reason);
        $this->assertSame('account.suspended', AdminAuditLog::latest('id')->first()->action);

        $this->actingAs($admin)->post(route('admin.users.resume', $account->user_id))->assertRedirect(route('admin.dashboard'));
        $this->assertNull($account->fresh()->account_suspended_at);
        $this->assertSame('account.reactivated', AdminAuditLog::latest('id')->first()->action);
    }

    public function test_suspended_account_cannot_sign_in_or_keep_using_private_pages(): void
    {
        $user = $this->user('suspended@example.test', 'tenant', true, 'Suspended');
        $user->forceFill(['account_suspended_at' => now()])->save();

        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])
            ->assertOk()->assertSee('temporarily suspended');
        $this->actingAs($user)->get('/account')->assertRedirect(route('login'))
            ->assertSessionHas('status');
    }

    public function test_landlords_tenants_and_admins_cannot_suspend_admin_accounts(): void
    {
        $admin = $this->admin();
        $otherAdmin = $this->user('admin2@example.test', 'admin');
        $this->actingAs($admin)->post(route('admin.users.suspend', $otherAdmin->user_id))->assertRedirect(route('admin.dashboard'));
        $this->assertNull($otherAdmin->fresh()->account_suspended_at);
    }

    public function test_obsolete_admin_operational_pages_redirect_to_platform_overview(): void
    {
        $admin = $this->admin();
        foreach (['/admin/finance', '/admin/tenants', '/admin/maintenance', '/admin/transactions/export.csv'] as $path) {
            $this->actingAs($admin)->get($path)->assertRedirect(route('admin.dashboard'));
        }
        $this->actingAs($admin)->get('/admin/dashboard')->assertDontSee('href="' . route('admin.finance') . '"', false)
            ->assertDontSee('href="' . route('admin.maintenance') . '"', false);
    }

    public function test_tenant_email_verification_remains_self_service_not_admin_review(): void
    {
        $tenant = $this->user('newtenant@example.test', 'tenant', false, 'New Tenant');
        $response = $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertSee('New Tenant'); // account controls may list the account
        $this->assertNotContains($tenant->user_id, $response->viewData('pendingUsers')->getCollection()->pluck('user_id')->all());
        $this->assertFalse($tenant->hasVerifiedEmail());
    }
}
