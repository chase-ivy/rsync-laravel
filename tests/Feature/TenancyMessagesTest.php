<?php

namespace Tests\Feature;

use App\Models\ApplicationMessage;
use App\Models\MessageReport;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\TenancyNotice;
use App\Support\MessageThread;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Round 2, chat: once a Verified applicant becomes a tenant, the application's conversation is read-only
 * ("Earlier messages") and a new one about the stay starts (application_messages.tenancy_id). It is open while
 * the contract is Active and read-only after Move out. Only the tenant and the room's owner.
 */
class TenancyMessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $landlord;

    private User $tenant;

    private Room $room;

    private RoomApplication $application;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 28)->setTime(9, 0));
        $this->landlord = $this->user('l@gmail.com', 'landlord', 'Nora Fernandez');
        $this->tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth Dela Cruz');
        $this->room = Room::create(['owner_id' => $this->landlord->user_id, 'room_name' => 'Black Room', 'price' => 5600, 'max_occupants' => 2, 'status' => 'Available', 'address' => '69 Upper Magsaysay Ave']);
        $this->application = RoomApplication::create(['user_id' => $this->tenant->user_id, 'room_id' => $this->room->room_id, 'status' => 'Verified', 'applied_at' => now()]);
    }

    private function user(string $email, string $role = 'tenant', ?string $name = null): User
    {
        $u = User::create(['name' => $name ?? ucfirst(strtok($email, '@')), 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->forceFill(['birthday' => '2005-03-01', 'contact_number' => '09171234567'])->save();
        $u->markEmailAsVerified();
        if ($u->isOwner()) $this->giveOwnerContractPolicy($u);

        return $u;
    }

    /** The landlord adds the Verified applicant to the room (the real request). */
    private function assign(): Tenancy
    {
        $this->actingAs($this->landlord)->postJson('/landlord/tenants/assign', [
            'room_id' => $this->room->room_id, 'user_id' => $this->tenant->user_id, 'start_date' => '2026-12-01', 'end_date' => '2027-01-01',
        ])->assertJsonPath('status', 'success');

        return Tenancy::latest('tenant_id')->firstOrFail();
    }

    private function sendApp(User $as, string $body)
    {
        return $this->actingAs($as)->postJson('/messages/' . $this->application->application_id, ['body' => $body]);
    }

    private function sendT(User $as, Tenancy $t, string $body)
    {
        return $this->actingAs($as)->postJson('/messages/tenancy/' . $t->tenant_id, ['body' => $body]);
    }

    private function fetchT(User $as, Tenancy $t, int $after = 0)
    {
        return $this->actingAs($as)->getJson('/messages/tenancy/' . $t->tenant_id . ($after ? '?after=' . $after : ''));
    }

    // ───────────── The application thread becomes read-only ─────────────

    public function test_assigning_links_the_application_and_archives_its_thread(): void
    {
        $this->sendApp($this->tenant, 'Is the room free in December?')->assertOk();
        $this->sendApp($this->landlord, 'Yes, from Dec 1.')->assertOk();

        $t = $this->assign();
        $this->assertSame($this->application->application_id, $t->application_id);

        // Both can still read it; nobody can write.
        foreach ([$this->tenant, $this->landlord] as $who) {
            $r = $this->actingAs($who)->getJson('/messages/' . $this->application->application_id)->assertOk()
                ->assertJsonPath('thread.archived', true)
                ->assertJsonPath('thread.can_read', true)
                ->assertJsonPath('thread.can_write', false)
                ->assertJsonPath('thread.title', 'Earlier messages')
                ->assertJsonPath('thread.current_id', 't' . $t->tenant_id)
                ->assertJsonCount(2, 'messages');
            $this->sendApp($who, 'one more')->assertStatus(409);
        }
        $this->actingAs($this->landlord)->getJson('/messages/' . $this->application->application_id)
            ->assertJsonPath('thread.closed_reason', "Messages from Kenneth's application. You can read them, but not reply here.");
        $this->assertSame(2, ApplicationMessage::count());
    }

    public function test_landlord_can_still_read_the_archive_even_if_the_application_was_rejected_later(): void
    {
        $this->sendApp($this->tenant, 'hello')->assertOk();
        $this->assign();
        $this->application->forceFill(['status' => 'Rejected'])->save();

        $this->actingAs($this->landlord)->getJson('/messages/' . $this->application->application_id)
            ->assertJsonPath('thread.can_read', true)->assertJsonCount(1, 'messages');
    }

    // ───────────── The contract thread ─────────────

    public function test_contract_thread_is_open_while_active_and_links_the_earlier_messages(): void
    {
        $t = $this->assign();

        // No earlier messages: no bar.
        $this->fetchT($this->landlord, $t)->assertOk()->assertJsonPath('thread.archive_id', null);

        $this->actingAs($this->tenant)->postJson('/messages/' . $this->application->application_id, ['body' => 'x'])->assertStatus(409);
        ApplicationMessage::create(['application_id' => $this->application->application_id, 'sender_id' => $this->tenant->user_id, 'body' => 'from before']);

        $this->sendT($this->tenant, $t, 'What time can I bring my things?')->assertOk()->assertJsonPath('message.mine', true);
        $this->sendT($this->landlord, $t, 'Anytime after 9 AM.')->assertOk();

        $r = $this->fetchT($this->tenant, $t)->assertOk()
            ->assertJsonPath('thread.kind', 'tenancy')
            ->assertJsonPath('thread.id', 't' . $t->tenant_id)
            ->assertJsonPath('thread.can_write', true)
            ->assertJsonPath('thread.archive_id', (string) $this->application->application_id)
            ->assertJsonPath('thread.subtitle', 'Landlord of Black Room · Dec 1, 2026 – Jan 1, 2027')
            ->assertJsonPath('thread.intro', 'You rent Black Room from Dec 1, 2026. Messages here go to Nora Fernandez.')
            ->assertJsonCount(2, 'messages');
        // Polls do not ask for the earlier messages again.
        $this->assertArrayNotHasKey('archive_id', $this->fetchT($this->tenant, $t, (int) $r->json('messages.1.id'))->json('thread'));

        $this->fetchT($this->landlord, $t)->assertJsonPath('thread.intro', 'Kenneth is your tenant of Black Room from Dec 1, 2026.')
            ->assertJsonPath('thread.subtitle', 'Tenant of Black Room · Dec 1, 2026 – Jan 1, 2027');

        // The two kinds stay apart.
        $this->assertSame(2, ApplicationMessage::where('tenancy_id', $t->tenant_id)->whereNull('application_id')->count());
        $this->actingAs($this->tenant)->getJson('/messages/' . $this->application->application_id)->assertJsonCount(1, 'messages');
    }

    public function test_after_move_out_the_thread_is_read_only_for_both(): void
    {
        $t = $this->assign();
        $this->sendT($this->tenant, $t, 'hello')->assertOk();

        $this->travelTo(now()->setDate(2026, 12, 12));
        $this->actingAs($this->landlord)->postJson('/landlord/tenants/remove', ['tenant_id' => $t->tenant_id])->assertJsonPath('status', 'removed');

        $this->sendT($this->tenant, $t, 'still there?')->assertStatus(409)
            ->assertJsonPath('message', 'This conversation closed when you moved out on Dec 12, 2026. You can still read it.');
        $this->sendT($this->landlord, $t, 'bye')->assertStatus(409);
        $this->fetchT($this->landlord, $t)->assertOk()->assertJsonPath('thread.can_read', true)->assertJsonPath('thread.can_write', false)
            ->assertJsonPath('thread.closed_reason', 'This conversation closed when Kenneth moved out on Dec 12, 2026. You can still read it.')
            ->assertJsonCount(1, 'messages');
    }

    public function test_only_the_tenant_and_the_rooms_owner(): void
    {
        $t = $this->assign();
        $this->sendT($this->tenant, $t, 'private')->assertOk();

        $otherLandlord = $this->user('o@gmail.com', 'landlord');
        $otherTenant = $this->user('x@gmail.com', 'tenant');
        $admin = $this->user('a@gmail.com', 'admin');
        $sublessor = $this->user('s@gmail.com', 'sublessor');
        foreach ([$otherLandlord, $otherTenant, $admin, $sublessor] as $who) {
            $this->actingAs($who)->getJson('/messages/tenancy/' . $t->tenant_id)->assertNotFound();
            $this->actingAs($who)->postJson('/messages/tenancy/' . $t->tenant_id, ['body' => 'hi'])->assertNotFound();
        }
        $this->actingAs($this->tenant)->getJson('/messages/tenancy/99999')->assertNotFound();
        $this->actingAs($this->tenant)->getJson('/messages/tenancy/abc')->assertNotFound();
        auth()->logout();
        $this->getJson('/messages/tenancy/' . $t->tenant_id)->assertUnauthorized();
        $this->assertSame(1, ApplicationMessage::count());

        // A sublessor who owns the room is "the landlord".
        $room2 = Room::create(['owner_id' => $sublessor->user_id, 'room_name' => 'Sub Room', 'price' => 1, 'max_occupants' => 1]);
        $t2 = Tenancy::create(['user_id' => $otherTenant->user_id, 'room_id' => $room2->room_id, 'start_date' => '2026-12-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $this->sendT($sublessor, $t2, 'welcome')->assertOk();
        $this->fetchT($otherTenant, $t2)->assertOk()->assertJsonCount(1, 'messages');
    }

    public function test_older_contracts_are_linked_to_the_verified_application(): void
    {
        // Made before the link existed.
        $t = Tenancy::create(['user_id' => $this->tenant->user_id, 'room_id' => $this->room->room_id, 'start_date' => '2026-12-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $this->assertNull($t->application_id);
        ApplicationMessage::create(['application_id' => $this->application->application_id, 'sender_id' => $this->tenant->user_id, 'body' => 'old']);

        // The application thread already counts as archived (same tenant and room).
        $this->actingAs($this->tenant)->getJson('/messages/' . $this->application->application_id)->assertJsonPath('thread.archived', true);

        // Opening the contract thread links it once.
        $this->fetchT($this->landlord, $t)->assertJsonPath('thread.archive_id', (string) $this->application->application_id);
        $this->assertSame($this->application->application_id, $t->fresh()->application_id);
    }

    public function test_the_migration_links_older_contracts(): void
    {
        $other = $this->user('m@gmail.com', 'tenant');
        $pendingApp = RoomApplication::create(['user_id' => $other->user_id, 'room_id' => $this->room->room_id, 'status' => 'Pending', 'applied_at' => now()]);
        $linked = Tenancy::create(['user_id' => $this->tenant->user_id, 'room_id' => $this->room->room_id, 'start_date' => '2026-12-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $notVerified = Tenancy::create(['user_id' => $other->user_id, 'room_id' => $this->room->room_id, 'start_date' => '2026-12-01', 'end_date' => '2027-01-01', 'status' => 'Active']);

        (require base_path('database/migrations/2026_11_30_100000_add_tenancy_messages.php'))->up();   // safe to run again

        $this->assertSame($this->application->application_id, $linked->fresh()->application_id);
        $this->assertNull($notVerified->fresh()->application_id);
        $this->assertSame('Pending', $pendingApp->fresh()->status);
    }

    public function test_a_message_belongs_to_exactly_one_thread(): void
    {
        $t = $this->assign();
        $this->expectException(\InvalidArgumentException::class);
        ApplicationMessage::create(['application_id' => $this->application->application_id, 'tenancy_id' => $t->tenant_id, 'sender_id' => $this->tenant->user_id, 'body' => 'both']);
    }

    // ───────────── Notices, reports, badges ─────────────

    public function test_notices_without_the_text_one_per_conversation_and_emails_throttled(): void
    {
        $t = $this->assign();
        $mails = new \ArrayObject();
        $bodies = [];
        Event::listen(NotificationSent::class, function (NotificationSent $e) use ($mails, &$bodies) {
            if ($e->channel === 'mail' && $e->notification instanceof TenancyNotice) {
                $mails[] = $e;
                $bodies[] = (string) $e->notification->toMail($e->notifiable)->render();
            }
        });

        $this->sendT($this->tenant, $t, 'The faucet secret 0999')->assertOk();
        $this->sendT($this->tenant, $t, 'and the door')->assertOk();
        $n = $this->landlord->unreadNotifications()->where('type', TenancyNotice::class)->get();
        $this->assertCount(1, $n);
        $this->assertSame('New message from Kenneth Dela Cruz about Black Room', $n[0]->data['title']);
        $this->assertSame(route('landlord.tenants') . '?chat=t' . $t->tenant_id . '#tenancy-' . $t->tenant_id, $n[0]->data['url']);
        $this->assertStringNotContainsString('faucet', $n[0]->data['message']);
        $this->assertCount(1, $mails);
        $this->assertStringNotContainsString('0999', $bodies[0]);

        // Opening the conversation reads the notice.
        $this->fetchT($this->landlord, $t);
        $this->assertSame(0, $this->landlord->unreadNotifications()->where('type', TenancyNotice::class)->count());

        // The tenant's notice opens My room.
        $this->sendT($this->landlord, $t, 'ok')->assertOk();
        $this->assertSame(route('tenant.dashboard') . '?chat=t' . $t->tenant_id, $this->tenant->unreadNotifications()->where('type', TenancyNotice::class)->first()->data['url']);
    }

    public function test_reports_and_the_admin_list_work_for_contract_messages(): void
    {
        $t = $this->assign();
        $id = $this->sendT($this->tenant, $t, 'rude words')->json('message.id');

        $this->actingAs($this->tenant)->postJson('/messages/report/' . $id)->assertStatus(403);   // my own
        $this->actingAs($this->user('o@gmail.com', 'landlord'))->postJson('/messages/report/' . $id)->assertNotFound();
        $this->actingAs($this->landlord)->postJson('/messages/report/' . $id, ['reason' => 'rude'])->assertOk();
        $this->assertSame(1, MessageReport::count());
        $this->fetchT($this->landlord, $t)->assertJsonPath('messages.0.reported', true);

        $this->actingAs($this->user('a@gmail.com', 'admin'))->get('/admin/messages')->assertOk()
            ->assertSee('rude words')->assertSee('Black Room (tenant)');
    }

    public function test_badges_on_the_tenants_page_and_the_tenant_dashboard(): void
    {
        $this->sendApp($this->tenant, 'before')->assertOk();
        $t = $this->assign();
        $this->sendT($this->tenant, $t, 'one')->assertOk();
        $this->sendT($this->tenant, $t, 'two')->assertOk();
        $this->sendT($this->landlord, $t, 'hi')->assertOk();

        $this->actingAs($this->landlord)->get('/landlord/tenants')->assertOk()
            ->assertSee('data-chat="t' . $t->tenant_id . '"', false)
            ->assertSee('2 new<span class="chat-sr"> messages</span>', false);

        // My room: the contract's conversation.
        $page = $this->actingAs($this->tenant)->get('/tenant/dashboard')->assertOk();
        $page->assertSee('data-chat="t' . $t->tenant_id . '"', false)
            ->assertSeeInOrder(['Message landlord', '1 new<span class="chat-sr"> message</span>'], false);
        $this->assertSame(1, substr_count($page->getContent(), '>Message landlord<'));
        // Applications: the application card, whose old conversation is only to read now.
        $apps = $this->actingAs($this->tenant)->get('/tenant/applications')->assertOk();
        $apps->assertSee('data-chat="' . $this->application->application_id . '"', false)
            ->assertSeeInOrder(['data-chat="' . $this->application->application_id . '"', 'Read messages'], false)
            ->assertSee('You rent this room now.')->assertDontSee('data-cancel-form', false)->assertDontSee('Ask to see the room');
        $this->assertStringNotContainsString('>Message landlord<', $apps->getContent());

        $this->assertSame([$t->tenant_id => 2], MessageThread::unreadCounts($this->landlord, [$t->tenant_id], true, MessageThread::TENANCY));
    }
}
