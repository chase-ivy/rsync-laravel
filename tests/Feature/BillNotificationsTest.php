<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\BillNotice;
use App\Support\BillReminders;
use App\Support\Notices;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Bill notifications: rent bills made from the contract, reminders a week / a day before / on the day / when late,
 * the landlord's digest, "bill sent", "I've paid" and "confirmed paid".
 * Today in these tests is Wed Dec 2, 2026; the contract's rent day is the 9th of each month (a week away).
 */
class BillNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $landlord;

    private User $tenant;

    private Room $room;

    private Tenancy $contract;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(10, 0));
        $this->landlord = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $this->tenant = $this->user('ana@gmail.com', 'tenant', 'Ana Cruz');
        $this->room = Room::create(['owner_id' => $this->landlord->user_id, 'room_name' => 'Room 7', 'price' => 4000, 'max_occupants' => 2, 'status' => 'Available']);
        $this->contract = $this->rent($this->tenant, $this->room);
    }

    private function user(string $email, string $role, string $name): User
    {
        $u = User::create(['name' => $name, 'age' => 25, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function rent(User $tenant, Room $room, array $extra = []): Tenancy
    {
        return Tenancy::create($extra + ['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-10-09', 'end_date' => '2027-06-09', 'status' => 'Active']);
    }

    /** A bill added by hand, due $days days from today. */
    private function bill(int $days, array $extra = []): Bill
    {
        return Bill::create($extra + ['tenancy_id' => $this->contract->tenant_id, 'type' => 'water', 'amount' => 350, 'due_date' => now()->addDays($days)->toDateString(), 'status' => 'unpaid']);
    }

    /** The kinds of BillNotice this person got so far, in order (each one counted once, not once per channel). */
    private function kinds(User $u): array
    {
        return Notification::sent($u, BillNotice::class)->map(fn (BillNotice $n) => $n->kind)->unique()->values()->all();
    }

    // ───────────── Rent bills and the reminder steps ─────────────

    public function test_a_week_before_rent_is_due_the_tenant_and_the_landlord_are_told(): void
    {
        Notification::fake();

        $this->artisan('bills:remind')->assertSuccessful();

        $bill = Bill::sole();
        $this->assertSame('rent', $bill->type);
        $this->assertSame(4000.0, (float) $bill->amount);
        $this->assertSame('2026-12-09', $bill->due_date->toDateString());

        // Tenant: a dashboard notice and an email.
        $up = fn (BillNotice $n, array $ch) => $n->kind === BillNotice::UPCOMING && $n->daysLeft === 7 && $n->roomName === 'Room 7';
        Notification::assertSentTo($this->tenant, BillNotice::class, fn (BillNotice $n, array $ch) => $up($n, $ch) && $ch === ['database']);
        Notification::assertSentTo($this->tenant, BillNotice::class, fn (BillNotice $n, array $ch) => $up($n, $ch) && $ch === ['mail']);
        // Landlord: one digest, not one notice per bill.
        Notification::assertSentTo($this->landlord, BillNotice::class, fn (BillNotice $n, array $ch) => $n->kind === BillNotice::DIGEST_UPCOMING
            && $n->count === 1 && $n->amount === 4000.0 && $n->windowDays === 7 && $ch === ['database']);
    }

    public function test_nothing_is_sent_more_than_once_and_nothing_too_early(): void
    {
        Notification::fake();
        $this->travelTo(now()->setDate(2026, 12, 1));   // 8 days before: too early

        BillReminders::run();
        $this->assertSame(0, Bill::count());
        Notification::assertNothingSent();

        $this->travelTo(now()->setDate(2026, 12, 2));
        BillReminders::run();
        BillReminders::run();   // a second run the same day
        Notification::assertSentToTimes($this->tenant, BillNotice::class, 2);       // dashboard + email, once
        Notification::assertSentToTimes($this->landlord, BillNotice::class, 2);     // the digest: dashboard + email, once
        $this->assertSame(1, Bill::count());
    }

    public function test_the_reminders_follow_the_due_date(): void
    {
        Notification::fake();

        BillReminders::run();                                       // Dec 2: a week before
        $this->travelTo(now()->setDate(2026, 12, 5));
        BillReminders::run();                                       // Dec 5: nothing new (4 days left)
        $this->assertSame([BillNotice::UPCOMING], $this->kinds($this->tenant));

        $this->travelTo(now()->setDate(2026, 12, 8));
        BillReminders::run();                                       // Dec 8: the day before
        $this->travelTo(now()->setDate(2026, 12, 9));
        BillReminders::run();                                       // Dec 9: due today
        $this->travelTo(now()->setDate(2026, 12, 11));
        BillReminders::run();                                       // Dec 11: overdue
        BillReminders::run();

        $this->assertSame([BillNotice::UPCOMING, BillNotice::DUE_TODAY, BillNotice::OVERDUE], $this->kinds($this->tenant));
        $days = Notification::sent($this->tenant, BillNotice::class)->filter(fn ($n) => $n->kind === BillNotice::UPCOMING)->pluck('daysLeft')->unique()->values()->all();
        $this->assertSame([7, 1], $days);
        // The landlord hears about it when it comes into view and when it is overdue, not on every step.
        $this->assertSame([BillNotice::DIGEST_UPCOMING, BillNotice::DIGEST_OVERDUE], $this->kinds($this->landlord));
        $this->assertSame(['lead_7', 'lead_1', 'due', 'overdue'], Bill::sole()->reminders_sent);
    }

    public function test_next_months_rent_bill_is_made_a_week_ahead(): void
    {
        Notification::fake();
        BillReminders::run();                                   // Dec 2: December's rent bill (due the 9th)
        $this->travelTo(now()->setDate(2026, 12, 11));
        BillReminders::run();
        $this->assertSame(1, Bill::count());                    // January's is not made yet (29 days away)

        $this->travelTo(now()->setDate(2027, 1, 2));
        BillReminders::run();
        $this->assertSame(['2026-12-09', '2027-01-09'], Bill::orderBy('due_date')->get()->map(fn ($b) => $b->due_date->toDateString())->all());
    }

    public function test_a_bill_added_late_gets_one_reminder_for_the_step_it_is_in(): void
    {
        Notification::fake();
        $bill = $this->bill(3);                  // 3 days left: already inside "a week before"

        BillReminders::run();
        BillReminders::run();
        $this->assertSame(['lead_7'], $bill->fresh()->reminders_sent);
        Notification::assertSentTo($this->tenant, BillNotice::class, fn (BillNotice $n) => $n->billTitle === 'Water' && $n->daysLeft === 3);

        $this->travelTo(now()->addDays(2));      // 1 day left
        BillReminders::run();
        $this->assertSame(['lead_7', 'lead_1'], $bill->fresh()->reminders_sent);
    }

    public function test_paid_reported_and_ended_contracts_get_no_reminders(): void
    {
        Notification::fake();
        $this->bill(2, ['status' => 'paid']);
        $this->bill(2, ['status' => 'reported']);
        $ended = $this->user('left@gmail.com', 'tenant', 'Ben Left');
        $gone = $this->rent($ended, $this->room, ['status' => 'Left']);
        Bill::create(['tenancy_id' => $gone->tenant_id, 'type' => 'water', 'amount' => 100, 'due_date' => now()->addDays(2)->toDateString(), 'status' => 'unpaid']);
        $this->contract->update(['status' => 'Left']);   // and the main contract ended too: no rent bill either

        BillReminders::run();

        Notification::assertNothingSent();
        $this->assertSame(0, Bill::where('type', 'rent')->count());
    }

    // ───────────── The landlord sends a bill ─────────────

    private function send(array $over = [])
    {
        return $this->actingAs($this->landlord)->post(route('landlord.bills.store'), $over + [
            'tenancy_id' => $this->contract->tenant_id, 'type' => 'electricity', 'label' => '', 'amount' => '1250.50', 'due_date' => now()->addDays(20)->toDateString(),
        ]);
    }

    public function test_sending_a_bill_notifies_the_tenant_at_once(): void
    {
        Notification::fake();

        $this->send()->assertRedirect(route('landlord.bills'));

        $bill = Bill::sole();
        $this->assertSame('electricity', $bill->type);
        $this->assertSame('1250.50', (string) $bill->amount);
        $this->assertSame('unpaid', $bill->status);
        Notification::assertSentTo($this->tenant, BillNotice::class, fn (BillNotice $n, array $ch) => $n->kind === BillNotice::NEW
            && $n->fromName === 'Nora Fernandez' && $n->billTitle === 'Electricity' && $ch === ['database']);
        Notification::assertNotSentTo($this->landlord, BillNotice::class);
        $this->assertNull($bill->reminders_sent);   // due in 20 days: the reminders come later
    }

    public function test_a_bill_due_within_the_week_does_not_get_a_second_notice_the_next_morning(): void
    {
        Notification::fake();
        $this->send(['due_date' => now()->addDays(4)->toDateString()]);
        $electricity = Bill::sole();
        $this->assertSame(['lead_7'], $electricity->reminders_sent);   // "bill sent" counted as the current reminder

        BillReminders::run();   // the next morning's job: reminds about the rent bill only

        $this->assertSame(['lead_7'], $electricity->fresh()->reminders_sent);
        $reminded = Notification::sent($this->tenant, BillNotice::class)->filter(fn (BillNotice $n) => $n->kind === BillNotice::UPCOMING)->pluck('billTitle')->unique()->values()->all();
        $this->assertSame(['Rent'], $reminded);
    }

    public function test_sending_a_bill_is_checked(): void
    {
        Notification::fake();
        $other = $this->user('mar@gmail.com', 'landlord', 'Mar Other');
        $theirRoom = Room::create(['owner_id' => $other->user_id, 'room_name' => 'Theirs', 'price' => 3000, 'max_occupants' => 1, 'status' => 'Available']);
        $theirContract = $this->rent($this->user('kim@gmail.com', 'tenant', 'Kim'), $theirRoom);

        $this->send(['tenancy_id' => $theirContract->tenant_id])->assertSessionHas('msg', 'err:Please pick one of your current tenants.');
        $this->send(['due_date' => now()->subDay()->toDateString()])->assertSessionHas('msg', 'err:The due date cannot be in the past.');
        $this->send(['type' => 'other', 'label' => ''])->assertSessionHas('msg', 'err:Please say what the bill is for.');
        $this->send(['type' => 'rent'])->assertSessionHas('msg', 'err:The selected type is invalid.');   // rent bills are made from the contract
        $this->send(['amount' => '0'])->assertSessionHas('msg');

        $this->assertSame(0, Bill::count());
        Notification::assertNothingSent();
    }

    public function test_other_bill_uses_the_landlords_words(): void
    {
        Notification::fake();
        $this->send(['type' => 'other', 'label' => 'Parking slot']);

        $this->assertSame('Parking slot', Bill::sole()->title());
        Notification::assertSentTo($this->tenant, BillNotice::class, fn (BillNotice $n) => $n->billTitle === 'Parking slot');
    }

    // ───────────── Paid ─────────────

    public function test_tenant_says_paid_the_landlord_is_told_and_confirms(): void
    {
        Notification::fake();
        $bill = $this->bill(5);

        $this->actingAs($this->tenant)->post(route('tenant.bills.paid', $bill->bill_id))->assertRedirect();
        $this->assertSame('reported', $bill->fresh()->status);
        Notification::assertSentTo($this->landlord, BillNotice::class, fn (BillNotice $n, array $ch) => $n->kind === BillNotice::REPORTED
            && $n->fromName === 'Ana Cruz' && $n->billTitle === 'Water' && $ch === ['database']);

        // Saying it twice does nothing more.
        $told = Notification::sent($this->landlord, BillNotice::class)->count();
        $this->actingAs($this->tenant)->post(route('tenant.bills.paid', $bill->bill_id))->assertSessionHas('msg');
        $this->assertSame($told, Notification::sent($this->landlord, BillNotice::class)->count());

        // A reported bill gets no reminders.
        BillReminders::run();
        $this->assertNull($bill->fresh()->reminders_sent);

        // The landlord confirms: the tenant is told.
        $this->actingAs($this->landlord)->post(route('landlord.bills.paid', $bill->bill_id))->assertRedirect(route('landlord.bills'));
        $paid = $bill->fresh();
        $this->assertSame('paid', $paid->status);
        $this->assertNotNull($paid->paid_at);
        Notification::assertSentTo($this->tenant, BillNotice::class, fn (BillNotice $n, array $ch) => $n->kind === BillNotice::PAID && $n->fromName === 'Nora Fernandez' && $ch === ['database']);
    }

    public function test_landlord_can_mark_a_bill_paid_without_the_tenant_saying_so(): void
    {
        Notification::fake();
        $bill = $this->bill(5);

        $this->actingAs($this->landlord)->post(route('landlord.bills.paid', $bill->bill_id));
        $this->assertSame('paid', $bill->fresh()->status);
        Notification::assertSentTo($this->tenant, BillNotice::class, fn (BillNotice $n) => $n->kind === BillNotice::PAID);

        $told = Notification::sent($this->tenant, BillNotice::class)->count();
        $this->actingAs($this->landlord)->post(route('landlord.bills.paid', $bill->bill_id))->assertSessionHas('msg', 'err:That bill is already marked as paid.');
        $this->assertSame($told, Notification::sent($this->tenant, BillNotice::class)->count());
    }

    public function test_people_can_only_touch_their_own_bills(): void
    {
        Notification::fake();
        $bill = $this->bill(5);
        $strangerTenant = $this->user('kim@gmail.com', 'tenant', 'Kim');
        $strangerLandlord = $this->user('mar@gmail.com', 'landlord', 'Mar Other');

        $this->actingAs($strangerTenant)->post(route('tenant.bills.paid', $bill->bill_id))->assertSessionHas('msg', 'err:Bill not found.');
        $this->actingAs($strangerLandlord)->post(route('landlord.bills.paid', $bill->bill_id))->assertSessionHas('msg', 'err:Bill not found.');
        $this->actingAs($strangerLandlord)->post(route('landlord.bills.delete', $bill->bill_id))->assertSessionHas('msg', 'err:Bill not found.');
        $this->actingAs($this->landlord)->post(route('tenant.bills.paid', $bill->bill_id))->assertRedirect(route('login'));   // landlords are not tenants

        $this->assertSame('unpaid', $bill->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_a_mistaken_bill_can_be_removed_but_rent_and_paid_bills_stay(): void
    {
        Notification::fake();
        $mistake = $this->bill(5);
        $paid = $this->bill(5, ['status' => 'paid']);
        $rent = $this->bill(5, ['type' => 'rent']);

        $this->actingAs($this->landlord)->post(route('landlord.bills.delete', $mistake->bill_id))->assertSessionHas('msg', 'Bill removed.');
        $this->actingAs($this->landlord)->post(route('landlord.bills.delete', $paid->bill_id))->assertSessionHas('msg', 'err:A paid bill stays on record.');
        $this->actingAs($this->landlord)->post(route('landlord.bills.delete', $rent->bill_id))->assertSessionHas('msg');

        $this->assertSame([$paid->bill_id, $rent->bill_id], Bill::orderBy('bill_id')->pluck('bill_id')->all());
    }

    // ───────────── Pages, email, bell ─────────────

    public function test_the_pages_show_the_bills(): void
    {
        $water = $this->bill(5, ['label' => 'November water']);
        $this->bill(-2, ['type' => 'electricity', 'amount' => 900]);
        $reported = $this->bill(6, ['type' => 'internet', 'status' => 'reported', 'reported_at' => now()]);

        $this->actingAs($this->landlord)->get(route('landlord.bills'))->assertOk()
            ->assertSeeInOrder(['Tenant says paid: please confirm', 'Internet', 'Overdue', 'Electricity', 'Overdue by 2 days', 'Coming up', 'November water', 'Due in 5 days'])
            ->assertSee('Confirm paid')
            ->assertSee('Room 7 · Ana Cruz', false);

        $this->actingAs($this->tenant)->get(route('tenant.dashboard'))->assertOk()
            ->assertSee('November water')->assertSee('Due in 5 days')->assertSee('Overdue by 2 days')->assertSee('Waiting for your landlord to confirm')
            ->assertSee(route('tenant.bills.paid', $water->bill_id), false)->assertDontSee(route('tenant.bills.paid', $reported->bill_id), false);

        // The landlord's page shows nothing of other landlords' tenants.
        $other = $this->user('mar@gmail.com', 'landlord', 'Mar Other');
        $this->actingAs($other)->get(route('landlord.bills'))->assertOk()->assertDontSee('November water')->assertSee('No bills yet');
    }

    public function test_the_landlord_menu_has_a_bills_link(): void
    {
        $this->actingAs($this->landlord)->get(route('landlord.bills'))->assertSee('href="' . route('landlord.bills') . '"', false);
    }

    public function test_email_words_and_safe_links(): void
    {
        $bill = $this->bill(7, ['type' => 'other', 'label' => '[Pay here](https://evil.example)']);
        $mail = BillNotice::forBill($bill, BillNotice::UPCOMING, 'tenant', 7)->toMail($this->tenant);

        $this->assertStringContainsString('is due in 7 days', $mail->subject);
        $this->assertSame(route('tenant.dashboard') . '#payments', $mail->actionUrl);
        $this->assertSame('View my bills', $mail->actionText);
        $text = implode(' ', $mail->introLines);
        $this->assertStringContainsString('₱350.00', $text);
        $this->assertStringContainsString('Room 7', $text);
        $this->assertStringNotContainsString('[Pay here](https', $text);   // typed-in text can't become a link

        $landlordMail = BillNotice::digest(BillNotice::DIGEST_UPCOMING, 3, 9350.0, 7)->toMail($this->landlord);
        $this->assertSame('3 bills coming due', $landlordMail->subject);
        $this->assertStringContainsString('₱9,350.00', implode(' ', $landlordMail->introLines));
        $this->assertSame(route('landlord.bills'), $landlordMail->actionUrl);
    }

    public function test_the_bell_shows_bill_notices(): void
    {
        $bill = $this->bill(5);
        $this->tenant->notifyNow(BillNotice::forBill($bill, BillNotice::NEW, 'tenant'), ['database']);
        $n = $this->tenant->notifications()->first();

        $this->assertSame('bx-receipt', Notices::icon($n->type, (string) $n->data['kind']));
        $this->assertSame(route('tenant.dashboard') . '#payments', $n->data['url']);
        $this->actingAs($this->tenant)->get(route('notices.index'))->assertOk()->assertJsonPath('items.0.icon', 'bx-receipt');
    }

    public function test_reminder_steps(): void
    {
        $this->assertNull(Bill::stageFor(8, [7, 1]));
        $this->assertSame('lead_7', Bill::stageFor(7, [7, 1]));
        $this->assertSame('lead_7', Bill::stageFor(3, [7, 1]));
        $this->assertSame('lead_1', Bill::stageFor(1, [7, 1]));
        $this->assertSame('due', Bill::stageFor(0, [7, 1]));
        $this->assertSame('overdue', Bill::stageFor(-1, [7, 1]));
        $this->assertSame('lead_14', Bill::stageFor(10, [14, 7, 1]));   // "14,7,1" = two weeks' notice
    }
}
