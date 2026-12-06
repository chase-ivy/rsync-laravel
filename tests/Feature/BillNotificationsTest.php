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
 * (From the billsNotification branch by R3im0n, adapted to the current pages: tenants see bills on Payments.)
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
        $this->send(['type' => 'rent'])->assertSessionHas('msg', 'err:Please choose what the bill is for.');   // rent bills are made from the contract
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
            ->assertSeeInOrder(['Tenant says paid', 'Internet', 'Late', 'Electricity', '2 days late', 'Coming up', 'November water', 'Due in 5 days'])
            ->assertSee('Confirm paid')
            ->assertSee('<b>Ana Cruz</b> · Room 7', false);

        $this->actingAs($this->tenant)->get(route('tenant.payments'))->assertOk()
            ->assertSee('November water')->assertSee('Due in 5 days')->assertSee('2 days late')->assertSee('Waiting for Nora')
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
        $this->assertSame(route('tenant.payments') . '#bill-' . $bill->bill_id, $mail->actionUrl);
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
        $this->assertSame(route('tenant.payments') . '#bill-' . $bill->bill_id, $n->data['url']);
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

    // ───────────── Fitted into the current pages (merge) ─────────────

    public function test_bills_tab_in_the_landlord_top_bar_only(): void
    {
        $this->actingAs($this->landlord)->get(route('landlord.bills'))->assertOk()
            ->assertSee('href="' . route('landlord.bills') . '" aria-current="page"><i class="bx bx-receipt" aria-hidden="true"></i>Bills', false);
        $this->actingAs($this->landlord)->get(route('landlord.dashboard'))->assertSee('href="' . route('landlord.bills') . '"', false);
        $this->actingAs($this->tenant)->get(route('tenant.dashboard'))->assertDontSee('href="' . route('landlord.bills') . '"', false);
        $this->actingAs($this->tenant)->get(route('landlord.bills'))->assertRedirect();
    }

    public function test_my_room_lists_a_bill_due_soon_once(): void
    {
        $water = $this->bill(2, ['label' => 'November water']);
        $this->bill(12, ['type' => 'internet']);   // too far away for the list

        $this->actingAs($this->tenant)->get(route('tenant.dashboard'))->assertOk()
            ->assertSee('Bill due: November water')
            ->assertSee('₱350 for Room 7 is due in 2 days.')
            ->assertSee('href="' . route('tenant.payments') . '#bill-' . $water->bill_id . '"', false)
            ->assertDontSee('Bill due: Internet');

        // Reported as paid: no longer on the list.
        $this->actingAs($this->tenant)->post(route('tenant.bills.paid', $water->bill_id))
            ->assertRedirect(route('tenant.payments') . '#bills');
        $this->actingAs($this->tenant)->get(route('tenant.dashboard'))->assertDontSee('Bill due: November water');
    }

    public function test_a_rent_bill_is_not_listed_twice_next_to_the_rent_line(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8));   // rent due tomorrow: the rent line shows
        $rent = $this->bill(1, ['type' => 'rent', 'amount' => 4000]);

        $page = $this->actingAs($this->tenant)->get(route('tenant.dashboard'))->assertOk()->assertSee('data-attention="rent-', false);
        $this->assertStringNotContainsString('#bill-' . $rent->bill_id, $page->getContent());
    }

    public function test_the_last_day_of_a_contract_is_not_a_rent_day(): void
    {
        Notification::fake();
        $this->contract->update(['end_date' => '2026-12-09']);   // ends on the 9th: no rent bill for that day
        BillReminders::run();
        $this->assertSame(0, Bill::count());
    }

    public function test_a_bill_notice_in_the_bell_opens_the_bill(): void
    {
        $bill = $this->bill(5);
        $this->tenant->notifyNow(BillNotice::forBill($bill, BillNotice::NEW, 'tenant'), ['database']);
        $id = $this->tenant->notifications()->first()->id;

        $this->actingAs($this->tenant)->get(route('notices.open', $id))->assertRedirect(route('tenant.payments') . '#bill-' . $bill->bill_id);
        $this->actingAs($this->tenant)->get(route('tenant.payments'))->assertSee('id="bill-' . $bill->bill_id . '"', false);
    }

    public function test_sublessors_have_the_bills_page_too(): void
    {
        $sub = $this->user('sub@gmail.com', 'sublessor', 'Sam Sub');
        $this->actingAs($sub)->get(route('landlord.bills'))->assertOk()->assertSee('No bills yet')->assertSee('You have no current tenants to bill yet.');
    }

    public function test_the_cron_address_needs_the_secret(): void
    {
        Notification::fake();
        $this->post(route('cron.bills'))->assertNotFound();   // no secret set: the address does not exist

        config(['bills.cron_token' => str_repeat('k', 32)]);
        $this->post(route('cron.bills'))->assertNotFound();
        $this->withHeader('Authorization', 'Bearer wrong')->post(route('cron.bills'))->assertNotFound();
        $this->assertSame(0, Bill::count());

        $this->withHeader('Authorization', 'Bearer ' . str_repeat('k', 32))->post(route('cron.bills'))
            ->assertOk()->assertJson(['status' => 'success', 'rent_created' => 1, 'tenant_notices' => 1, 'landlord_notices' => 1, 'contracts_ended' => 0]);
        $this->assertSame(1, Bill::count());

        // QA: other methods are a plain 404 too (a 405 would tell that the address exists), and set no cookie.
        foreach (['get', 'put', 'delete'] as $method) {
            $this->{$method}(route('cron.bills'))->assertNotFound()->assertCookieMissing(config('session.cookie'));
        }
        $this->withHeader('Authorization', 'Bearer ' . str_repeat('k', 32))->get(route('cron.bills'))->assertNotFound();
    }

    public function test_the_first_page_visit_of_the_day_runs_the_job_once(): void
    {
        Notification::fake();
        config(['bills.run_on_visit' => true]);

        $this->actingAs($this->tenant)->get(route('tenant.dashboard'))->assertOk();   // runs after the page is sent
        $this->assertSame(1, Bill::count());
        $sent = Notification::sent($this->tenant, BillNotice::class)->count();
        $this->assertGreaterThan(0, $sent);

        $water = $this->bill(3);   // a new bill today: the next visit does not run the job again
        $this->actingAs($this->landlord)->get(route('landlord.bills'))->assertOk();
        $this->assertNull($water->fresh()->reminders_sent);

        $this->travelTo(now()->addDay());   // the next day it runs again
        $this->actingAs($this->tenant)->get(route('tenant.payments'))->assertOk();
        $this->assertSame(['lead_7'], $water->fresh()->reminders_sent);
    }

    // ───────────── QA additions ─────────────

    /** Counts the SQL queries of one GET (the bill job, if it runs, runs inside the test request too). */
    private function queriesFor(User $who, string $route): int
    {
        $n = 0;
        \Illuminate\Support\Facades\DB::listen(function () use (&$n) { $n++; });
        $this->actingAs($who)->get(route($route))->assertOk();
        \Illuminate\Support\Facades\DB::flushQueryLog();

        return $n;
    }

    /** QA: once today's run happened, the page-visit trigger adds no query (array/file cache) on any of its pages. */
    public function test_the_page_visit_trigger_adds_no_queries_once_today_has_run(): void
    {
        Notification::fake();
        $this->artisan('bills:remind')->assertSuccessful();   // marks today as done

        foreach (['tenant.dashboard' => $this->tenant, 'tenant.payments' => $this->tenant, 'landlord.bills' => $this->landlord] as $route => $who) {
            config(['bills.run_on_visit' => false]);
            $off = $this->queriesFor($who, $route);
            $this->app['events']->forget(\Illuminate\Database\Events\QueryExecuted::class);
            config(['bills.run_on_visit' => true]);
            $on = $this->queriesFor($who, $route);
            $this->app['events']->forget(\Illuminate\Database\Events\QueryExecuted::class);
            $this->assertSame($off, $on, "$route: the trigger must not add queries after today's run");
        }
    }

    /** QA: the measurement above is real: the first visit of the day does run the job (more queries), the second does not. */
    public function test_only_the_first_visit_of_the_day_pays_for_the_job(): void
    {
        Notification::fake();
        config(['bills.run_on_visit' => true]);
        $first = $this->queriesFor($this->tenant, 'tenant.payments');
        $this->app['events']->forget(\Illuminate\Database\Events\QueryExecuted::class);
        $second = $this->queriesFor($this->tenant, 'tenant.payments');
        $this->assertGreaterThan($second, $first);   // measured: 17 on the first visit, 9 after
    }
}
