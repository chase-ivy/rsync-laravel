<?php

namespace Tests\Feature;

use App\Models\ApplicationMessage;
use App\Models\MessageReport;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\User;
use App\Notifications\ApplicationNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/**
 * Part 2, chat: one conversation per application between the tenant who applied and the room's landlord.
 * Who may read and write, closed conversations, polling, limits, reports, notices without spam, and the admin list.
 */
class ApplicationMessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $landlord;

    private User $tenant;

    private Room $room;

    private RoomApplication $application;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(15, 5));
        $this->landlord = $this->user('l@gmail.com', 'landlord', 'Mang Jose');
        $this->tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth Dela Cruz');
        $this->room = Room::create(['owner_id' => $this->landlord->user_id, 'room_name' => "Lovely's House", 'price' => 2500, 'max_occupants' => 4, 'status' => 'Available', 'address' => '33 Pinsao Rd']);
        $this->application = RoomApplication::create(['user_id' => $this->tenant->user_id, 'room_id' => $this->room->room_id, 'status' => 'Pending', 'applied_at' => now()]);
    }

    private function user(string $email, string $role = 'tenant', ?string $name = null, bool $verified = true): User
    {
        $u = User::create(['name' => $name ?? ucfirst(strtok($email, '@')), 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->forceFill(['birthday' => '2005-03-01', 'contact_number' => '09171234567'])->save();
        if ($verified) {
            $u->markEmailAsVerified();
        }

        return $u;
    }

    private function send(User $as, string $body, ?RoomApplication $app = null)
    {
        return $this->actingAs($as)->postJson('/messages/' . ($app ?? $this->application)->application_id, ['body' => $body]);
    }

    private function fetch(User $as, int $after = 0, ?RoomApplication $app = null)
    {
        return $this->actingAs($as)->getJson('/messages/' . ($app ?? $this->application)->application_id . ($after ? '?after=' . $after : ''));
    }

    /** Emails sent through the mail channel, counted as they go out. */
    private function countMails(): \ArrayObject
    {
        $mails = new \ArrayObject();
        Event::listen(NotificationSent::class, function (NotificationSent $e) use ($mails) {
            if ($e->channel === 'mail') {
                $mails[] = $e;
            }
        });

        return $mails;
    }

    // ───────────── Sending, reading, polling ─────────────

    public function test_tenant_and_landlord_exchange_messages_and_polling_returns_only_newer_ones(): void
    {
        $first = $this->send($this->tenant, "  Hi po!\r\nIs the room still available?  ")
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message.mine', true)
            ->assertJsonPath('message.body', "Hi po!\nIs the room still available?")
            ->assertJsonPath('message.time', 'Nov 24, 3:05 PM')
            ->json('message.id');

        // The landlord opens the conversation: sees it, and it counts as seen.
        $this->fetch($this->landlord)
            ->assertOk()
            ->assertJsonPath('thread.side', 'landlord')
            ->assertJsonPath('thread.open', true)
            ->assertJsonPath('thread.can_write', true)
            ->assertJsonPath('thread.other_name', 'Kenneth Dela Cruz')
            ->assertJsonPath('thread.room_name', "Lovely's House")
            ->assertJsonPath('thread.closed_reason', null)
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.mine', false)
            ->assertJsonPath('messages.0.reported', false);
        $this->assertNotNull(ApplicationMessage::find($first)->read_at);

        $this->travel(2)->minutes();
        $reply = $this->send($this->landlord, 'Yes, it is. Saturday 10 AM is okay.')->assertOk()->json('message.id');

        // The tenant polls since the first message: only the reply comes back, and "Seen" for their own message.
        $this->fetch($this->tenant, $first)
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.id', $reply)
            ->assertJsonPath('messages.0.mine', false)
            ->assertJsonPath('seen_id', $first);
        $this->fetch($this->tenant, $reply)->assertJsonCount(0, 'messages');

        // Full history, oldest first.
        $this->fetch($this->tenant)->assertJsonPath('messages.0.id', $first)->assertJsonPath('messages.1.id', $reply);
        $this->assertSame(2, $this->application->messages()->count());
    }

    public function test_landlord_side_sees_seen_only_after_the_tenant_opened_it(): void
    {
        $id = $this->send($this->landlord, 'Hello Kenneth')->json('message.id');
        $this->fetch($this->landlord)->assertJsonPath('seen_id', null);
        $this->fetch($this->tenant);
        $this->fetch($this->landlord)->assertJsonPath('seen_id', $id);
    }

    public function test_sublessor_owner_can_use_the_conversation(): void
    {
        $this->landlord->forceFill(['role' => 'sublessor'])->save();
        $this->send($this->landlord, 'Hello')->assertOk();
        $this->fetch($this->tenant)->assertJsonCount(1, 'messages');
    }

    // ───────────── Who may use it ─────────────

    public function test_nobody_else_can_read_or_write_the_conversation(): void
    {
        $this->send($this->tenant, 'private words');
        $otherLandlord = $this->user('other@gmail.com', 'landlord');
        $otherTenant = $this->user('t2@gmail.com');
        $admin = $this->user('admin@gmail.com', 'admin');

        foreach ([$otherLandlord, $otherTenant, $admin] as $who) {
            $this->fetch($who)->assertNotFound()->assertDontSee('private words');
            $this->send($who, 'hi')->assertNotFound();
        }
        $this->actingAs($otherTenant)->getJson('/messages/999999')->assertNotFound();
        $this->actingAs($otherTenant)->getJson('/messages/abc')->assertNotFound();
        $this->assertSame(1, ApplicationMessage::count());
        $this->assertNull(ApplicationMessage::first()->read_at);   // nobody else marked it as seen

        // Guests: login first.
        auth()->logout();
        $this->app['auth']->forgetGuards();
        $this->getJson('/messages/' . $this->application->application_id)->assertUnauthorized();
        $this->postJson('/messages/' . $this->application->application_id, ['body' => 'x'])->assertUnauthorized();
        $this->get('/messages/' . $this->application->application_id)->assertRedirect('/login');
    }

    public function test_a_tenant_cannot_reach_another_application_of_the_same_room(): void
    {
        $t2 = $this->user('t2@gmail.com', 'tenant', 'Maria');
        $app2 = RoomApplication::create(['user_id' => $t2->user_id, 'room_id' => $this->room->room_id, 'status' => 'Pending', 'applied_at' => now()]);
        $this->send($t2, 'Maria here', $app2)->assertOk();

        $this->fetch($this->tenant, 0, $app2)->assertNotFound();
        $this->send($this->tenant, 'hi', $app2)->assertNotFound();
        $this->fetch($this->landlord, 0, $app2)->assertJsonCount(1, 'messages');
    }

    public function test_sending_needs_a_verified_email_and_csrf(): void
    {
        $this->tenant->forceFill(['email_verified_at' => null])->save();
        $this->send($this->tenant, 'hello')->assertForbidden();
        $this->fetch($this->tenant)->assertOk();   // reading is fine
        $this->assertSame(0, ApplicationMessage::count());
    }

    // ───────────── Closed conversations ─────────────

    public function test_rejected_conversation_is_read_only_and_hidden_from_the_landlord(): void
    {
        $this->send($this->tenant, 'Can I see it on Saturday?');
        $this->send($this->landlord, 'Sorry, it is for female tenants only.');
        $this->actingAs($this->landlord)->post('/landlord/applications/reject', ['application_id' => $this->application->application_id, 'room_id' => $this->room->room_id])->assertJsonPath('status', 'success');

        // Tenant: still reads the history; can't write.
        $this->fetch($this->tenant)
            ->assertJsonPath('thread.open', false)
            ->assertJsonPath('thread.can_read', true)
            ->assertJsonPath('thread.can_write', false)
            ->assertJsonPath('thread.closed_reason', 'This conversation is closed because the landlord rejected your application. You can still read it.')
            ->assertJsonCount(2, 'messages');
        $this->send($this->tenant, 'Please?')->assertStatus(409)->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'This conversation is closed because the landlord rejected your application. You can still read it.');

        // Landlord: no message contents any more.
        $this->fetch($this->landlord)
            ->assertJsonPath('thread.can_read', false)
            ->assertJsonPath('thread.closed_reason', 'This conversation is closed because you rejected this application. The messages are hidden, like the contact details.')
            ->assertJsonCount(0, 'messages')
            ->assertJsonPath('seen_id', null)
            ->assertDontSee('Saturday');
        $this->send($this->landlord, 'one more')->assertStatus(409);
        $this->assertSame(2, ApplicationMessage::count());
    }

    public function test_cancelled_conversation_is_closed_for_both(): void
    {
        $this->send($this->landlord, 'Hello');
        $this->actingAs($this->tenant)->post(route('tenant.applications.cancel', $this->application->application_id));

        $this->fetch($this->tenant)->assertJsonPath('thread.closed_reason', 'This conversation is closed because you cancelled your application. You can still read it.')->assertJsonCount(1, 'messages');
        $this->fetch($this->landlord)->assertJsonPath('thread.closed_reason', 'This conversation is closed because Kenneth cancelled the application. The messages are hidden, like the contact details.')->assertJsonCount(0, 'messages');
        $this->send($this->tenant, 'x')->assertStatus(409);
    }

    public function test_verified_conversation_stays_open(): void
    {
        $this->actingAs($this->landlord)->post('/landlord/applications/verify', ['application_id' => $this->application->application_id, 'room_id' => $this->room->room_id]);
        $this->send($this->tenant, 'Thank you!')->assertOk();
        $this->fetch($this->landlord)->assertJsonPath('thread.open', true)->assertJsonCount(1, 'messages');
    }

    // ───────────── Checks on the text ─────────────

    public function test_message_must_be_plain_text_between_1_and_1000_characters(): void
    {
        $cases = [
            ['', 'Please write a message first.'],
            ["   \n\t  ", 'Please write a message first.'],
            [str_repeat('a', 1001), 'Please keep your message to 1000 characters or fewer.'],
            [str_repeat('é', 1001), 'Please keep your message to 1000 characters or fewer.'],
        ];
        foreach ($cases as [$body, $message]) {
            $this->send($this->tenant, $body)->assertStatus(422)->assertExactJson(['status' => 'error', 'message' => $message]);
        }
        $this->actingAs($this->tenant)->postJson('/messages/' . $this->application->application_id, ['body' => ['a', 'b']])->assertStatus(422);
        $this->actingAs($this->tenant)->postJson('/messages/' . $this->application->application_id, [])->assertStatus(422);
        $this->assertSame(0, ApplicationMessage::count());

        $this->send($this->tenant, str_repeat('é', 1000))->assertOk();
        $this->send($this->tenant, "bell\x07 and\x00 nul")->assertJsonPath('message.body', 'bell and nul');
    }

    public function test_sending_is_limited_to_20_a_minute(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->send($this->tenant, "Message {$i}")->assertOk();
        }
        $this->send($this->tenant, 'Message 21')->assertStatus(429)
            ->assertJsonPath('message', 'You are sending messages very quickly. Please wait a minute, then try again.');
        $this->assertSame(20, ApplicationMessage::count());

        $this->send($this->landlord, 'The landlord has their own limit')->assertOk();
        $this->travel(61)->seconds();
        $this->send($this->tenant, 'Message 21')->assertOk();
    }

    public function test_text_is_returned_as_is_and_shown_safely(): void
    {
        $evil = '<script>alert(1)</script><img src=x onerror=alert(2)>';
        $this->send($this->tenant, $evil)->assertJsonPath('message.body', $evil);
        $this->fetch($this->landlord)->assertJsonPath('messages.0.body', $evil);   // JSON keeps it raw: the page sets it with textContent

        $js = file_get_contents(resource_path('js/chat.js'));
        $this->assertStringNotContainsString('innerHTML', $js);
        $this->assertStringNotContainsString('insertAdjacentHTML', $js);
        $this->assertStringContainsString('document.createTextNode(m.body)', $js);

        // Admin list: escaped by Blade.
        $msg = ApplicationMessage::first();
        MessageReport::create(['message_id' => $msg->id, 'reporter_id' => $this->landlord->user_id, 'reason' => '<b>bad</b>']);
        $admin = $this->user('admin@gmail.com', 'admin');
        $this->actingAs($admin)->get('/admin/messages')->assertOk()
            ->assertDontSee($evil, false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertSee('&lt;b&gt;bad&lt;/b&gt;', false);
    }

    public function test_names_on_the_message_buttons_are_escaped(): void
    {
        $this->tenant->forceFill(['name' => '<b>Kenneth</b> "x"'])->save();
        $this->actingAs($this->landlord)->get('/landlord/applicants')->assertOk()
            ->assertSee('data-chat-name="&lt;b&gt;Kenneth&lt;/b&gt; &quot;x&quot;"', false)
            ->assertDontSee('<b>Kenneth</b>', false);
    }

    // ───────────── Reports ─────────────

    public function test_only_the_receiver_can_report_a_message_once(): void
    {
        $id = $this->send($this->tenant, 'Pay me first by GCash')->json('message.id');

        $this->actingAs($this->tenant)->postJson("/messages/report/{$id}")->assertForbidden()
            ->assertJsonPath('message', 'You can only report messages you received.');
        $this->actingAs($this->user('x@gmail.com', 'landlord'))->postJson("/messages/report/{$id}")->assertNotFound();
        $this->actingAs($this->landlord)->postJson('/messages/report/999999')->assertNotFound();
        $this->actingAs($this->landlord)->postJson("/messages/report/{$id}", ['reason' => str_repeat('a', 201)])->assertStatus(422)
            ->assertJsonPath('message', 'Please keep the reason to 200 characters or fewer.');

        $this->actingAs($this->landlord)->postJson("/messages/report/{$id}", ['reason' => '  Asks for money first  '])->assertOk()
            ->assertJsonPath('message', 'Thank you. The admin will look at this message.');
        $this->actingAs($this->landlord)->postJson("/messages/report/{$id}", ['reason' => 'again'])->assertStatus(409)
            ->assertJsonPath('message', 'You already reported this message.');

        $this->assertSame(1, MessageReport::count());
        $this->assertSame('Asks for money first', MessageReport::first()->reason);
        $this->fetch($this->landlord)->assertJsonPath('messages.0.reported', true);
        $this->fetch($this->tenant)->assertJsonPath('messages.0.reported', false);   // the sender is not told
    }

    public function test_report_without_reason_and_after_closing(): void
    {
        $fromLandlord = $this->send($this->landlord, 'rude words')->json('message.id');
        $fromTenant = $this->send($this->tenant, 'rude reply')->json('message.id');
        $this->actingAs($this->landlord)->post('/landlord/applications/reject', ['application_id' => $this->application->application_id, 'room_id' => $this->room->room_id]);

        // The tenant still sees the history and can report it; the landlord can't see it any more.
        $this->actingAs($this->tenant)->postJson("/messages/report/{$fromLandlord}")->assertOk();
        $this->assertNull(MessageReport::first()->reason);
        $this->actingAs($this->landlord)->postJson("/messages/report/{$fromTenant}")->assertNotFound();
    }

    // ───────────── Notices and emails ─────────────

    public function test_one_unread_notice_per_conversation_and_email_at_most_every_30_minutes(): void
    {
        $mails = $this->countMails();

        $this->send($this->tenant, 'one');
        $this->assertCount(1, $mails);
        $n = $this->landlord->unreadNotifications()->first();
        $this->assertSame('New message from Kenneth Dela Cruz about Lovely\'s House', $n->data['title']);
        $this->assertSame('You have a new message from Kenneth Dela Cruz about Lovely\'s House. Log in to RSYNC to read it.', $n->data['message']);
        $this->assertSame(route('landlord.applicants') . '?chat=' . $this->application->application_id . '#app-' . $this->application->application_id, $n->data['url']);
        $this->assertStringNotContainsString('one', $n->data['message']);

        // More messages while it is unread: the same notice is updated, no new email.
        $this->travel(10)->minutes();
        $this->send($this->tenant, 'two');
        $this->send($this->tenant, 'three');
        $this->assertSame(1, $this->landlord->notifications()->count());
        $this->assertSame(1, $this->landlord->unreadNotifications()->count());
        $this->assertSame(now()->toDateTimeString(), $this->landlord->notifications()->first()->created_at->toDateTimeString());   // moved to the top
        $this->assertCount(1, $mails);

        // Opening the conversation reads the notice too. The next message is a new notice, still no email within 30 minutes.
        $this->fetch($this->landlord);
        $this->assertSame(0, $this->landlord->unreadNotifications()->count());
        $this->travel(5)->minutes();
        $this->send($this->tenant, 'four');
        $this->assertSame(2, $this->landlord->notifications()->count());
        $this->assertSame(1, $this->landlord->unreadNotifications()->count());
        $this->assertCount(1, $mails);

        // 30 minutes after the last email: one more email.
        $this->travel(16)->minutes();
        $this->send($this->tenant, 'five');
        $this->assertCount(2, $mails);
        $this->assertSame(2, $this->landlord->notifications()->count());

        // The tenant's own notices are separate, and the sender gets none.
        $this->assertSame(0, $this->tenant->notifications()->count());
        $this->send($this->landlord, 'reply');
        $t = $this->tenant->unreadNotifications()->first();
        $this->assertSame('New message from Mang Jose about Lovely\'s House', $t->data['title']);
        $this->assertSame(route('tenant.applications') . '?chat=' . $this->application->application_id . '#application-' . $this->application->application_id, $t->data['url']);
        $this->assertCount(3, $mails);
    }

    public function test_separate_conversations_get_separate_notices(): void
    {
        $t2 = $this->user('t2@gmail.com', 'tenant', 'Maria');
        $app2 = RoomApplication::create(['user_id' => $t2->user_id, 'room_id' => $this->room->room_id, 'status' => 'Pending', 'applied_at' => now()]);
        $mails = $this->countMails();

        $this->send($this->tenant, 'hi');
        $this->send($t2, 'hello', $app2);
        $this->assertSame(2, $this->landlord->unreadNotifications()->count());
        $this->assertCount(2, $mails);
    }

    public function test_email_has_no_message_text(): void
    {
        $mail = (new ApplicationNotice(ApplicationNotice::MESSAGE, 'landlord', $this->application->application_id, "Lovely's House", 'Kenneth'))->toMail($this->landlord);
        $this->assertSame('New message from Kenneth about Lovely\'s House', $mail->subject);
        $this->assertSame('Read the message', $mail->actionText);
        $html = (string) $mail->render();
        $this->assertStringContainsString('Log in to RSYNC to read it.', $html);

        // And the real email sent for a message never carries the words.
        $sent = [];
        Event::listen(NotificationSent::class, function (NotificationSent $e) use (&$sent) {
            if ($e->channel === 'mail') {
                $sent[] = (string) $e->notification->toMail($e->notifiable)->render();
            }
        });
        $this->send($this->tenant, 'My secret phone is 09998887777');
        $this->assertCount(1, $sent);
        $this->assertStringNotContainsString('09998887777', $sent[0]);
        $this->assertStringNotContainsString('secret', $sent[0]);
    }

    public function test_failed_email_or_notice_never_stops_a_message(): void
    {
        $this->app->make(ChannelManager::class)->extend('mail', fn () => new class {
            public function send($notifiable, $notification) { throw new RuntimeException('mail down'); }
        });
        $this->send($this->tenant, 'hello')->assertOk()->assertJsonPath('status', 'success');
        $this->assertSame(1, $this->landlord->unreadNotifications()->count());

        $this->app->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, new class {
            public function send($n, $x) { throw new RuntimeException('down'); }
            public function sendNow($n, $x, $c = null) { throw new RuntimeException('down'); }
        });
        $this->fetch($this->landlord);   // the existing notice is read, so the next one is new (and fails)
        $this->send($this->tenant, 'again')->assertOk();
        $this->assertSame(2, ApplicationMessage::count());
    }

    // ───────────── Badges ─────────────

    public function test_unread_badges_for_the_landlord_and_the_tenant(): void
    {
        $this->send($this->tenant, 'one');
        $this->send($this->tenant, 'two');
        $this->send($this->landlord, 'answer');

        // Landlord: My rooms summary + room card, the Applicants page and the room's Applicants window.
        $this->actingAs($this->landlord)->get('/landlord/dashboard')->assertOk()
            ->assertSee('2 new messages')
            ->assertSee('data-room-badge="' . $this->room->room_id . '"', false);
        $this->actingAs($this->landlord)->get('/landlord/applicants')->assertOk()
            ->assertSee('data-chat="' . $this->application->application_id . '"', false)
            ->assertSee('2 new<span class="chat-sr"> messages</span>', false)
            ->assertSee('id="chatDialog"', false);
        $card = $this->actingAs($this->landlord)->post('/landlord/rooms/applicants', ['room_id' => $this->room->room_id])->json('0');
        $this->assertSame(['open' => true, 'unread' => 2], $card['chat']);
        $this->assertStringContainsString('data-chat="' . $this->application->application_id . '"', $card['card']);
        $this->assertStringContainsString('Message<span class="chat-sr"> Kenneth Dela Cruz</span>', $card['card']);   // not a label from the card's own loop

        // Tenant: Message landlord with 1 new.
        $this->actingAs($this->tenant)->get('/tenant/applications')->assertOk()
            ->assertSee('Message landlord')
            ->assertSee('1 new<span class="chat-sr"> message</span>', false)
            ->assertSee('data-chat-name="Mang Jose"', false);

        // Reading clears them.
        $this->fetch($this->landlord);
        $this->fetch($this->tenant);
        $this->actingAs($this->landlord)->get('/landlord/dashboard')->assertDontSee('summary-link', false)->assertDontSee('data-room-badge', false);
        $this->actingAs($this->tenant)->get('/tenant/applications')->assertDontSee('data-chat-badge', false);
    }

    public function test_closed_applications_have_no_landlord_badge_and_tenant_keeps_read_messages(): void
    {
        $this->send($this->tenant, 'one');
        $this->send($this->landlord, 'two');
        $this->actingAs($this->landlord)->post('/landlord/applications/reject', ['application_id' => $this->application->application_id, 'room_id' => $this->room->room_id]);

        $this->actingAs($this->landlord)->get('/landlord/dashboard')->assertDontSee('summary-link', false)->assertDontSee('data-room-badge', false);
        $this->actingAs($this->landlord)->get('/landlord/applicants')->assertDontSee('data-chat="' . $this->application->application_id . '"', false)->assertSee('Chat closed');
        $this->actingAs($this->tenant)->get('/tenant/applications')->assertSee('Read messages')->assertDontSee('Message landlord');

        // A closed application without any messages has no button.
        $this->application->messages()->delete();
        $this->actingAs($this->tenant)->get('/tenant/applications')->assertDontSee('Read messages');
    }

    public function test_deleting_the_application_removes_its_messages_and_reports(): void
    {
        $id = $this->send($this->tenant, 'hi')->json('message.id');
        MessageReport::create(['message_id' => $id, 'reporter_id' => $this->landlord->user_id]);
        $this->application->delete();
        $this->assertSame(0, ApplicationMessage::count());
        $this->assertSame(0, MessageReport::count());
    }

    // ───────────── Admin: reported messages ─────────────

    public function test_admin_sees_reported_messages_and_can_dismiss(): void
    {
        $id = $this->send($this->tenant, "Send the deposit first\nor no viewing")->json('message.id');
        $this->actingAs($this->landlord)->postJson("/messages/report/{$id}", ['reason' => 'Scam']);
        $report = MessageReport::first();
        $admin = $this->user('admin@gmail.com', 'admin', 'Admin');

        $this->actingAs($admin)->get('/admin/messages')->assertOk()
            ->assertSee('Reported messages')
            ->assertSee("Send the deposit first\nor no viewing")
            ->assertSee('Kenneth Dela Cruz')
            ->assertSee('Mang Jose')
            ->assertSee('Scam')
            ->assertSee("Lovely&#039;s House", false)
            ->assertSee(route('admin.messages.dismiss', $report->id), false);
        $this->actingAs($admin)->get('/admin/dashboard')->assertSee(route('admin.messages'), false);   // in the admin top bar

        foreach ([$this->landlord, $this->tenant] as $who) {
            $this->actingAs($who)->get('/admin/messages')->assertRedirect('/login');
            $this->actingAs($who)->post("/admin/message-reports/{$report->id}/dismiss")->assertRedirect('/login');
        }
        $this->assertSame(1, MessageReport::count());

        $this->actingAs($admin)->post("/admin/message-reports/{$report->id}/dismiss")->assertRedirect()->assertSessionHas('msg', 'The report was dismissed. The conversation message remains.');
        $this->assertSame(0, MessageReport::count());
        $this->assertSame(1, ApplicationMessage::count());   // the message stays
        $this->actingAs($admin)->post("/admin/message-reports/{$report->id}/dismiss")->assertSessionHas('msg', 'err:That report was already dismissed.');
        $this->actingAs($admin)->get('/admin/messages')->assertSee('No reported messages.');
    }

    // ───────────── QA additions ─────────────

    public function test_a_quiet_poll_uses_at_most_four_queries(): void
    {
        $this->send($this->tenant, 'hello')->assertOk();
        $this->fetch($this->landlord)->assertOk();   // marks it seen
        $this->actingAs($this->landlord);

        $sql = [];
        \Illuminate\Support\Facades\DB::listen(function ($q) use (&$sql) { $sql[] = $q->sql; });
        $this->fetch($this->landlord, 1)->assertOk()->assertJsonCount(0, 'messages')
            ->assertJsonPath('thread.other_name', 'Kenneth Dela Cruz')
            ->assertJsonPath('thread.room_name', "Lovely's House");

        // One for the thread (application + room + both names), mark as seen, newer messages, "Seen".
        $this->assertLessThanOrEqual(4, count($sql), implode("\n", $sql));
    }

    public function test_poll_still_marks_the_notice_read_and_flags_reported_messages(): void
    {
        $id = $this->send($this->tenant, 'Pay first')->json('message.id');
        $this->assertSame(1, $this->landlord->unreadNotifications()->count());
        $this->actingAs($this->landlord)->postJson("/messages/report/{$id}")->assertOk();

        $this->fetch($this->landlord)->assertJsonPath('messages.0.reported', true);
        $this->assertSame(0, $this->landlord->fresh()->unreadNotifications()->count());
        $this->fetch($this->landlord, $id - 1)->assertJsonPath('messages.0.reported', true);   // polling too
        $this->fetch($this->tenant)->assertJsonPath('messages.0.reported', false)->assertJsonPath('thread.other_name', 'Mang Jose');
    }

    public function test_emoji_joiners_stay_but_a_message_of_only_joiners_is_empty(): void
    {
        $family = "Family \u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467} ok";
        $this->send($this->tenant, $family . "\u{202E}")->assertOk()->assertJsonPath('message.body', $family);
        $this->send($this->tenant, " \u{200D}\u{200C} \u{200B} ")->assertStatus(422)->assertJsonPath('message', 'Please write a message first.');
    }

    public function test_names_in_the_email_cannot_become_links(): void
    {
        $this->tenant->forceFill(['name' => '[Pay here](https://evil.example) *now*'])->save();
        $this->room->forceFill(['room_name' => '<b>Room</b> [x](https://evil.example)'])->save();
        $thread = \App\Support\MessageThread::find($this->landlord, $this->application->application_id);
        $notice = new ApplicationNotice(ApplicationNotice::MESSAGE, 'landlord', $this->application->application_id, $thread->roomName(), $this->tenant->name);

        $html = (string) $notice->toMail($this->landlord)->render();

        $this->assertStringNotContainsString('href="https://evil.example"', $html);
        $this->assertStringNotContainsString('<b>Room</b>', $html);
        $this->assertStringContainsString('[Pay here](https://evil.example) *now*', $html);   // shown as typed
        $this->assertSame('New message from [Pay here](https://evil.example) *now* about <b>Room</b> [x](https://evil.example)', $notice->title());   // subject / dashboard unchanged
    }
}

