<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\RepairNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/**
 * Round 2: the Tenants page grouped by room, the Repairs board (reply only, notices both ways),
 * and the tenant dashboard's stay line for a contract that has not started yet.
 */
class LandlordTenantsRepairsTest extends TestCase
{
    use RefreshDatabase;

    private User $landlord;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 30)->setTime(10, 0));
        $this->landlord = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
    }

    private function user(string $email, string $role = 'tenant', ?string $name = null, array $extra = []): User
    {
        $u = User::create(['name' => $name ?? ucfirst(strtok($email, '@')), 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->forceFill($extra)->save();
        $u->markEmailAsVerified();

        return $u;
    }

    private function room(string $name, int $max = 2, ?User $owner = null, array $extra = []): Room
    {
        return Room::create($extra + ['owner_id' => ($owner ?? $this->landlord)->user_id, 'room_name' => $name, 'price' => 5000, 'max_occupants' => $max, 'status' => 'Available', 'address' => "{$name} Street"]);
    }

    private function rent(User $u, Room $room, string $start, string $end, array $extra = []): Tenancy
    {
        return Tenancy::create(['user_id' => $u->user_id, 'room_id' => $room->room_id, 'start_date' => $start, 'end_date' => $end] + $extra + ['status' => 'Active']);
    }

    // ───────────── Tenants page ─────────────

    public function test_tenants_are_grouped_by_room_with_every_action(): void
    {
        $black = $this->room('Black Room', 1, extra: ['price' => 5600]);
        $lovely = $this->room('Lovely House', 3);
        $empty = $this->room('Room 2', 2);
        $kenneth = $this->user('k@gmail.com', 'tenant', 'Kenneth Dela Cruz', [
            'contact_number' => '0917 123 4567', 'emergency_contact_name' => 'Rosa Dela Cruz', 'emergency_contact_relationship' => 'Mother',
            'emergency_contact_number' => '0918 000 1111', 'social_media_url' => 'https://facebook.com/kenneth', 'valid_id' => 'ids/k.jpg',
        ]);
        $maria = $this->user('m@gmail.com', 'tenant', 'Maria Santos');
        $ana = $this->user('a@gmail.com', 'tenant', 'Ana Cruz');
        $k = $this->rent($kenneth, $black, '2026-12-01', '2027-01-01');
        $m = $this->rent($maria, $lovely, '2026-08-01', '2027-05-31', ['accepted_at' => '2026-07-30 10:00:00', 'payment_status' => 'Paid']);
        $a = $this->rent($ana, $lovely, '2026-06-15', '2026-12-12', ['accepted_at' => '2026-06-10 10:00:00', 'payment_status' => 'Delayed']);
        Payment::create(['user_id' => $maria->user_id, 'tenancy_id' => $m->tenant_id, 'amount' => 5000, 'date' => '2026-11-01', 'status' => 'Verified']);
        // Phase A (review M6): Maria's payment to ANOTHER landlord during this stay is not shown here.
        Payment::create(['user_id' => $maria->user_id, 'tenancy_id' => null, 'amount' => 7777, 'date' => '2026-11-02', 'status' => 'Verified']);
        // Not shown: someone who moved out, and another landlord's tenant.
        $this->rent($this->user('x@gmail.com', 'tenant', 'Former Tenant'), $lovely, '2026-01-01', '2026-06-01', ['status' => 'Left']);
        $this->rent($this->user('y@gmail.com', 'tenant', 'Not Mine'), $this->room('Their Room', 2, $this->user('o@gmail.com', 'landlord')), '2026-01-01', '2027-01-01');

        $page = $this->actingAs($this->landlord)->get('/landlord/tenants')->assertOk();
        $page->assertSeeInOrder(['Black Room', 'Kenneth Dela Cruz', 'Lovely House', 'Ana Cruz', 'Maria Santos'])
            ->assertSee('3 tenants</strong> in 2 rooms', false)
            ->assertSee('1 contract ends soon')
            ->assertSee('1 contract not accepted yet')
            ->assertSee('Tenants <b>1 of 1</b>', false)->assertSee('Tenants <b>2 of 3</b>', false)
            ->assertSee('Rent <b>₱5,600</b> / person', false)
            ->assertDontSee('Former Tenant')->assertDontSee('Not Mine')->assertDontSee('Their Room')
            // Stay chips
            ->assertSee('Starts tomorrow')->assertSee('Ends in 12 days')->assertSee('>Active</span>', false)
            ->assertSee('Dec 1, 2026 – Jan 1, 2027')->assertSee('Aug 1, 2026 – May 31, 2027')
            // Rent: the payment status word, and the next due date
            ->assertSee('>Paid</span>', false)->assertSee('>Delayed</span>', false)->assertSee('>Registered</span>', false)
            ->assertSee('Next due Dec 1')
            // Contract
            ->assertSee('title="Waiting for the tenant to accept">Waiting for', false)->assertSee('title="Accepted on July 30, 2026 at 10:00 AM"', false)
            // Phone
            ->assertSee('href="tel:09171234567"', false)
            // Message with the contract thread, and More with everything the old page had
            ->assertSee('data-chat="t' . $k->tenant_id . '"', false)
            ->assertSee('aria-controls="more-' . $k->tenant_id . '"', false)
            ->assertSee('data-info="pay-' . $k->tenant_id . '"', false)
            ->assertSee('href="' . route('contracts.show', $k->tenant_id) . '"', false)
            ->assertSee('href="' . route('landlord.contracts.edit', $k->tenant_id) . '"', false)
            ->assertSee('data-info="contact-' . $k->tenant_id . '"', false)
            ->assertSee('href="' . route('account.valid-id.show', $kenneth->user_id) . '"', false)
            ->assertSee('Valid ID not uploaded')
            ->assertSee('href="mailto:k@gmail.com"', false)->assertSee('Email Kenneth')
            ->assertSee('data-move-out="' . $k->tenant_id . '"', false)
            ->assertSee('data-url-remove="' . route('landlord.tenants.remove') . '"', false)
            // Contact details (in the window): emergency contact and social media
            ->assertSee('Rosa Dela Cruz (Mother)')->assertSee('href="tel:09180001111"', false)->assertSee('href="https://facebook.com/kenneth"', false)
            // Payments for the stay
            ->assertSee('₱5,000.00')->assertSee('Confirmed')->assertDontSee('₱7,777.00')
            // The room without tenants: one line
            ->assertSee('Room 2 has no tenant yet.')->assertSee('href="' . route('landlord.dashboard') . '#room-' . $empty->room_id . '"', false);

        // Move out still works from here (same request as My rooms).
        $this->postJson('/landlord/tenants/remove', ['tenant_id' => $a->tenant_id])->assertJsonPath('status', 'removed');
        $this->get('/landlord/tenants')->assertDontSee('Ana Cruz');
    }

    public function test_tenant_names_and_texts_are_escaped(): void
    {
        $r = $this->room('<b>Room</b>');
        $this->rent($this->user('h@gmail.com', 'tenant', '<script>alert(1)</script>'), $r, '2026-11-01', '2027-11-01');

        $this->actingAs($this->landlord)->get('/landlord/tenants')->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<b>Room</b>', false);
    }

    public function test_no_tenants_yet(): void
    {
        $this->actingAs($this->landlord)->get('/landlord/tenants')->assertOk()
            ->assertSee('No tenants yet')->assertSee('Add tenants from My rooms');
    }

    // ───────────── Repairs board ─────────────

    private function repair(User $tenant, Room $room, string $status = 'Pending', string $text = 'Leaking faucet in the CR'): MaintenanceRequest
    {
        return MaintenanceRequest::create(['tenant_id' => $tenant->user_id, 'room_id' => $room->room_id, 'description' => $text, 'status' => $status]);
    }

    public function test_a_new_request_sends_a_notice_to_the_landlord(): void
    {
        $room = $this->room('Lovely House');
        $maria = $this->user('m@gmail.com', 'tenant', 'Maria Santos');
        $this->rent($maria, $room, '2026-08-01', '2027-05-31');
        $mails = new \ArrayObject();
        Event::listen(NotificationSent::class, function (NotificationSent $e) use ($mails) {
            if ($e->channel === 'mail') {
                $mails[] = (string) $e->notification->toMail($e->notifiable)->render();
            }
        });

        $this->actingAs($maria)->post('/tenant/maintenance', ['room_id' => $room->room_id, 'description' => 'Broken door lock. The key turns but the door does not lock.'])
            ->assertSessionHas('msg');
        $req = MaintenanceRequest::firstOrFail();
        $this->assertLessThan(120, abs($req->submitted_at->diffInSeconds(now())));   // app time, not the database's UTC default

        $n = $this->landlord->unreadNotifications()->firstOrFail();
        $this->assertSame(RepairNotice::class, $n->type);
        $this->assertSame('New repair request for Lovely House', $n->data['title']);
        $this->assertSame('Maria Santos: Broken door lock. The key turns but the door does not lock.', $n->data['message']);
        $this->assertSame(route('landlord.maintenance') . '#repair-' . $req->request_id, $n->data['url']);
        $this->assertCount(1, $mails);
        $this->assertStringNotContainsString('key turns', $mails[0]);   // the email has no request text

        $this->actingAs($this->landlord)->getJson('/notices')->assertJsonPath('items.0.icon', 'bx-wrench');
    }

    public function test_reply_only_keeps_the_status_and_buttons_keep_the_reply(): void
    {
        $room = $this->room('Lovely House');
        $maria = $this->user('m@gmail.com', 'tenant', 'Maria Santos');
        $req = $this->repair($maria, $room);

        // A reply on a New request, without moving it.
        $this->actingAs($this->landlord)->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'reply_only' => '1', 'landlord_note' => 'Plumber comes Tuesday.'])
            ->assertRedirect(route('landlord.maintenance'))
            ->assertSessionHas('msg', 'Your reply on "Leaking faucet in the CR" was saved.');
        $this->assertSame(['Pending', 'Plumber comes Tuesday.'], [$req->fresh()->status, $req->fresh()->landlord_note]);

        // Start work (no reply field): the reply stays.
        $this->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'status' => 'In Progress']);
        $this->assertSame(['In Progress', 'Plumber comes Tuesday.'], [$req->fresh()->status, $req->fresh()->landlord_note]);

        // Reply only can't move a Done request back, and it can't touch another landlord's request.
        $this->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'status' => 'Completed'])->assertSessionHas('msg', '"Leaking faucet in the CR" is marked as done.');
        $this->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'reply_only' => '1', 'landlord_note' => 'Fixed.']);
        $this->assertSame(['Completed', 'Fixed.'], [$req->fresh()->status, $req->fresh()->landlord_note]);
        $theirs = $this->repair($maria, $this->room('Theirs', 1, $this->user('o@gmail.com', 'landlord')));
        $this->post('/landlord/maintenance/status', ['request_id' => $theirs->request_id, 'reply_only' => '1', 'landlord_note' => 'x'])->assertForbidden();
        $this->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'reply_only' => '1', 'landlord_note' => str_repeat('a', 501)])
            ->assertSessionHas('msg', 'err:The reply must be 500 characters or fewer.');
    }

    public function test_updates_send_one_notice_to_the_tenant_while_it_is_unread(): void
    {
        $room = $this->room('Lovely House');
        $maria = $this->user('m@gmail.com', 'tenant', 'Maria Santos');
        $req = $this->repair($maria, $room);
        $mails = new \ArrayObject();
        Event::listen(NotificationSent::class, function (NotificationSent $e) use ($mails) {
            if ($e->channel === 'mail') {
                $mails[] = (string) $e->notification->toMail($e->notifiable)->render();
            }
        });

        $this->actingAs($this->landlord)->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'status' => 'In Progress', 'landlord_note' => 'Secret plumber name']);
        $n = $maria->unreadNotifications()->firstOrFail();
        $this->assertSame('Your repair request was updated', $n->data['title']);
        $this->assertSame('Nora Fernandez started work on your request "Leaking faucet in the CR".', $n->data['message']);
        $this->assertSame(route('tenant.repairs') . '#repair-' . $req->request_id, $n->data['url']);
        $this->assertCount(1, $mails);
        $this->assertStringNotContainsString('Secret plumber', $mails[0]);
        $this->assertStringNotContainsString('Leaking faucet', $mails[0]);

        // Done a few minutes later: the same unread notice is updated; no second email within 30 minutes.
        $this->travel(5)->minutes();
        $this->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'status' => 'Completed']);
        $this->assertSame(1, $maria->notifications()->count());
        $this->assertSame('Nora Fernandez marked your request "Leaking faucet in the CR" as done.', $maria->notifications()->first()->data['message']);
        $this->assertCount(1, $mails);

        // Nothing changed: no notice.
        $maria->unreadNotifications()->update(['read_at' => now()]);
        $this->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'reply_only' => '1', 'landlord_note' => 'Secret plumber name']);
        $this->assertSame(0, $maria->unreadNotifications()->count());

        // Phase A: admins no longer touch repairs (the address is gone).
        $req2 = $this->repair($maria, $room, 'Pending', 'Window');
        $this->actingAs($this->user('admin@gmail.com', 'admin'))->post('/admin/maintenance/status', ['request_id' => $req2->request_id, 'status' => 'In Progress'])->assertNotFound();
        $this->assertSame('Pending', $req2->fresh()->status);
        $this->assertSame(0, $maria->unreadNotifications()->count());
    }

    public function test_a_failing_email_never_stops_a_repair_change(): void
    {
        $this->app->make(ChannelManager::class)->extend('mail', fn () => new class {
            public function send($notifiable, $notification) { throw new RuntimeException('mail down'); }
        });
        $room = $this->room('Lovely House');
        $maria = $this->user('m@gmail.com', 'tenant', 'Maria Santos');
        $this->rent($maria, $room, '2026-08-01', '2027-05-31');

        $this->actingAs($maria)->post('/tenant/maintenance', ['room_id' => $room->room_id, 'description' => 'Leak'])->assertSessionHas('msg', 'Repair request sent. Nora was told.');
        $req = MaintenanceRequest::firstOrFail();
        $this->actingAs($this->landlord)->post('/landlord/maintenance/status', ['request_id' => $req->request_id, 'status' => 'Completed'])->assertRedirect();
        $this->assertSame('Completed', $req->fresh()->status);
        $this->assertSame(1, $maria->unreadNotifications()->count());
    }

    public function test_board_cards_show_waiting_time_and_replies(): void
    {
        $room = $this->room('Lovely House');
        $maria = $this->user('m@gmail.com', 'tenant', 'Maria Santos');
        $new = $this->repair($maria, $room, 'Pending', 'Broken door lock');
        $new->forceFill(['submitted_at' => now()->subDays(2)->setTime(8, 10)])->save();
        $ip = $this->repair($maria, $room, 'In Progress', 'Leaking faucet <b>now</b>');
        $ip->forceFill(['landlord_note' => 'Plumber on Tuesday.', 'submitted_at' => now()->subDay()->setTime(11, 15)])->save();

        // New list: waiting time, Start work and Reply (no Mark as done yet).
        $this->actingAs($this->landlord)->get('/landlord/maintenance')->assertOk()
            ->assertSee('Waiting 2 days')
            ->assertSee('Broken door lock')
            ->assertSeeInOrder(['id="repair-' . $new->request_id . '"', 'Start work', '>Reply<'], false)
            ->assertDontSee('Mark as done')
            ->assertSee('name="reply_only" value="1"', false);

        // In progress list: the reply, Mark as done and Edit reply (no Start work).
        $this->get('/landlord/maintenance?status=In Progress')->assertOk()
            ->assertSee('Sent yesterday, 11:15 AM')
            ->assertSee('Leaking faucet &lt;b&gt;now&lt;/b&gt;', false)
            ->assertSeeInOrder(['id="repair-' . $ip->request_id . '"', 'Your reply', 'Plumber on Tuesday.', 'Mark as done', 'Edit reply'], false)
            ->assertDontSee('Start work');
    }

    // ───────────── Tenant dashboard: a stay that has not started ─────────────

    public function test_future_contract_says_starts_in_n_days_not_more_days_left_than_the_total(): void
    {
        $room = $this->room('Black Room', 1);
        $k = $this->user('k@gmail.com', 'tenant', 'Kenneth Dela Cruz');
        $t = $this->rent($k, $room, '2026-12-01', '2027-01-01');

        $this->actingAs($k)->get('/tenant/dashboard')->assertOk()
            ->assertSee('Starts tomorrow')->assertDontSee('32 days left of 31')->assertDontSee('days left of');

        $t->update(['start_date' => '2026-12-05']);
        $this->get('/tenant/dashboard')->assertSee('Starts in 5 days');

        // During the stay: days left of the total.
        $t->update(['start_date' => '2026-11-01', 'end_date' => '2026-12-31']);
        $this->get('/tenant/dashboard')->assertSee('31 days left')->assertDontSee('61 days left')->assertSee('Renting now');
    }
}
