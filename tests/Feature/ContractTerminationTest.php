<?php

namespace Tests\Feature;

use App\Models\ApplicationMessage;
use App\Models\Bill;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\TerminationNotice;
use App\Support\BillReminders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Ending a contract early (repair-reports/contracts mutual confirmation + the notice period of feature/lease-admin-update).
 * Either side asks; the other confirms (ends on the asked day) or it ends after the notice period.
 */
class ContractTerminationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $email, string $role, string $name): User
    {
        $u = User::create(['name' => $name, 'age' => 25, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    /** @return array{0: User, 1: User, 2: Tenancy, 3: Room} */
    private function contract(array $extra = []): array
    {
        $landlord = $this->user('l@gmail.com', 'landlord', 'Lara Landlord');
        $tenant = $this->user('t@gmail.com', 'tenant', 'Tina Tenant');
        $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => 'Room 201', 'price' => 4000, 'status' => 'Occupied', 'max_occupants' => 1, 'current_occupants' => 1]);
        $t = Tenancy::create($extra + ['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'status' => 'Active', 'monthly_rent' => 4000, 'accepted_at' => now()]);

        return [$landlord, $tenant, $t, $room];
    }

    public function test_tenant_asks_landlord_confirms_and_the_contract_ends_on_the_asked_day(): void
    {
        [$landlord, $tenant, $t, $room] = $this->contract();
        $url = route('contracts.termination.request', $t->tenant_id);

        $this->actingAs($tenant)->get(route('contracts.show', $t->tenant_id))->assertOk()->assertSee('Ask to end the contract');
        $this->post($url, ['last_day' => '2027-01-15', 'reason' => 'I got a job in Manila.'])->assertRedirect(route('contracts.show', $t->tenant_id) . '#ending');
        $t->refresh();
        $this->assertSame('tenant', $t->termination_requested_by);
        $this->assertNotNull($t->tenant_termination_confirmed_at);
        $this->assertSame('Active', $t->status);
        $this->assertSame(TerminationNotice::class, $landlord->notifications()->first()->type);

        // Asking twice is refused.
        $this->post($url, ['last_day' => '2027-01-20', 'reason' => 'Changed my mind on dates'])->assertSessionHas('msg', fn ($m) => str_starts_with($m, 'err:There is already a request'));
        // The tenant cannot confirm their own request.
        $this->post(route('contracts.termination.confirm', $t->tenant_id), ['agree' => 1])->assertSessionHas('msg', 'err:You asked for this. The other side needs to confirm.');

        // The landlord sees it, then confirms: the end date moves to the asked day; still Active until then.
        $this->actingAs($landlord)->get(route('contracts.show', $t->tenant_id))->assertSee('Tina Tenant asked to end the contract')->assertSee('Confirm the end date');
        $this->get(route('landlord.tenants'))->assertSee('Asked to end on Jan 15: confirm');
        $this->post(route('contracts.termination.confirm', $t->tenant_id), ['agree' => 1])->assertSessionHas('msg', 'Confirmed. The contract ends on Jan 15, 2027.');
        $t->refresh();
        $this->assertSame('2027-01-15', $t->end_date->toDateString());
        $this->assertSame('Active', $t->status);

        // A rent bill made for after the last day (e.g. earlier) is removed when it ends; a paid one stays.
        $late = Bill::create(['tenancy_id' => $t->tenant_id, 'type' => 'rent', 'amount' => 4000, 'due_date' => '2027-02-01', 'status' => Bill::UNPAID]);
        $paid = Bill::create(['tenancy_id' => $t->tenant_id, 'type' => 'rent', 'amount' => 4000, 'due_date' => '2027-01-01', 'status' => Bill::PAID]);

        // The day comes: the daily job ends it.
        Carbon::setTestNow('2027-01-15 09:00:00');
        $stats = BillReminders::run();
        $this->assertSame(1, $stats['contracts_ended']);
        $t->refresh();
        $this->assertSame(['Left', 'both', '2027-01-15'], [$t->status, $t->terminated_by, $t->end_date->toDateString()]);
        $this->assertSame('Available', $room->fresh()->status);
        $this->assertNull(Bill::find($late->bill_id));
        $this->assertNotNull(Bill::find($paid->bill_id));
        $this->assertSame(1, $tenant->notifications()->get()->where('data.kind', TerminationNotice::ENDED)->count());
        $this->assertSame(1, $landlord->notifications()->get()->where('data.kind', TerminationNotice::ENDED)->count());
        $this->actingAs($tenant)->get(route('contracts.show', $t->tenant_id))->assertSee('This contract ended early on')->assertSee('because both sides agreed');
    }

    public function test_without_a_confirmation_it_ends_after_the_notice_period(): void
    {
        [$landlord, $tenant, $t] = $this->contract(['termination_notice_days' => 60]);
        // The landlord asks for a day sooner than the 60-day notice.
        $this->actingAs($landlord)->post(route('contracts.termination.request', $t->tenant_id), ['last_day' => '2026-12-20', 'reason' => 'Rent for Sept, Oct and Nov is unpaid.', 'ground' => 'unpaid_rent'])->assertSessionHas('msg');
        $t->refresh();
        $this->assertSame('2027-02-03', \App\Support\Terminations::autoEndDate($t)->toDateString());   // Dec 5 + 60 days

        // The tenant sees it on "Needs your attention".
        $this->actingAs($tenant)->get(route('tenant.dashboard'))->assertOk()->assertSee('Lara asked to end the contract');

        Carbon::setTestNow('2026-12-21 09:00:00');
        BillReminders::run();
        $this->assertSame('Active', $t->fresh()->status);   // the notice period is not over

        Carbon::setTestNow('2027-02-03 09:00:00');
        $this->actingAs($tenant)->get(route('contracts.show', $t->tenant_id))->assertOk()->assertSee('after the notice period');   // opening the page settles it too
        $t->refresh();
        $this->assertSame(['Left', 'notice', '2027-02-03'], [$t->status, $t->terminated_by, $t->end_date->toDateString()]);
    }

    public function test_the_requester_can_withdraw_before_a_confirmation(): void
    {
        [$landlord, $tenant, $t] = $this->contract();
        $this->actingAs($tenant)->post(route('contracts.termination.request', $t->tenant_id), ['last_day' => '2027-01-10', 'reason' => 'Moving out early.']);
        $this->actingAs($landlord)->post(route('contracts.termination.withdraw', $t->tenant_id))->assertSessionHas('msg', 'err:Only the person who asked can withdraw the request.');
        $this->actingAs($tenant)->post(route('contracts.termination.withdraw', $t->tenant_id))->assertSessionHas('msg', 'Your request was withdrawn. The contract continues.');
        $t->refresh();
        $this->assertNull($t->termination_requested_at);
        $this->assertSame('2027-05-31', $t->end_date->toDateString());
        $this->assertSame(1, $landlord->notifications()->get()->where('data.kind', TerminationNotice::WITHDRAWN)->count());
    }

    public function test_confirming_a_day_that_has_come_ends_it_at_once_and_the_chat_becomes_read_only(): void
    {
        [$landlord, $tenant, $t, $room] = $this->contract();
        $this->actingAs($landlord)->post(route('contracts.termination.request', $t->tenant_id), ['last_day' => '2026-12-05', 'reason' => 'Agreed in person today.', 'ground' => 'tenant_agrees']);
        $this->actingAs($tenant)->post(route('contracts.termination.confirm', $t->tenant_id), ['agree' => 1])->assertSessionHas('msg', 'Confirmed. The contract has ended.');
        $this->assertSame('Left', $t->fresh()->status);
        $this->assertSame('Available', $room->fresh()->status);
        // Messages about this contract can be read but not sent any more.
        $this->actingAs($tenant)->postJson(route('messages.tenancy.store', $t->tenant_id), ['body' => 'Hello?'])->assertStatus(409);   // MessageThread: closed thread
        $this->assertSame(0, ApplicationMessage::count());
    }

    public function test_checks_and_authorization(): void
    {
        [$landlord, $tenant, $t] = $this->contract();
        $url = route('contracts.termination.request', $t->tenant_id);
        $this->actingAs($tenant)->post($url, ['last_day' => '2026-12-01', 'reason' => 'In the past day'])->assertSessionHas('msg', 'err:The last day cannot be in the past.');
        $this->post($url, ['last_day' => '2027-06-30', 'reason' => 'After the end date'])->assertSessionHas('msg', fn ($m) => str_contains($m, 'already ends on May 31, 2027'));
        $this->post($url, ['last_day' => '2027-01-10', 'reason' => 'short'])->assertSessionHasErrors('reason');
        $this->assertNull($t->fresh()->termination_requested_at);

        // Another landlord, another tenant and an admin cannot ask, confirm or withdraw.
        foreach ([$this->user('o@gmail.com', 'landlord', 'Other'), $this->user('x@gmail.com', 'tenant', 'Xavier'), $this->user('a@gmail.com', 'admin', 'Admin')] as $stranger) {
            $this->actingAs($stranger)->post($url, ['last_day' => '2027-01-10', 'reason' => 'Not my contract at all'])->assertForbidden();
            $this->post(route('contracts.termination.confirm', $t->tenant_id), ['agree' => 1])->assertForbidden();
            $this->post(route('contracts.termination.withdraw', $t->tenant_id))->assertForbidden();
        }
        auth()->logout();
        $this->post($url, ['last_day' => '2027-01-10', 'reason' => 'Guest trying this'])->assertRedirect(route('login'));
        $this->assertNull($t->fresh()->termination_requested_at);
    }
}
