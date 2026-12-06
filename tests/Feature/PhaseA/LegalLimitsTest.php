<?php

namespace Tests\Feature\PhaseA;

use App\Models\ContractTemplate;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * RA 9653 limits (advance at most 1 month, deposit at most 2 months, for rent of ₱10,000 or less) and the late
 * charge cap (10% of the rent), checked on the server with plain messages (QA D1). Numbers from config/rent_control.php.
 */
class LegalLimitsTest extends TestCase
{
    use RefreshDatabase, PhaseATestHelpers;

    private function form(array $over = []): array
    {
        return $over + ['repairs_policy' => 'landlord', 'terms' => 'Rent is due on the 5th.', 'house_rules' => 'Quiet after 10 PM.'];
    }

    public function test_contract_format_refuses_too_much_advance_deposit_and_late_charge(): void
    {
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara');
        $this->roomOf($landlord, 'Cheap Room', 5600);
        $this->actingAs($landlord)->get(route('landlord.contract'))->assertOk()
            ->assertSee('The law on advance and deposit.')->assertSee('This covers 1 of your 1 room.');

        $this->post(route('landlord.contract.save'), $this->form(['advance_months' => 2]))
            ->assertSessionHasErrors(['advance_months' => 'Choose 1 month or less. The law (RA 9653) allows at most 1 month of advance and 2 months of deposit for rent of ₱10,000 a month or less.']);
        $this->post(route('landlord.contract.save'), $this->form(['deposit_months' => 3]))->assertSessionHasErrors('deposit_months');
        $this->post(route('landlord.contract.save'), $this->form(['deposit' => 15000]))
            ->assertSessionHasErrors(['deposit' => 'For rent of ₱5,600, the deposit can be at most ₱11,200 (2 months). The law (RA 9653) allows at most 1 month of advance and 2 months of deposit for rent of ₱10,000 a month or less. (Your room "Cheap Room".)']);
        $this->post(route('landlord.contract.save'), $this->form(['late_fee_type' => 'percent', 'late_fee_value' => 15]))
            ->assertSessionHasErrors(['late_fee_value' => 'Choose 10% or less of the month\'s rent. A higher late charge is not allowed in RSYNC.']);
        $this->post(route('landlord.contract.save'), $this->form(['late_fee_type' => 'fixed', 'late_fee_value' => 600]))
            ->assertSessionHasErrors('late_fee_value');
        $this->assertSame(0, ContractTemplate::count());

        // The legal maximum is fine, and the error shows in red under the field on the page.
        $this->post(route('landlord.contract.save'), $this->form(['advance_months' => 1, 'deposit_months' => 2, 'late_fee_type' => 'percent', 'late_fee_value' => 10]))
            ->assertSessionHasNoErrors();
        $this->assertSame(1, ContractTemplate::count());
        $this->from(route('landlord.contract'))->post(route('landlord.contract.save'), $this->form(['advance_months' => 3]));
        $this->get(route('landlord.contract'))->assertSee('<p class="f-err">Choose 1 month or less.', false);
    }

    public function test_rooms_above_the_rent_control_limit_may_ask_for_more(): void
    {
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara');
        $this->roomOf($landlord, 'Big Room', 15000, 1);
        $this->actingAs($landlord)->post(route('landlord.contract.save'), $this->form(['advance_months' => 2, 'deposit_months' => 3]))
            ->assertSessionHasNoErrors();
    }

    public function test_editing_one_contract_is_checked_against_its_rent(): void
    {
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara');
        $tenant = $this->person('t@gmail.com');
        $t = $this->stay($tenant, $this->roomOf($landlord, 'Room A', 4000));

        $this->actingAs($landlord)->post(route('landlord.contracts.update', $t->tenant_id), $this->form(['monthly_rent' => 4000, 'end_date' => '2027-05-31', 'deposit' => 9000]))
            ->assertSessionHasErrors(['deposit' => 'For rent of ₱4,000, the deposit can be at most ₱8,000 (2 months). The law (RA 9653) allows at most 1 month of advance and 2 months of deposit for rent of ₱10,000 a month or less.']);
        $this->post(route('landlord.contracts.update', $t->tenant_id), $this->form(['monthly_rent' => 4000, 'end_date' => '2027-05-31', 'late_fee_type' => 'fixed', 'late_fee_value' => 401]))
            ->assertSessionHasErrors(['late_fee_value' => 'For rent of ₱4,000, the late charge can be at most ₱400 (10% of the rent).']);
        $this->assertNull($t->fresh()->deposit);
    }

    public function test_adding_a_tenant_is_refused_when_the_format_does_not_fit_the_room(): void
    {
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara');
        $room = $this->roomOf($landlord, 'Room A', 3000);
        $tenant = $this->person('t@gmail.com');
        ContractTemplate::create(['user_id' => $landlord->user_id, 'repairs_policy' => 'landlord', 'advance_months' => 3, 'terms' => [], 'house_rules' => []]);   // saved before the rule
        RoomApplication::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'status' => 'Verified', 'applied_at' => now()]);

        $this->actingAs($landlord)->post('/landlord/tenants/assign', ['room_id' => $room->room_id, 'user_id' => $tenant->user_id, 'start_date' => '2026-12-10', 'end_date' => '2027-06-10'])
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', fn ($m) => str_starts_with($m, "Your contract format does not fit this room's rent: Choose 1 month or less.") && str_ends_with($m, 'Change it on Contract format first.'));
        $this->assertSame(0, Tenancy::count());
    }
}
