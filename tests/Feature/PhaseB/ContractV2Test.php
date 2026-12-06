<?php

namespace Tests\Feature\PhaseB;

use App\Models\ContractTemplate;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Phase B (adviser option 2A): the contract page v2 and its acceptance with separate, unticked boxes. */
class ContractV2Test extends TestCase
{
    use RefreshDatabase;

    private function user(string $email, string $role = 'tenant', string $name = 'Kenneth Dela Cruz'): User
    {
        $u = User::create(['name' => $name, 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function contract(array $extra = []): array
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $me = $this->user('k@gmail.com');
        $room = Room::create(['owner_id' => $nora->user_id, 'room_name' => 'Lourdes Room 2B', 'price' => 5600, 'max_occupants' => 2, 'status' => 'Available', 'utilities' => ['water']]);
        $t = Tenancy::create(array_merge([
            'user_id' => $me->user_id, 'room_id' => $room->room_id, 'start_date' => '2027-01-05', 'end_date' => '2028-01-04', 'status' => 'Active',
            'monthly_rent' => 5600, 'repairs_policy' => 'landlord', 'deposit' => 11200, 'deposit_months' => 2, 'advance_months' => 1,
            'early_payment_days' => 5, 'grace_period_days' => 3, 'late_fee_type' => 'fixed', 'late_fee_value' => 150,
            'deposit_return_days' => 30, 'termination_notice_days' => 30, 'terms' => ['Pay on time.'], 'house_rules' => ['Quiet hours from 10 PM.'],
        ], $extra));

        return [$t, $me, $nora];
    }

    private const ALL = ['agree' => '1', 'rules' => '1', 'privacy' => '1'];

    public function test_the_contract_in_short_is_built_from_the_saved_values(): void
    {
        [$t, $me] = $this->contract();

        $this->actingAs($me)->get(route('contracts.show', $t->tenant_id))->assertOk()
            ->assertSee('The contract in short')
            ->assertSee('You rent <b>Lourdes Room 2B</b> from <b>January 5, 2027</b> to <b>January 4, 2028</b>.', false)
            ->assertSee('You pay <b>₱5,600 by the 5th</b> of each month.', false)
            ->assertSee('You may pay up to 5 days early.')
            ->assertSee('There is no charge for 3 days. After that, a one-time late charge of <b>₱150</b>.', false)
            ->assertSee('Before moving in you pay <b>₱16,800</b>', false)
            ->assertSee('within 30 days</b> after you move out', false)
            ->assertSee('Water is included in the rent.')
            ->assertSee("To leave early, give <b>30 days'</b> notice in RSYNC.", false)
            ->assertSeeInOrder(['1.', 'Who is in this agreement', '2.', 'What you are renting', '3.', 'How long', '4.', 'Rent and advance',
                '5.', 'Deposit and its return', '6.', 'Paying early, grace period and late charge', '7.', 'Utilities', '8.', 'Repairs and damage',
                '9.', 'House rules', '10.', 'Ending the contract', '11.', 'Privacy', '12.', 'Accepting the agreement'])
            ->assertSee('Nora will never')
            ->assertSee('Message Nora before you accept.')
            ->assertSee('Quiet hours from 10 PM.')
            ->assertSee('Pay on time.');
    }

    public function test_values_never_set_show_not_stated(): void
    {
        [$t, $me] = $this->contract(['deposit' => null, 'deposit_months' => null, 'advance_months' => null, 'grace_period_days' => null,
            'late_fee_type' => null, 'late_fee_value' => null, 'deposit_return_days' => null, 'early_payment_days' => null]);

        $this->actingAs($me)->get(route('contracts.show', $t->tenant_id))->assertOk()
            ->assertSee('Money before moving in: not stated.')
            ->assertSee('Grace period and late charge: not stated.')
            ->assertSee('When the deposit comes back: not stated.')
            ->assertSee('Not stated');
    }

    public function test_an_existing_contract_keeps_its_saved_terms_when_the_format_changes(): void
    {
        [$t, $me, $nora] = $this->contract();
        ContractTemplate::create(['user_id' => $nora->user_id, 'repairs_policy' => 'tenant', 'advance_months' => 0, 'deposit_months' => 1,
            'terms' => ['A brand new term.'], 'house_rules' => ['A brand new rule.']]);

        $this->actingAs($me)->get(route('contracts.show', $t->tenant_id))
            ->assertSee('Quiet hours from 10 PM.')->assertDontSee('A brand new rule.')->assertSee('Before moving in you pay <b>₱16,800</b>', false);
    }

    public function test_three_boxes_are_required_and_none_is_ticked_in_advance(): void
    {
        [$t, $me] = $this->contract();
        $html = $this->actingAs($me)->get(route('contracts.show', $t->tenant_id))->getContent();
        foreach (['agree', 'rules', 'privacy'] as $name) {
            $this->assertMatchesRegularExpression('/<input type="checkbox" name="' . $name . '" value="1" required\s*>/', $html);
        }
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="announcements" value="1"\s*>/', $html);
        $this->assertStringNotContainsString('checked', substr($html, strpos($html, 'cv-consent'), 1500));

        foreach (['agree', 'rules', 'privacy'] as $missing) {
            $this->actingAs($me)->post(route('contracts.accept', $t->tenant_id), array_diff_key(self::ALL, [$missing => 1]))->assertSessionHasErrors($missing);
            $this->assertFalse($t->fresh()->isAccepted());
        }
    }

    public function test_acceptance_saves_each_box_with_its_time_the_browser_and_a_code_of_the_version(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-06 14:12', 'Asia/Manila'));
        [$t, $me] = $this->contract();

        $this->actingAs($me)->withHeader('User-Agent', 'TestBrowser/1.0')
            ->post(route('contracts.accept', $t->tenant_id), self::ALL)->assertSessionHas('msg', 'Thank you. You accepted this contract.');
        $t->refresh();
        $this->assertNotNull($t->accepted_at);
        $this->assertNotNull($t->accepted_rules_at);
        $this->assertNotNull($t->consent_data_at);
        $this->assertNull($t->consent_announcements_at);   // optional, not ticked
        $this->assertSame('TestBrowser/1.0', $t->accepted_user_agent);
        $this->assertSame($t->agreementHash(), $t->accepted_hash);
        $this->assertSame(64, strlen($t->accepted_hash));

        $this->actingAs($me)->get(route('contracts.show', $t->tenant_id))->assertSee(substr($t->accepted_hash, 0, 16))->assertDontSee('name="agree"', false);
    }

    public function test_optional_announcements_box_is_saved_when_ticked(): void
    {
        [$t, $me] = $this->contract();
        $this->actingAs($me)->post(route('contracts.accept', $t->tenant_id), self::ALL + ['announcements' => '1']);
        $this->assertNotNull($t->fresh()->consent_announcements_at);
    }

    public function test_a_changed_contract_clears_every_box_and_needs_a_new_acceptance(): void
    {
        [$t, $me, $nora] = $this->contract();
        $this->actingAs($me)->post(route('contracts.accept', $t->tenant_id), self::ALL + ['announcements' => '1']);
        $old = $t->fresh()->accepted_hash;

        $this->actingAs($nora)->post(route('landlord.contracts.update', $t->tenant_id), [
            'monthly_rent' => '5700', 'end_date' => '2028-01-04', 'repairs_policy' => 'landlord', 'advance_months' => '1', 'deposit_months' => '2',
            'early_payment_days' => '5', 'grace_period_days' => '3', 'late_fee_type' => 'fixed', 'late_fee_value' => '150',
            'deposit_return_days' => '30', 'termination_notice_days' => '30', 'terms' => 'Pay on time.', 'house_rules' => 'Quiet hours from 10 PM.',
        ])->assertRedirect(route('landlord.tenants'));
        $t->refresh();
        foreach (Tenancy::ACCEPTANCE_COLUMNS as $col) {
            $this->assertNull($t->{$col}, $col . ' should be cleared');
        }
        $this->assertNotSame($old, $t->agreementHash());
    }

    public function test_the_page_uses_the_shared_top_bar_and_prints_without_inline_script(): void
    {
        [$t, $me, $nora] = $this->contract();
        foreach ([$me, $nora] as $who) {
            $this->actingAs($who)->get(route('contracts.show', $t->tenant_id))->assertOk()
                ->assertSee('data-public-nav', false)
                ->assertSee('Print or save as PDF')->assertSee('data-print', false)
                ->assertDontSee('onclick=', false)->assertDontSee('Back to Dashboard');
        }
    }

    public function test_admins_and_other_tenants_cannot_open_or_accept(): void
    {
        [$t] = $this->contract();
        $other = $this->user('o@gmail.com');
        $admin = $this->user('a@gmail.com', 'admin', 'Ana Admin');
        $this->actingAs($other)->get(route('contracts.show', $t->tenant_id))->assertForbidden();
        $this->actingAs($other)->post(route('contracts.accept', $t->tenant_id), self::ALL)->assertForbidden();
        $this->actingAs($admin)->get(route('contracts.show', $t->tenant_id))->assertForbidden();
        $this->assertFalse($t->fresh()->isAccepted());
    }
}
