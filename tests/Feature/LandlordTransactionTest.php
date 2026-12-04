<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\Tenancy;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LandlordTransactionTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $user = User::create(['name' => ucfirst(strtok($email, '@')), 'age' => 25, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        $user->markEmailAsVerified();
        if ($user->isOwner()) $this->giveOwnerContractPolicy($user);
        return $user;
    }

    public function test_landlord_transaction_records_and_print_exports_are_owner_scoped(): void
    {
        $landlord = $this->user('landlord@example.test', 'landlord');
        $other = $this->user('other@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $otherTenant = $this->user('other-tenant@example.test', 'tenant');
        $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => 'My Room', 'price' => 4000, 'status' => 'Available', 'max_occupants' => 1]);
        $otherRoom = Room::create(['owner_id' => $other->user_id, 'room_name' => 'Private Room', 'price' => 4000, 'status' => 'Available', 'max_occupants' => 1]);
        $mine = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $theirs = Tenancy::create(['user_id' => $otherTenant->user_id, 'room_id' => $otherRoom->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $mineTxn = Transaction::create(['transaction_id' => '202611-RM01', 'tenancy_id' => $mine->tenant_id, 'user_id' => $tenant->user_id, 'type' => 'Rental Payment', 'amount' => 4000, 'date' => '2026-11-01', 'status' => 'Pending']);
        Transaction::create(['transaction_id' => '202611-RM02', 'tenancy_id' => $theirs->tenant_id, 'user_id' => $otherTenant->user_id, 'type' => 'Deposit', 'amount' => 9000, 'date' => '2026-11-02', 'status' => 'Pending']);

        $this->actingAs($landlord)->get(route('landlord.transactions'))->assertOk()
            ->assertSee('Tenant')->assertSee('My Room')->assertDontSee('Other-tenant')->assertDontSee('Private Room');
        $this->actingAs($landlord)->post(route('landlord.transactions.paid', $mineTxn->transaction_id))->assertRedirect(route('landlord.transactions'));
        $this->assertSame('Completed', $mineTxn->fresh()->status);

        $csv = $this->actingAs($landlord)->get(route('landlord.transactions.export.csv'));
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('202611-RM01', $csv->streamedContent());
        $this->assertStringNotContainsString('202611-RM02', $csv->streamedContent());
        $this->actingAs($landlord)->get(route('landlord.transactions.export.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($landlord)->get(route('landlord.transactions.print'))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_landlord_can_record_a_transaction_against_its_own_current_tenant(): void
    {
        $owner = $this->user('landlord@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $room = Room::create(['owner_id' => $owner->user_id, 'room_name' => 'Room', 'price' => 3500, 'status' => 'Available', 'max_occupants' => 1]);
        $tenancy = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);

        $this->actingAs($owner)->post(route('landlord.transactions.store'), [
            'tenancy_id' => $tenancy->tenant_id, 'type' => 'Rental Payment', 'amount' => '3500', 'date' => now()->toDateString(), 'status' => 'Pending',
        ])->assertRedirect(route('landlord.transactions'));
        $this->assertDatabaseHas('transactions', ['user_id' => $tenant->user_id, 'tenancy_id' => $tenancy->tenant_id, 'amount' => 3500, 'status' => 'Pending']);
    }
}
