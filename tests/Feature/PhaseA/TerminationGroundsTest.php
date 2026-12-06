<?php

namespace Tests\Feature\PhaseA;

use App\Support\BillReminders;
use App\Support\Terminations;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * A landlord ends a contract early only with the tenant's agreement or a ground the law allows (RA 9653 Sec. 9);
 * a tenant can always leave with the contract's notice (QA D2). The last day can't be before the start (QA D9).
 * The daily job (also POST /cron/bills) ends contracts whose day has come.
 */
class TerminationGroundsTest extends TestCase
{
    use RefreshDatabase, PhaseATestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 10:00:00');
        Notification::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function world(array $extra = []): array
    {
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara');
        $tenant = $this->person('t@gmail.com', 'tenant', 'Tina');
        $t = $this->stay($tenant, $this->roomOf($landlord, 'Room 1', 4000, 1), $extra);

        return [$landlord, $tenant, $t];
    }

    public function test_landlord_must_pick_a_ground_and_sees_the_list(): void
    {
        [$landlord, , $t] = $this->world();
        $url = route('contracts.termination.request', $t->tenant_id);

        $this->actingAs($landlord)->get(route('contracts.show', $t->tenant_id))->assertOk()
            ->assertSee('name="ground"', false)->assertSee('Rent is unpaid for 3 months')->assertSee('The tenant agrees to end it early');
        $this->post($url, ['last_day' => '2027-02-01', 'reason' => 'I just want it back.'])->assertSessionHasErrors(['ground' => 'Please choose why you want to end the contract.']);
        $this->post($url, ['last_day' => '2027-02-01', 'reason' => 'I just want it back.', 'ground' => 'i_feel_like_it'])->assertSessionHasErrors('ground');
        $this->assertNull($t->fresh()->termination_requested_at);

        $this->post($url, ['last_day' => '2027-02-01', 'reason' => 'Three months unpaid.', 'ground' => 'unpaid_rent'])->assertSessionHas('msg');
        $this->assertSame('unpaid_rent', $t->fresh()->termination_ground);
    }

    public function test_tenant_needs_no_ground(): void
    {
        [, $tenant, $t] = $this->world();
        $this->actingAs($tenant)->get(route('contracts.show', $t->tenant_id))->assertDontSee('name="ground"', false);
        $this->post(route('contracts.termination.request', $t->tenant_id), ['last_day' => '2027-01-10', 'reason' => 'Moving home.'])->assertSessionHas('msg');
        $this->assertNull($t->fresh()->termination_ground);
    }

    public function test_tenant_agrees_ground_never_ends_by_itself(): void
    {
        [$landlord, , $t] = $this->world();
        $this->actingAs($landlord)->post(route('contracts.termination.request', $t->tenant_id), ['last_day' => '2026-12-20', 'reason' => 'We talked about it.', 'ground' => 'tenant_agrees']);
        $t->refresh();
        $this->assertNull(Terminations::autoEndDate($t));

        Carbon::setTestNow('2027-03-01 09:00:00');
        BillReminders::run();
        $this->assertSame('Active', $t->fresh()->status);
    }

    public function test_owner_needs_the_room_needs_three_months_notice(): void
    {
        [$landlord, , $t] = $this->world();
        $url = route('contracts.termination.request', $t->tenant_id);
        $this->actingAs($landlord)->post($url, ['last_day' => '2027-01-31', 'reason' => 'My son moves in.', 'ground' => 'owner_needs'])
            ->assertSessionHas('msg', "err:When you need the room back, the tenant gets 3 months' written notice. Pick a last day on or after Mar 5, 2027.");
        $this->post($url, ['last_day' => '2027-03-05', 'reason' => 'My son moves in.', 'ground' => 'owner_needs'])->assertSessionHas('msg', 'Your request was sent. The other side was told and can confirm it.');
        $this->assertSame('2027-03-05', Terminations::autoEndDate($t->fresh())->toDateString());
    }

    public function test_last_day_cannot_be_before_the_contract_starts(): void
    {
        [, $tenant, $t] = $this->world(['start_date' => '2027-01-15', 'end_date' => '2027-12-31']);
        $this->actingAs($tenant)->get(route('contracts.show', $t->tenant_id))->assertSee('min="2027-01-15"', false);
        $this->post(route('contracts.termination.request', $t->tenant_id), ['last_day' => '2027-01-10', 'reason' => 'Changed my mind.'])
            ->assertSessionHas('msg', 'err:The last day cannot be before the contract starts (Jan 15, 2027).');
    }

    public function test_the_cron_address_ends_contracts_whose_notice_is_over(): void
    {
        [, $tenant, $t] = $this->world(['termination_notice_days' => 30]);
        $this->actingAs($tenant)->post(route('contracts.termination.request', $t->tenant_id), ['last_day' => '2026-12-10', 'reason' => 'Moving home.']);

        config(['bills.cron_token' => str_repeat('k', 32)]);
        Carbon::setTestNow('2027-01-04 09:00:00');   // Dec 5 + 30 days
        $this->withHeader('Authorization', 'Bearer ' . str_repeat('k', 32))->post(route('cron.bills'))
            ->assertOk()->assertJson(['status' => 'success', 'contracts_ended' => 1]);
        $this->assertSame(['Left', 'notice'], [$t->fresh()->status, $t->fresh()->terminated_by]);
    }
}
