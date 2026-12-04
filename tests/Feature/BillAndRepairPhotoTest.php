<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\TenantBill;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BillAndRepairPhotoTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $user = User::create(['name' => ucfirst(strtok($email, '@')), 'age' => 24, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        $user->markEmailAsVerified();
        return $user;
    }

    private function rental(User $owner, User $tenant, string $name = 'Test Room'): Tenancy
    {
        $room = Room::create(['owner_id' => $owner->user_id, 'room_name' => $name, 'price' => 5200, 'max_occupants' => 2, 'status' => 'Occupied']);
        return Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => now()->subMonth()->toDateString(), 'end_date' => now()->addMonths(6)->toDateString(), 'status' => 'Active', 'monthly_rent' => 5200]);
    }

    public function test_tenant_can_attach_a_private_image_and_only_related_people_can_view_it(): void
    {
        Storage::fake('local');
        $owner = $this->user('owner@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $other = $this->user('other@example.test', 'tenant');
        $tenancy = $this->rental($owner, $tenant);

        $this->actingAs($tenant)->post(route('tenant.maintenance.store'), [
            'room_id' => $tenancy->room_id,
            'description' => 'Water leaking under the sink',
            'photo' => UploadedFile::fake()->image('leak.jpg'),
        ])->assertRedirect(route('tenant.repairs'));

        $repair = MaintenanceRequest::firstOrFail();
        $this->assertNotEmpty($repair->photo_path);
        Storage::disk('local')->assertExists($repair->photo_path);
        $this->actingAs($tenant)->get(route('maintenance.photo', $repair->request_id))->assertOk();
        $this->actingAs($owner)->get(route('maintenance.photo', $repair->request_id))->assertOk();
        $this->actingAs($other)->get(route('maintenance.photo', $repair->request_id))->assertForbidden();
        $this->actingAs($tenant)->get(route('tenant.repairs'))->assertSee('View attached photo');
    }

    public function test_photo_upload_rejects_non_images_and_description_remains_required(): void
    {
        Storage::fake('local');
        $owner = $this->user('owner@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $tenancy = $this->rental($owner, $tenant);

        $this->actingAs($tenant)->from(route('tenant.maintenance'))->post(route('tenant.maintenance.store'), [
            'room_id' => $tenancy->room_id, 'description' => 'Broken latch',
            'photo' => UploadedFile::fake()->create('bad.exe', 10, 'application/x-msdownload'),
        ])->assertRedirect(route('tenant.maintenance'))->assertSessionHas('msg');
        $this->assertSame(0, MaintenanceRequest::count());

        $this->post(route('tenant.maintenance.store'), ['room_id' => $tenancy->room_id, 'description' => '', 'photo' => null]);
        $this->assertSame(0, MaintenanceRequest::count());
    }

    public function test_landlord_can_record_a_utility_bill_and_tenant_gets_a_notice(): void
    {
        $owner = $this->user('owner@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $tenancy = $this->rental($owner, $tenant);
        $due = now('Asia/Manila')->addDays(5)->toDateString();

        $this->actingAs($owner)->post(route('landlord.bills.store'), [
            'tenancy_id' => $tenancy->tenant_id,
            'bill_type' => 'Water',
            'amount' => '650.50',
            'due_date' => $due,
            'description' => 'November water bill',
        ])->assertRedirect(route('landlord.bills'));

        $bill = TenantBill::firstOrFail();
        $this->assertSame('Pending', $bill->status);
        $this->assertSame('650.50', $bill->amount);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $tenant->user_id]);
        $this->actingAs($tenant)->get(route('tenant.bills'))->assertOk()->assertSee('Water')->assertSee('650.50')->assertSee(\Illuminate\Support\Carbon::parse($due)->format('M j, Y'));
        $this->get(route('tenant.dashboard'))->assertSee('Upcoming utility bills')->assertSee('Water');
    }

    public function test_landlord_cannot_create_or_update_a_bill_for_another_landlords_tenant(): void
    {
        $owner = $this->user('owner@example.test', 'landlord');
        $otherOwner = $this->user('other-owner@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $tenancy = $this->rental($otherOwner, $tenant);
        $due = now('Asia/Manila')->addDays(3)->toDateString();

        $this->actingAs($owner)->post(route('landlord.bills.store'), [
            'tenancy_id' => $tenancy->tenant_id, 'bill_type' => 'Electricity', 'amount' => '1200', 'due_date' => $due,
        ])->assertRedirect(route('landlord.bills'));
        $this->assertSame(0, TenantBill::count());

        $bill = TenantBill::create(['tenancy_id' => $tenancy->tenant_id, 'bill_type' => 'Water', 'amount' => 300, 'due_date' => $due, 'status' => 'Pending']);
        $this->actingAs($owner)->post(route('landlord.bills.paid', $bill->bill_id))->assertForbidden();
        $this->assertSame('Pending', $bill->fresh()->status);
    }
}
