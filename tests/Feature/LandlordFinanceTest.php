<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Landlord Money pages (ported from feature/lease-admin-update, Zhoul09: LandlordFinanceTest + LandlordTransactionTest).
 * Adapted: one controller, a printable page instead of the dompdf files (no new package).
 */
class LandlordFinanceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role): User
    {
        $user = User::create(['name' => ucfirst(strtok($email, '@')), 'age' => 25, 'email' => $email, 'password' => Hash::make('secret123'), 'role' => $role]);
        $user->markEmailAsVerified();

        return $user;
    }

    /** @return array{0: User, 1: User, 2: Tenancy, 3: Tenancy} landlord, tenant, my contract, someone else's contract */
    private function world(): array
    {
        $landlord = $this->user('landlord@example.test', 'landlord');
        $other = $this->user('other@example.test', 'landlord');
        $tenant = $this->user('tenant@example.test', 'tenant');
        $otherTenant = $this->user('stranger@example.test', 'tenant');
        $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => 'My Room', 'price' => 4000, 'status' => 'Available', 'max_occupants' => 1]);
        $otherRoom = Room::create(['owner_id' => $other->user_id, 'room_name' => 'Private Room', 'price' => 4000, 'status' => 'Available', 'max_occupants' => 1]);
        $mine = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $theirs = Tenancy::create(['user_id' => $otherTenant->user_id, 'room_id' => $otherRoom->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);

        return [$landlord, $tenant, $mine, $theirs];
    }

    public function test_landlord_sees_and_confirms_only_payments_of_their_own_contracts(): void
    {
        [$landlord, $tenant, $mine, $theirs] = $this->world();
        $payment = Payment::create(['user_id' => $tenant->user_id, 'tenancy_id' => $mine->tenant_id, 'amount' => 4200, 'date' => '2026-11-01', 'status' => 'Pending']);
        $foreign = Payment::create(['user_id' => $theirs->user_id, 'tenancy_id' => $theirs->tenant_id, 'amount' => 9900, 'date' => '2026-11-02', 'status' => 'Pending']);
        // An older payment without a contract link is never shown to a landlord.
        Payment::create(['user_id' => $tenant->user_id, 'amount' => 7777, 'date' => '2026-10-01', 'status' => 'Pending']);

        $this->actingAs($landlord)->get(route('landlord.finance'))->assertOk()
            ->assertSee('Tenant')->assertSee('My Room')->assertSee('₱4,200')
            ->assertDontSee('Stranger')->assertDontSee('Private Room')->assertDontSee('₱7,777');

        $this->post(route('landlord.payments.verify', $payment->payment_id))->assertRedirect(route('landlord.finance'));
        $this->assertSame('Verified', $payment->fresh()->status);
        $this->post(route('landlord.payments.verify', $foreign->payment_id))->assertSessionHas('msg', 'err:That payment was not found in your rooms.');
        $this->assertSame('Pending', $foreign->fresh()->status);

        $csv = $this->get(route('landlord.finance.export.csv'));
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $body = $csv->streamedContent();
        $this->assertStringContainsString('4200.00', $body);
        $this->assertStringNotContainsString('9900', $body);

        $this->get(route('landlord.finance.report'))->assertOk()->assertSee('Print or save as PDF')->assertSee('PHP 4,200.00')->assertDontSee('9,900');
    }

    public function test_tenant_payment_is_tied_to_the_running_contract(): void
    {
        [, $tenant, $mine] = $this->world();
        $this->actingAs($tenant)->post('/tenant/payments', ['amount' => '4000', 'date' => now()->toDateString()])->assertRedirect();
        $this->assertSame($mine->tenant_id, Payment::first()->tenancy_id);
    }

    public function test_transactions_are_owner_scoped_and_recorded_for_own_tenants_only(): void
    {
        [$landlord, $tenant, $mine, $theirs] = $this->world();
        $mineTxn = Transaction::create(['transaction_id' => '202611-RM01', 'tenancy_id' => $mine->tenant_id, 'user_id' => $tenant->user_id, 'type' => 'Rental Payment', 'amount' => 4000, 'date' => '2026-11-01', 'status' => 'Pending']);
        $foreign = Transaction::create(['transaction_id' => '202611-RM02', 'tenancy_id' => $theirs->tenant_id, 'user_id' => $theirs->user_id, 'type' => 'Deposit', 'amount' => 9000, 'date' => '2026-11-02', 'status' => 'Pending']);

        $this->actingAs($landlord)->get(route('landlord.transactions'))->assertOk()
            ->assertSee('202611-RM01')->assertDontSee('202611-RM02')->assertSee('Record a transaction');
        $this->post(route('landlord.transactions.paid', $mineTxn->transaction_id))->assertRedirect(route('landlord.transactions'));
        $this->assertSame('Completed', $mineTxn->fresh()->status);
        $this->post(route('landlord.transactions.paid', $foreign->transaction_id))->assertSessionHas('msg', 'err:That transaction was not found in your rooms.');

        $csv = $this->get(route('landlord.transactions.export.csv', ['type' => 'Rental Payment']))->streamedContent();
        $this->assertStringContainsString('202611-RM01', $csv);
        $this->assertStringNotContainsString('202611-RM02', $csv);

        $this->post(route('landlord.transactions.store'), ['tenancy_id' => $mine->tenant_id, 'type' => 'Deposit', 'amount' => '3500', 'date' => now()->toDateString(), 'status' => 'Pending'])
            ->assertRedirect(route('landlord.transactions'));
        $this->assertDatabaseHas('transactions', ['tenancy_id' => $mine->tenant_id, 'user_id' => $tenant->user_id, 'type' => 'Deposit', 'status' => 'Pending']);
        // Someone else's contract is refused.
        $this->post(route('landlord.transactions.store'), ['tenancy_id' => $theirs->tenant_id, 'type' => 'Deposit', 'amount' => '1', 'date' => now()->toDateString(), 'status' => 'Pending'])
            ->assertSessionHas('msg', 'err:Please choose a current tenant in one of your rooms.');
        $this->assertSame(0, Transaction::where('tenancy_id', $theirs->tenant_id)->where('amount', 1)->count());
    }

    public function test_tenants_and_guests_cannot_open_the_money_pages(): void
    {
        [, $tenant] = $this->world();
        $this->get(route('landlord.finance'))->assertRedirect(route('login'));
        $this->actingAs($tenant)->get(route('landlord.transactions'))->assertRedirect(route('login'));
        $this->actingAs($tenant)->get(route('landlord.finance.export.csv'))->assertRedirect(route('login'));
    }

    public function test_csv_cells_cannot_start_a_spreadsheet_formula(): void
    {
        [$landlord, $tenant, $mine] = $this->world();
        $tenant->forceFill(['name' => '=HYPERLINK("x")'])->save();
        Payment::create(['user_id' => $tenant->user_id, 'tenancy_id' => $mine->tenant_id, 'amount' => 100, 'date' => '2026-11-01', 'status' => 'Pending']);
        $csv = $this->actingAs($landlord)->get(route('landlord.finance.export.csv'))->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }
}
