<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\ApplicationNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Option C "Viewing request": the Apply window (answers, viewing time, consent), what landlords see and when,
 * the valid ID rule, cancelling, confirming / changing viewing times, and the notices for each step.
 */
class ApplicationViewingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 24)->setTime(9, 0));   // a Tuesday morning in Baguio
    }

    private function user(string $email, string $role = 'tenant', ?string $name = null, array $extra = []): User
    {
        $u = User::create(['name' => $name ?? ucfirst(strtok($email, '@')), 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->forceFill(['birthday' => '2005-03-01', 'contact_number' => '09171234567'] + $extra)->save();
        $u->markEmailAsVerified();

        return $u;
    }

    private function room(User $owner, string $name = 'Pine Loft 2', int $max = 4): Room
    {
        return Room::create(['owner_id' => $owner->user_id, 'room_name' => $name, 'price' => 2500, 'max_occupants' => $max, 'status' => 'Available', 'address' => '33 Pinsao Rd, Baguio']);
    }

    private function app(User $tenant, Room $room, string $status = 'Pending', array $extra = []): RoomApplication
    {
        return RoomApplication::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'status' => $status, 'applied_at' => now()] + $extra);
    }

    private function answers(array $overrides = []): array
    {
        return array_merge([
            'move_in_date' => '2026-12-01', 'stay_length' => 'school_year', 'people_count' => '1', 'contact_pref' => 'text',
            'note' => '2nd year nursing student at SLU.', 'viewing_date' => '2026-11-28', 'viewing_time' => '10:00',
        ], $overrides);
    }

    private function list(User $landlord, Room $room)
    {
        return $this->actingAs($landlord)->post('/landlord/rooms/applicants', ['room_id' => $room->room_id]);
    }

    // ───────────── Apply ─────────────

    public function test_apply_with_all_answers_saves_them_and_asks_for_a_viewing(): void
    {
        Notification::fake();
        $landlord = $this->user('l@gmail.com', 'landlord', 'Mang Jose');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth Dela Cruz');

        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $room->room_id] + $this->answers())
            ->assertExactJson(['status' => 'success', 'message' => 'Application submitted successfully']);

        $a = RoomApplication::first();
        $this->assertSame('Pending', $a->status);
        $this->assertSame('2026-12-01', $a->move_in_date->toDateString());
        $this->assertSame('school_year', $a->stay_length);
        $this->assertSame(1, $a->people_count);
        $this->assertSame('text', $a->contact_pref);
        $this->assertSame('2nd year nursing student at SLU.', $a->note);
        $this->assertSame('2026-11-28 10:00', $a->viewing_at->format('Y-m-d H:i'));
        $this->assertSame('requested', $a->viewing_status);
        $this->assertSame('tenant', $a->viewing_proposed_by);

        Notification::assertSentTo($landlord, ApplicationNotice::class, fn (ApplicationNotice $n, array $ch) => $n->kind === ApplicationNotice::APPLIED
            && $ch === ['database'] && str_contains($n->sentence(), 'Kenneth Dela Cruz applied for Pine Loft 2') && str_contains($n->sentence(), 'Sat, Nov 28 · 10:00 AM'));
        Notification::assertSentTo($landlord, ApplicationNotice::class, fn (ApplicationNotice $n, array $ch) => $ch === ['mail']);   // after the response
        Notification::assertNotSentTo($tenant, ApplicationNotice::class);
    }

    public function test_apply_without_answers_still_works(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $this->actingAs($this->user('k@gmail.com'))->post('/rooms/apply', ['room_id' => $room->room_id])->assertJsonPath('status', 'success');

        $a = RoomApplication::first();
        $this->assertNull($a->move_in_date);
        $this->assertNull($a->viewing_at);
        $this->assertNull($a->viewing_status);
    }

    public function test_apply_checks_every_answer_with_plain_messages(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'), 'Small room', 2);
        $tenant = $this->user('k@gmail.com');
        $cases = [
            [['move_in_date' => '2026-11-01'], 'move_in_date', 'The move-in date can\'t be in the past.'],
            [['move_in_date' => '2026-02-30'], 'move_in_date', 'Please choose a real move-in date.'],
            [['move_in_date' => '2028-01-01'], 'move_in_date', 'Please choose a move-in date within the next year.'],
            [['stay_length' => 'forever'], 'stay_length', 'Please choose how long you will stay.'],
            [['people_count' => '3'], 'people_count', 'This room is for up to 2 people.'],
            [['people_count' => '0'], 'people_count', 'Please enter how many people will live in the room, including you.'],
            [['contact_pref' => 'telegram'], 'contact_pref', 'Please choose the best way to reach you.'],
            [['note' => str_repeat('a', 501)], 'note', 'Please keep your note to 500 characters or fewer.'],
            [['viewing_time' => ''], 'viewing', 'Please choose a time too, or leave the day empty.'],
            [['viewing_date' => ''], 'viewing', 'Please choose the day too, or leave the time empty.'],
            [['viewing_date' => '2026-11-23'], 'viewing', 'That time has already passed. Please choose a later time.'],
            [['viewing_date' => '2026-12-30'], 'viewing', 'Please choose a day within the next 30 days.'],
            [['viewing_time' => '03:00'], 'viewing', 'Please choose a time between 7:00 AM and 8:00 PM.'],
            [['viewing_time' => '25:00'], 'viewing', 'Please choose a real day and time.'],
        ];
        foreach ($cases as [$bad, $field, $message]) {
            $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $room->room_id] + $this->answers($bad))
                ->assertJsonPath('status', 'error')
                ->assertJsonPath("errors.{$field}", $message)
                ->assertJsonPath('message', $message);
        }
        $this->assertSame(0, RoomApplication::count());
    }

    public function test_note_is_kept_as_plain_text(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $this->actingAs($this->user('k@gmail.com'))->post('/rooms/apply', ['room_id' => $room->room_id, 'note' => "  Hi\x07 po!\r\nI don't smoke.  "]);

        $this->assertSame("Hi po!\nI don't smoke.", RoomApplication::first()->note);
    }

    public function test_existing_rules_still_apply(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com');
        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $room->room_id] + $this->answers());
        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $room->room_id] + $this->answers())
            ->assertExactJson(['status' => 'error', 'message' => 'You already applied for this room']);

        $other = $this->room($landlord, 'Room 2');
        Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $other->room_id, 'start_date' => '2026-11-01', 'end_date' => '2027-05-01', 'status' => 'Active']);
        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $this->room($landlord, 'Room 3')->room_id] + $this->answers())
            ->assertJsonPath('status', 'success');   // Phase B: one account may rent several rooms
        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $other->room_id] + $this->answers())
            ->assertJsonPath('message', 'You already rent this room.');
    }

    // ───────────── The Apply window: consent with the real details ─────────────

    public function test_apply_window_lists_the_real_details_the_landlord_will_see(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth Dela Cruz', ['social_media_url' => 'https://facebook.com/kenneth.dc', 'contact_number' => '09171234567']);

        $page = $this->actingAs($tenant)->get('/rooms/' . $room->room_id)->assertOk();
        $page->assertSee('id="applyDialog"', false)
            ->assertSee('Shared with the landlord of this room only:')
            ->assertSee('Name: Kenneth Dela Cruz')
            ->assertSee('Age: 21')
            ->assertSee('Phone: 09171234567')
            ->assertSee('Email: k@gmail.com')
            ->assertSee('https://facebook.com/kenneth.dc')
            ->assertSee('Change your details')
            ->assertSee('href="' . route('account') . '"', false)
            ->assertSee("Don't write ID numbers here.", false)
            ->assertSee('name="viewing_date"', false)
            ->assertSee('value="messenger"', false)   // Messenger only with a Facebook link
            ->assertDontSee('Your valid ID (the landlord can open it)')
            ->assertDontSee("confirm('Apply", false);

        // The room lists have the same window.
        $this->get('/rooms')->assertSee('id="applyDialog"', false)->assertSee('Name: Kenneth Dela Cruz');
    }

    public function test_apply_window_without_a_facebook_link_or_with_an_id(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth', ['valid_id' => 'id.jpg']);

        $this->actingAs($tenant)->get('/rooms/' . $room->room_id)
            ->assertDontSee('value="messenger"', false)
            ->assertDontSee('Facebook:')
            ->assertSee('Your valid ID (the landlord can open it)');
    }

    public function test_apply_window_asks_to_complete_details_or_verify_email_first(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $tenant = $this->user('k@gmail.com');
        $tenant->forceFill(['contact_number' => null])->save();

        $this->actingAs($tenant)->get('/rooms/' . $room->room_id)
            ->assertSee('Please complete your details first.')
            ->assertSee('Go to my Account page')
            ->assertDontSee('name="move_in_date"', false);

        $tenant->forceFill(['contact_number' => '09171234567', 'email_verified_at' => null])->save();
        $this->actingAs($tenant)->get('/rooms/' . $room->room_id)
            ->assertSee('Please verify your email first.')
            ->assertDontSee('name="move_in_date"', false);
    }

    public function test_only_tenants_get_the_apply_window(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);

        $this->get('/rooms/' . $room->room_id)->assertDontSee('id="applyDialog"', false);
        $this->actingAs($landlord)->get('/rooms/' . $room->room_id)->assertDontSee('id="applyDialog"', false);
        $this->actingAs($landlord)->get('/rooms')->assertDontSee('id="applyDialog"', false);
    }

    // ───────────── What the landlord sees ─────────────

    public function test_landlord_sees_contact_answers_and_viewing_for_open_applications_of_own_rooms(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth Dela Cruz', ['social_media_url' => 'https://facebook.com/kenneth.dc', 'valid_id' => 'id.jpg', 'emergency_contact_number' => '09998887777']);
        $this->app($tenant, $room, 'Pending', ['move_in_date' => '2026-12-01', 'stay_length' => 'school_year', 'people_count' => 1, 'contact_pref' => 'text', 'note' => 'I don\'t smoke.',
            'viewing_at' => '2026-11-28 10:00:00', 'viewing_status' => 'requested', 'viewing_proposed_by' => 'tenant']);

        $res = $this->list($landlord, $room)->assertOk()
            ->assertJsonPath('0.name', 'Kenneth Dela Cruz')
            ->assertJsonPath('0.age', 21)
            ->assertJsonPath('0.status_word', 'Waiting')
            ->assertJsonPath('0.contact.phone', '09171234567')
            ->assertJsonPath('0.contact.tel', 'tel:09171234567')
            ->assertJsonPath('0.contact.sms', 'sms:09171234567')
            ->assertJsonPath('0.contact.mailto', 'mailto:k@gmail.com')
            ->assertJsonPath('0.contact.facebook', 'https://facebook.com/kenneth.dc')
            ->assertJsonPath('0.contact.valid_id_url', route('account.valid-id.show', $tenant->user_id))
            ->assertJsonPath('0.contact.pref', 'text')
            ->assertJsonPath('0.details.stay_words', '1 school year')
            ->assertJsonPath('0.details.people_words', '1 person')
            ->assertJsonPath('0.viewing.words', 'Sat, Nov 28 · 10:00 AM')
            ->assertJsonPath('0.viewing.needs_answer', true);
        $card = $res->json('0.card');
        $this->assertStringContainsString('href="tel:09171234567"', $card);
        $this->assertStringContainsString('href="sms:09171234567"', $card);
        $this->assertStringContainsString('btn btn-dark is-pref', $card);   // Text is the preferred button
        $this->assertStringContainsString('Wants to see the room: Sat, Nov 28 · 10:00 AM', $card);
        $this->assertStringContainsString('data-v-confirm=', $card);
        $this->assertStringContainsString('View valid ID', $card);
        // Never: birthday, emergency contact.
        $this->assertStringNotContainsString('2005-03-01', $res->getContent());
        $this->assertStringNotContainsString('09998887777', $res->getContent());

        $this->actingAs($landlord)->get('/landlord/applicants')->assertOk()
            ->assertSee('href="tel:09171234567"', false)
            ->assertSee('href="mailto:k@gmail.com"', false)
            ->assertSee('Facebook profile')
            ->assertSee('Prefers text')
            ->assertSee('I don&#039;t smoke.', false)
            ->assertSee('Move in Dec 1, 2026 · 1 school year · 1 person')
            ->assertSee('Sat, Nov 28 · 10:00 AM')
            ->assertSee('Asked by Kenneth');
    }

    public function test_rejected_and_cancelled_hide_contact_details(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $rejected = $this->user('rej@gmail.com', 'tenant', 'Joshua Ramos', ['contact_number' => '09170000001']);
        $cancelled = $this->user('can@gmail.com', 'tenant', 'Ana Cruz', ['contact_number' => '09170000002']);
        $this->app($rejected, $room, 'Rejected', ['note' => 'secret note', 'viewing_at' => '2026-11-28 10:00:00', 'viewing_status' => 'requested', 'viewing_proposed_by' => 'tenant']);
        $this->app($cancelled, $room, 'Cancelled', ['note' => 'other note']);

        $res = $this->list($landlord, $room);
        foreach ([0, 1] as $i) {
            $res->assertJsonPath("{$i}.contact", null)->assertJsonPath("{$i}.details", null)->assertJsonPath("{$i}.viewing", null);
        }
        $body = $res->getContent();
        foreach (['09170000001', '09170000002', 'rej@gmail.com', 'can@gmail.com', 'secret note', 'other note', 'Nov 28'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $body);
        }
        $this->assertStringContainsString('Contact details are hidden because you rejected this application.', $body);
        $this->assertStringContainsString('Contact details are hidden because they cancelled this application.', $body);

        $page = $this->actingAs($landlord)->get('/landlord/applicants')->assertOk()
            ->assertSee('Joshua Ramos')->assertSee('Ana Cruz')->assertSee('Cancelled')
            ->assertSee('Contact details are hidden because you rejected this application.')
            ->getContent();
        foreach (['09170000001', '09170000002', 'rej@gmail.com', 'secret note'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $page);
        }
    }

    public function test_landlord_sees_nothing_of_other_landlords_rooms(): void
    {
        $me = $this->user('me@gmail.com', 'landlord');
        $other = $this->user('o@gmail.com', 'landlord');
        $theirs = $this->room($other, 'Their room');
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth', ['contact_number' => '09175550000']);
        $app = $this->app($tenant, $theirs);

        $this->list($me, $theirs)->assertExactJson([]);
        $this->actingAs($me)->get('/landlord/applicants')->assertDontSee('09175550000')->assertDontSee('Kenneth');
        $this->actingAs($me)->post('/landlord/applications/viewing/propose', ['application_id' => $app->application_id, 'viewing_date' => '2026-11-28', 'viewing_time' => '10:00'])
            ->assertExactJson(['status' => 'error', 'message' => 'Application not found']);
    }

    public function test_user_text_is_escaped(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('x@gmail.com', 'tenant', '<script>alert(1)</script>', ['social_media_url' => 'javascript:alert(1)']);
        $this->app($tenant, $room, 'Pending', ['note' => '<img src=x onerror=alert(2)>']);

        $card = $this->list($landlord, $room)->json('0.card');
        $this->assertStringNotContainsString('<script>alert(1)</script>', $card);
        $this->assertStringNotContainsString('<img src=x', $card);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(2)&gt;', $card);
        $this->assertStringNotContainsString('javascript:', $card);   // not a web link: not shown

        $page = $this->actingAs($landlord)->get('/landlord/applicants')->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $page);
        $this->assertStringNotContainsString('<img src=x', $page);
        $this->assertStringNotContainsString('javascript:alert', $page);
    }

    // ───────────── Valid ID: only while the application is open, or while renting ─────────────

    public function test_valid_id_is_visible_only_with_an_open_application_or_a_current_contract(): void
    {
        Storage::fake('local');
        $tenant = $this->user('k@gmail.com');
        $this->actingAs($tenant)->post('/account/valid-id', ['valid_id' => UploadedFile::fake()->image('id.jpg')]);
        $url = '/account/valid-id/' . $tenant->user_id;
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);

        $this->actingAs($landlord)->get($url)->assertForbidden();   // no application

        $app = $this->app($tenant, $room, 'Pending');
        $this->actingAs($landlord)->get($url)->assertOk();
        $app->update(['status' => 'Verified']);
        $this->actingAs($landlord)->get($url)->assertOk();
        $app->update(['status' => 'Rejected']);
        $this->actingAs($landlord)->get($url)->assertForbidden();
        $app->update(['status' => 'Cancelled']);
        $this->actingAs($landlord)->get($url)->assertForbidden();

        // Renting now: visible, even with the application closed. Contract ended: hidden.
        $t = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-11-01', 'end_date' => '2027-05-01', 'status' => 'Active']);
        $this->actingAs($landlord)->get($url)->assertOk();
        $t->update(['status' => 'Left']);
        $this->actingAs($landlord)->get($url)->assertForbidden();

        // An open application to SOMEONE ELSE's room gives this landlord nothing.
        $this->app($tenant, $this->room($this->user('o@gmail.com', 'landlord'), 'Other'), 'Pending');
        $this->actingAs($landlord)->get($url)->assertForbidden();
        $this->actingAs($tenant)->get($url)->assertOk();
    }

    // ───────────── Cancel ─────────────

    public function test_tenant_can_cancel_and_the_landlord_is_told(): void
    {
        Notification::fake();
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth');
        $app = $this->app($tenant, $room);

        $this->actingAs($tenant)->get('/tenant/applications')->assertSee('Cancel application')->assertSee('data-cancel-form', false);
        $this->actingAs($tenant)->post(route('tenant.applications.cancel', $app->application_id))
            ->assertRedirect(route('tenant.applications'))
            ->assertSessionHas('msg', 'Your application for Pine Loft 2 was cancelled. The landlord can no longer see your contact details for it.');

        $this->assertSame('Cancelled', $app->fresh()->status);
        Notification::assertSentTo($landlord, ApplicationNotice::class, fn (ApplicationNotice $n, array $ch) => $n->kind === ApplicationNotice::CANCELLED && $ch === ['database']
            && $n->sentence() === 'Kenneth cancelled their application for Pine Loft 2.');

        // Closed now: no second cancel, the landlord can't verify it, and it no longer counts as waiting.
        $this->actingAs($tenant)->post(route('tenant.applications.cancel', $app->application_id))->assertSessionHas('msg', 'err:This application is already closed.');
        $this->actingAs($landlord)->post('/landlord/applications/verify', ['application_id' => $app->application_id, 'room_id' => $room->room_id])
            ->assertExactJson(['status' => 'error', 'message' => 'The tenant cancelled this application.']);
        $this->actingAs($landlord)->get('/landlord/dashboard')->assertSee('0 applicants waiting');
        $this->actingAs($tenant)->get('/tenant/applications')->assertSee('You cancelled this application.')->assertDontSee('data-cancel-form', false);
    }

    public function test_tenant_can_apply_again_after_cancelling(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $tenant = $this->user('k@gmail.com');
        $app = $this->app($tenant, $room, 'Cancelled', ['note' => 'old', 'viewing_at' => '2026-11-25 10:00:00', 'viewing_status' => 'confirmed', 'viewing_proposed_by' => 'tenant']);

        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $room->room_id, 'note' => 'new'])->assertJsonPath('status', 'success');

        $this->assertSame(1, RoomApplication::count());
        $app->refresh();
        $this->assertSame('Pending', $app->status);
        $this->assertSame('new', $app->note);
        $this->assertNull($app->viewing_at);
        $this->assertNull($app->viewing_status);
    }

    public function test_cancel_only_own_applications(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $app = $this->app($this->user('k@gmail.com'), $room);

        $this->actingAs($this->user('other@gmail.com'))->post(route('tenant.applications.cancel', $app->application_id))->assertNotFound();
        $this->actingAs($this->user('l2@gmail.com', 'landlord'))->post(route('tenant.applications.cancel', $app->application_id))->assertRedirect(route('login'));
        $this->assertSame('Pending', $app->fresh()->status);
    }

    // ───────────── Viewing: confirm / pick another time ─────────────

    public function test_landlord_confirms_the_time_the_tenant_asked_for(): void
    {
        Notification::fake();
        $landlord = $this->user('l@gmail.com', 'landlord', 'Mang Jose');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com');
        $app = $this->app($tenant, $room, 'Pending', ['viewing_at' => '2026-11-28 10:00:00', 'viewing_status' => 'requested', 'viewing_proposed_by' => 'tenant']);

        $this->actingAs($landlord)->post('/landlord/applications/viewing/confirm', ['application_id' => $app->application_id])->assertExactJson(['status' => 'success']);

        $this->assertSame('confirmed', $app->fresh()->viewing_status);
        Notification::assertSentTo($tenant, ApplicationNotice::class, fn (ApplicationNotice $n, array $ch) => $n->kind === ApplicationNotice::VIEWING_CONFIRMED && $ch === ['database']
            && $n->sentence() === 'Mang Jose confirmed the viewing of Pine Loft 2 on Sat, Nov 28 · 10:00 AM. Place: 33 Pinsao Rd, Baguio.'
            && $n->url() === route('tenant.applications') . '#application-' . $app->application_id);

        $this->actingAs($landlord)->post('/landlord/applications/viewing/confirm', ['application_id' => $app->application_id])
            ->assertExactJson(['status' => 'error', 'message' => 'This viewing time is already confirmed.']);
        $this->actingAs($tenant)->get('/tenant/applications')->assertSee('Viewing set: Sat, Nov 28 · 10:00 AM')->assertSee('33 Pinsao Rd, Baguio');
    }

    public function test_landlord_picks_another_time_and_the_tenant_accepts_it(): void
    {
        Notification::fake();
        $landlord = $this->user('l@gmail.com', 'landlord', 'Mang Jose');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth');
        $app = $this->app($tenant, $room, 'Pending', ['viewing_at' => '2026-11-28 10:00:00', 'viewing_status' => 'requested', 'viewing_proposed_by' => 'tenant']);

        $this->actingAs($landlord)->post('/landlord/applications/viewing/propose', ['application_id' => $app->application_id, 'viewing_date' => '2026-11-27', 'viewing_time' => '16:00'])
            ->assertExactJson(['status' => 'success']);
        $app->refresh();
        $this->assertSame('2026-11-27 16:00', $app->viewing_at->format('Y-m-d H:i'));
        $this->assertSame('changed', $app->viewing_status);
        $this->assertSame('landlord', $app->viewing_proposed_by);
        Notification::assertSentTo($tenant, ApplicationNotice::class, fn (ApplicationNotice $n) => $n->kind === ApplicationNotice::VIEWING_PROPOSED
            && str_contains($n->sentence(), 'Mang Jose suggested Fri, Nov 27 · 4:00 PM for you to see Pine Loft 2. Please accept this time'));

        // The landlord can't confirm their own suggestion; the tenant sees it and can accept it.
        $this->actingAs($landlord)->post('/landlord/applications/viewing/confirm', ['application_id' => $app->application_id])
            ->assertExactJson(['status' => 'error', 'message' => 'You suggested this time. The tenant needs to confirm it.']);
        $this->actingAs($tenant)->get('/tenant/applications')->assertSee('The landlord suggests: Fri, Nov 27 · 4:00 PM')->assertSee('Accept this time');
        // My room lists it under Needs your attention, with a button to the application.
        $this->actingAs($tenant)->get('/tenant/dashboard')->assertSee('The landlord suggests a viewing time')
            ->assertSee('href="' . route('tenant.applications') . '#application-' . $app->application_id . '"', false);

        $this->actingAs($tenant)->post(route('tenant.applications.viewing.accept', $app->application_id))
            ->assertSessionHas('msg', 'Viewing confirmed: Fri, Nov 27 · 4:00 PM. The landlord was told.');
        $this->assertSame('confirmed', $app->fresh()->viewing_status);
        Notification::assertSentTo($landlord, ApplicationNotice::class, fn (ApplicationNotice $n) => $n->kind === ApplicationNotice::VIEWING_CONFIRMED
            && $n->url() === route('landlord.applicants') . '#app-' . $app->application_id);
    }

    public function test_tenant_can_ask_for_another_time_but_not_confirm_their_own(): void
    {
        Notification::fake();
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth');
        $app = $this->app($tenant, $room, 'Pending', ['viewing_at' => '2026-11-28 10:00:00', 'viewing_status' => 'requested', 'viewing_proposed_by' => 'tenant']);

        $this->actingAs($tenant)->post(route('tenant.applications.viewing.accept', $app->application_id))
            ->assertSessionHas('msg', 'err:There is no new viewing time from the landlord to accept.');
        $this->assertSame('requested', $app->fresh()->viewing_status);

        $this->actingAs($tenant)->post(route('tenant.applications.viewing.propose', $app->application_id), ['viewing_date' => '2026-11-29', 'viewing_time' => '09:30'])
            ->assertSessionHas('msg', 'You asked to see the room on Sun, Nov 29 · 9:30 AM. The landlord will confirm or pick another time.');
        $app->refresh();
        $this->assertSame('changed', $app->viewing_status);
        $this->assertSame('tenant', $app->viewing_proposed_by);
        Notification::assertSentTo($landlord, ApplicationNotice::class, fn (ApplicationNotice $n) => $n->kind === ApplicationNotice::VIEWING_PROPOSED);

        // Past time, or half filled: refused, and the window opens again.
        $this->actingAs($tenant)->post(route('tenant.applications.viewing.propose', $app->application_id), ['viewing_date' => '2026-11-20', 'viewing_time' => '10:00'])
            ->assertSessionHas('msg', 'err:That time has already passed. Please choose a later time.')
            ->assertSessionHas('viewing_reopen', $app->application_id);
        $this->actingAs($tenant)->post(route('tenant.applications.viewing.propose', $app->application_id), ['viewing_date' => '2026-11-29'])
            ->assertSessionHas('msg', 'err:Please choose a time too, or leave the day empty.');

        // The landlord now sees the new time and can confirm it.
        $this->actingAs($landlord)->post('/landlord/applications/viewing/confirm', ['application_id' => $app->application_id])->assertExactJson(['status' => 'success']);
    }

    public function test_viewing_actions_check_who_and_when(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com');
        $app = $this->app($tenant, $room, 'Pending', ['viewing_at' => '2026-11-28 10:00:00', 'viewing_status' => 'requested', 'viewing_proposed_by' => 'tenant']);

        // Tenants can't use the landlord addresses, and landlords can't use the tenant ones.
        $this->actingAs($tenant)->post('/landlord/applications/viewing/confirm', ['application_id' => $app->application_id])->assertRedirect(route('login'));
        $this->actingAs($landlord)->post(route('tenant.applications.viewing.accept', $app->application_id))->assertRedirect(route('login'));
        // Another tenant can't touch it.
        $this->actingAs($this->user('o@gmail.com'))->post(route('tenant.applications.viewing.propose', $app->application_id), ['viewing_date' => '2026-11-29', 'viewing_time' => '10:00'])->assertNotFound();
        $this->assertSame('requested', $app->fresh()->viewing_status);

        // Landlord: a time is required, rules as for tenants.
        $this->actingAs($landlord)->post('/landlord/applications/viewing/propose', ['application_id' => $app->application_id])
            ->assertExactJson(['status' => 'error', 'message' => 'Please choose a day and a time.']);

        // A time that passed can't be confirmed.
        $this->travelTo(now()->setDate(2026, 11, 29));
        $this->actingAs($landlord)->post('/landlord/applications/viewing/confirm', ['application_id' => $app->application_id])
            ->assertExactJson(['status' => 'error', 'message' => 'That time has already passed. Please pick another time.']);

        // Closed applications: nothing to change.
        $app->update(['status' => 'Rejected']);
        $this->actingAs($landlord)->post('/landlord/applications/viewing/propose', ['application_id' => $app->application_id, 'viewing_date' => '2026-12-01', 'viewing_time' => '10:00'])
            ->assertExactJson(['status' => 'error', 'message' => 'This application is closed, so you can\'t set a viewing time.']);
        $this->actingAs($tenant)->post(route('tenant.applications.viewing.propose', $app->application_id), ['viewing_date' => '2026-12-01', 'viewing_time' => '10:00'])
            ->assertSessionHas('msg', 'err:This application is closed.');
    }

    public function test_landlord_can_suggest_a_time_when_none_was_asked(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $app = $this->app($this->user('k@gmail.com'), $room);

        $this->list($landlord, $room)->assertJsonPath('0.viewing', null);
        $this->assertStringContainsString('Suggest a time', $this->list($landlord, $room)->json('0.card'));
        $this->actingAs($landlord)->post('/landlord/applications/viewing/propose', ['application_id' => $app->application_id, 'viewing_date' => '2026-11-26', 'viewing_time' => '14:00'])
            ->assertExactJson(['status' => 'success']);
        $this->assertSame('requested', $app->fresh()->viewing_status);
        $this->assertSame('landlord', $app->fresh()->viewing_proposed_by);
    }

    // ───────────── Notices ─────────────

    public function test_verify_and_reject_tell_the_tenant_once(): void
    {
        Notification::fake();
        $landlord = $this->user('l@gmail.com', 'landlord', 'Mang Jose');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com');
        $other = $this->user('o@gmail.com');
        $a = $this->app($tenant, $room);
        $b = $this->app($other, $room);

        $this->actingAs($landlord)->post('/landlord/applications/verify', ['application_id' => $a->application_id, 'room_id' => $room->room_id])->assertExactJson(['status' => 'success']);
        $this->actingAs($landlord)->post('/landlord/applications/verify', ['application_id' => $a->application_id, 'room_id' => $room->room_id])->assertExactJson(['status' => 'success']);
        $this->actingAs($landlord)->post('/landlord/applications/reject', ['application_id' => $b->application_id, 'room_id' => $room->room_id])->assertExactJson(['status' => 'success']);

        Notification::assertSentToTimes($tenant, ApplicationNotice::class, 2);   // database + mail, once
        Notification::assertSentTo($tenant, ApplicationNotice::class, fn (ApplicationNotice $n) => $n->kind === ApplicationNotice::VERIFIED
            && $n->title() === 'Your application for Pine Loft 2 was verified');
        Notification::assertSentTo($other, ApplicationNotice::class, fn (ApplicationNotice $n) => $n->kind === ApplicationNotice::REJECTED
            && $n->sentence() === 'Mang Jose rejected your application for Pine Loft 2. You can apply for other rooms.');
    }

    public function test_email_content_has_no_contact_details(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord', 'Mang Jose');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com', 'tenant', 'Kenneth', ['contact_number' => '09171112222']);
        $app = $this->app($tenant, $room, 'Pending', ['note' => 'my secret note', 'viewing_at' => '2026-11-28 10:00:00', 'viewing_status' => 'requested', 'viewing_proposed_by' => 'tenant']);

        $mail = (new ApplicationNotice(ApplicationNotice::APPLIED, 'landlord', $app->application_id, 'Pine Loft 2', 'Kenneth', $app->viewingWords()))->toMail($landlord);
        $this->assertSame('New application for Pine Loft 2', $mail->subject);
        $this->assertSame(route('landlord.applicants') . '#app-' . $app->application_id, $mail->actionUrl);
        $html = (string) $mail->render();
        $this->assertStringNotContainsString('09171112222', $html);
        $this->assertStringNotContainsString('my secret note', $html);
    }

    public function test_failed_email_never_breaks_the_action(): void
    {
        $this->app->make(ChannelManager::class)->extend('mail', fn () => new class {
            public function send($notifiable, $notification) { throw new RuntimeException('mail down'); }
        });
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com');

        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $room->room_id] + $this->answers())->assertJsonPath('status', 'success');
        $app = RoomApplication::first();
        $this->assertSame(1, $landlord->unreadNotifications()->count());   // the dashboard notice still arrives

        $this->actingAs($landlord)->post('/landlord/applications/viewing/confirm', ['application_id' => $app->application_id])->assertExactJson(['status' => 'success']);
        $this->actingAs($landlord)->post('/landlord/applications/verify', ['application_id' => $app->application_id, 'room_id' => $room->room_id])->assertExactJson(['status' => 'success']);
        $this->actingAs($tenant)->post(route('tenant.applications.cancel', $app->application_id))->assertSessionHas('msg', fn ($m) => str_contains($m, 'was cancelled'));
        $this->assertSame('Cancelled', $app->fresh()->status);
        $this->assertSame(2, $tenant->unreadNotifications()->count());
        $this->assertSame(2, $landlord->unreadNotifications()->count());
    }

    public function test_every_notification_failing_does_not_break_apply(): void
    {
        $this->app->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, new class {
            public function send($n, $x) { throw new RuntimeException('down'); }
            public function sendNow($n, $x, $c = null) { throw new RuntimeException('down'); }
        });
        $room = $this->room($this->user('l@gmail.com', 'landlord'));

        $this->actingAs($this->user('k@gmail.com'))->post('/rooms/apply', ['room_id' => $room->room_id])->assertJsonPath('status', 'success');
        $this->assertSame(1, RoomApplication::count());
    }

    public function test_landlord_notices_bell_with_paging_and_mark_all_read(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        foreach (range(1, 4) as $i) {
            $t = $this->user("t{$i}@gmail.com", 'tenant', "Tenant {$i}");
            $this->actingAs($t)->post('/rooms/apply', ['room_id' => $room->room_id]);
            $this->travel(1)->minutes();
        }
        $other = $this->user('o@gmail.com', 'landlord');

        // The bell in the top bar has the count; the list itself is loaded when it opens (no Notices card any more).
        $this->actingAs($landlord)->get('/landlord/dashboard')->assertOk()
            ->assertSee('aria-label="Notices, 4 new"', false)
            ->assertDontSee('id="notices"', false)
            ->assertDontSee('data-notice-next', false);

        $this->getJson('/notices')->assertOk()
            ->assertJsonPath('unread', 4)
            ->assertJsonPath('items.0.text', 'Tenant 4 applied for Pine Loft 2.')
            ->assertJsonPath('items.3.text', 'Tenant 1 applied for Pine Loft 2.')
            ->assertJsonPath('items.0.unread', true);

        $this->actingAs($other)->post(route('landlord.notifications.read'));
        $this->assertSame(4, $landlord->unreadNotifications()->count());   // only my own are marked

        $this->actingAs($landlord)->post(route('landlord.notifications.read'))->assertRedirect(route('landlord.dashboard'))->assertSessionHas('msg', 'All notices were marked as read.');
        $this->assertSame(0, $landlord->unreadNotifications()->count());
        $this->get('/landlord/dashboard')->assertSee('aria-label="Notices"', false)->assertDontSee('data-nt-badge', false);

        $this->actingAs($this->user('k@gmail.com'))->post(route('landlord.notifications.read'))->assertRedirect(route('login'));
    }

    public function test_tenant_notices_link_to_applications(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com');
        $app = $this->app($tenant, $room);
        $this->actingAs($landlord)->post('/landlord/applications/verify', ['application_id' => $app->application_id, 'room_id' => $room->room_id]);

        // The notice is under the bell (loaded as JSON) and leads to the Applications page.
        $this->actingAs($tenant)->getJson(route('notices.index'))->assertJsonPath('items.0.title', 'Your application for Pine Loft 2 was verified');
        $notice = $tenant->notifications()->firstOrFail();
        $this->assertSame(route('tenant.applications') . '#application-' . $app->application_id, $notice->data['url']);
        $this->get(route('notices.open', $notice->id))->assertRedirect(route('tenant.applications') . '#application-' . $app->application_id);
    }

    /** QA: list values (field[]=...) in the new forms get a plain error, never a server error. */
    public function test_list_values_in_the_forms_are_refused_without_crashing(): void
    {
        Notification::fake();
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('k@gmail.com');
        $app = $this->app($tenant, $room);

        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => [$room->room_id]])
            ->assertOk()->assertJson(['status' => 'error', 'message' => 'Room not found']);
        $other = $this->room($landlord, 'Pine Loft 3');
        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $other->room_id, 'viewing_date' => ['2026-11-27']])
            ->assertOk()->assertJson(['status' => 'error', 'errors' => ['viewing' => 'Please choose a real day and time.']]);
        $this->actingAs($landlord)->post('/landlord/applications/viewing/confirm', ['application_id' => [$app->application_id]])
            ->assertOk()->assertExactJson(['status' => 'error', 'message' => 'Application not found']);
        $this->actingAs($landlord)->post('/landlord/applications/viewing/propose', ['application_id' => $app->application_id, 'viewing_date' => ['x'], 'viewing_time' => '10:00'])
            ->assertOk()->assertJson(['status' => 'error', 'message' => 'Please choose a real day and time.']);
        $this->actingAs($landlord)->post('/landlord/rooms/applicants', ['room_id' => [$room->room_id]])->assertOk()->assertExactJson([]);
    }

    /** From Zhoul09's branch (without the people_count part): a room that filled up takes no new applications. */
    public function test_apply_rechecks_that_the_room_still_has_space(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'), 'Small room', 1);
        $tenant = $this->user('k@gmail.com');
        Tenancy::create(['user_id' => $this->user('occupant@gmail.com')->user_id, 'room_id' => $room->room_id,
            'start_date' => '2026-11-01', 'end_date' => '2027-05-01', 'status' => 'Active']);

        $this->actingAs($tenant)->post('/rooms/apply', ['room_id' => $room->room_id])
            ->assertExactJson(['status' => 'error', 'message' => 'This room has just been filled. Please choose another room.']);
        $this->assertSame(0, RoomApplication::count());
    }
}
