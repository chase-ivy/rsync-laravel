<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LandlordFinanceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $user = User::create(['name' => ucfirst(strtok($email, '@')), 'age' => 25, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        $user->markEmailAsVerified();
        if ($user->isOwner()) $this->giveOwnerContractPolicy($user);
        return $user;
    }

    public function test_landlord_sees_only_payments_linked_to_their_room_tenancies(): void
    {
        $landlord = $this->user('landlord@example.test', 'landlord');
        $otherLandlord = $this->user('other@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $otherTenant = $this->user('other-tenant@example.test', 'tenant');
        $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => 'My Room', 'price' => 4000, 'status' => 'Available', 'max_occupants' => 1]);
        $otherRoom = Room::create(['owner_id' => $otherLandlord->user_id, 'room_name' => 'Private Room', 'price' => 4000, 'status' => 'Available', 'max_occupants' => 1]);
        $mine = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $theirs = Tenancy::create(['user_id' => $otherTenant->user_id, 'room_id' => $otherRoom->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $payment = Payment::create(['user_id' => $tenant->user_id, 'tenancy_id' => $mine->tenant_id, 'amount' => 4200, 'date' => '2026-11-01', 'status' => 'Pending']);
        Payment::create(['user_id' => $otherTenant->user_id, 'tenancy_id' => $theirs->tenant_id, 'amount' => 9900, 'date' => '2026-11-02', 'status' => 'Pending']);

        $this->actingAs($landlord)->get(route('landlord.finance'))->assertOk()
            ->assertSee('tenant@example.test')->assertSee('My Room')->assertDontSee('other-tenant@example.test')->assertDontSee('Private Room');
        $this->actingAs($landlord)->post(route('landlord.payments.verify', $payment->payment_id))->assertRedirect(route('landlord.finance'));
        $this->assertSame('Verified', $payment->fresh()->status);

        $csv = $this->actingAs($landlord)->get(route('landlord.finance.export.csv'));
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Tenant', $csv->streamedContent());
        $this->assertStringNotContainsString('Other-tenant', $csv->streamedContent());

        $pdf = $this->actingAs($landlord)->get(route('landlord.finance.export.pdf'));
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $print = $this->actingAs($landlord)->get(route('landlord.finance.print'));
        $print->assertOk()->assertHeader('content-type', 'application/pdf')->assertHeader('content-disposition', 'inline; filename=rental-payments-' . now()->format('Ymd') . '.pdf');
    }

    public function test_tenant_payment_submission_is_tied_to_current_tenancy_for_owner_privacy(): void
    {
        $landlord = $this->user('landlord@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => 'My Room', 'price' => 4000, 'status' => 'Available', 'max_occupants' => 1]);
        $tenancy = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);

        $this->actingAs($tenant)->post('/tenant/payments', ['amount' => '4000', 'date' => now()->toDateString()])->assertRedirect(route('tenant.payment-history'));
        $this->assertSame($tenancy->tenant_id, Payment::first()->tenancy_id);
    }
}
