<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\Room;
use App\Models\RoomImage;
use App\Models\RoomInquiry;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\InquiryNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Final-defense round: utilities apart from amenities, a descriptive "About this room",
 * a visitor without an account can look at a room and ask the landlord, and ratings / feedback.
 */
class GuestContactUtilitiesRatingsTest extends TestCase
{
    use RefreshDatabase;

    private const LONG = 'Quiet room near the school, with a bed, a study table and a window. No pets.';

    private string $publicDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publicDir = sys_get_temp_dir() . '/rsync-test-public-' . uniqid();
        File::makeDirectory($this->publicDir . '/images', 0755, true);
        $this->app->usePublicPath($this->publicDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->publicDir);
        parent::tearDown();
    }

    private function user(string $email, string $role, string $name = 'Person One'): User
    {
        $u = User::create(['name' => $name, 'age' => 30, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function room(?User $owner, array $extra = []): Room
    {
        $room = Room::create($extra + ['owner_id' => $owner?->user_id, 'room_name' => 'Room 201', 'price' => 4000, 'description' => self::LONG, 'status' => 'Available', 'max_occupants' => 2, 'address' => '12 Session Rd']);
        RoomImage::create(['room_id' => $room->room_id, 'filename' => 'a.jpg', 'sort_order' => 0]);

        return $room;
    }

    private function rent(User $tenant, Room $room, string $status = 'Active'): Tenancy
    {
        return Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'status' => $status]);
    }

    private function addForm(array $o = []): array
    {
        return array_merge(['room_name' => 'Room 305', 'address' => '12 Lower Magsaysay Ave, Brgy. Lourdes', 'price' => '3900', 'max_occupants' => '2',
            'description' => self::LONG, 'images' => [UploadedFile::fake()->image('c.jpg')]], $o);
    }

    // ───── utilities are not amenities ─────

    public function test_water_and_electricity_are_utilities_not_amenities(): void
    {
        $this->assertArrayNotHasKey('water', Room::AMENITIES);
        $this->assertArrayNotHasKey('electricity', Room::AMENITIES);
        $this->assertSame(['water', 'electricity'], array_keys(Room::UTILITIES));
    }

    public function test_landlord_saves_utilities_and_unknown_ones_are_refused(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($me)->post('/landlord/rooms', $this->addForm(['utilities' => ['electricity', 'water', 'water'], 'amenities' => ['wifi']]))
            ->assertRedirect(route('landlord.dashboard'));
        $room = Room::firstWhere('room_name', 'Room 305');
        $this->assertSame(['water', 'electricity'], $room->utilities);
        $this->assertSame(['wifi'], $room->amenities);

        $this->post('/landlord/rooms', $this->addForm(['room_name' => 'X', 'utilities' => ['gas']]))
            ->assertSessionHas('msg', 'err:Please choose utilities from the list.');

        // Edit: nothing ticked = no utility included.
        $this->post('/landlord/rooms/update', ['room_id' => $room->room_id, 'room_name' => 'Room 305', 'price' => '3900', 'max_occupants' => '2', 'address' => '12 Lower Magsaysay Ave']);
        $this->assertSame([], $room->fresh()->utilities);
    }

    public function test_room_page_shows_included_and_not_included_utilities(): void
    {
        $room = $this->room(null, ['utilities' => ['water']]);
        $this->get('/rooms/' . $room->room_id)->assertOk()
            ->assertSee('Utilities')->assertSee('<b>Water</b> included in the rent', false)->assertSee('<b>Electricity</b> paid by the tenant', false);

        $none = $this->room(null, ['room_name' => 'R2', 'utilities' => []]);
        $this->get('/rooms/' . $none->room_id)->assertSee('<b>Water</b> paid by the tenant', false)->assertSee('<b>Electricity</b> paid by the tenant', false)
            ->assertDontSee('included in the rent');

        // A room the landlord never answered for says nothing about utilities.
        $old = $this->room(null, ['room_name' => 'R3']);
        $this->get('/rooms/' . $old->room_id)->assertDontSee('id="utils-h"', false);
    }

    public function test_the_forms_have_a_utilities_checklist_apart_from_amenities(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($me)->get('/landlord/dashboard')->assertOk()
            ->assertSee('name="utilities[]" value="water"', false)
            ->assertSee('name="utilities[]" value="electricity"', false)
            ->assertDontSee('name="amenities[]" value="water"', false);
    }

    // ───── "About this room" is descriptive ─────

    public function test_a_new_listing_needs_a_real_description(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($me)->post('/landlord/rooms', $this->addForm(['description' => '']))
            ->assertSessionHas('msg', fn ($m) => str_starts_with($m, 'err:Please describe the room'));
        $this->post('/landlord/rooms', $this->addForm(['description' => 'Nice room']))
            ->assertSessionHas('msg', fn ($m) => str_contains($m, 'at least 40 characters'));
        $this->assertSame(0, Room::count());

        $this->post('/landlord/rooms', $this->addForm())->assertSessionHas('msg', 'Room added successfully.');
        $this->assertSame(self::LONG, Room::first()->description);
    }

    public function test_the_add_window_guides_the_description(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        $this->actingAs($me)->get('/landlord/dashboard')->assertOk()
            ->assertSee('About this room')->assertSee('house rules', false)->assertSee('data-desc-starter', false)
            ->assertSee('minlength="40"', false);
    }

    // ───── a visitor can look first and ask the landlord ─────

    public function test_a_guest_sees_the_room_and_the_contact_form_without_logging_in(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord', 'Lando Santos'));
        $this->get('/rooms/' . $room->room_id)->assertOk()
            ->assertSee('Room 201')->assertSee('No account needed to look around')
            ->assertSee('Ask the landlord')->assertSee('action="' . route('rooms.inquire', $room->room_id) . '"', false);
    }

    public function test_a_guest_question_is_saved_and_the_landlord_is_notified(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);

        $this->post(route('rooms.inquire', $room->room_id), ['name' => 'Visitor Vic', 'contact' => 'vic@example.com', 'message' => 'Is the room still open this month?'])
            ->assertRedirect(route('rooms.show', $room->room_id) . '#contact')
            ->assertSessionHas('inquiry_msg');

        $q = RoomInquiry::firstOrFail();
        $this->assertNull($q->user_id);
        $this->assertSame('vic@example.com', $q->contact);
        $n = $landlord->notifications()->firstOrFail();
        $this->assertSame(InquiryNotice::class, $n->type);
        $this->assertSame(route('landlord.applicants') . '#inquiries', $n->data['url']);

        $this->actingAs($landlord)->get('/landlord/applicants')->assertOk()
            ->assertSee('Visitor Vic')->assertSee('Is the room still open this month?')->assertSee('vic@example.com')->assertSee('no account yet');
    }

    public function test_the_contact_form_checks_the_answers_and_catches_robots(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $url = route('rooms.inquire', $room->room_id);

        $this->post($url, ['name' => '', 'contact' => 'not a contact', 'message' => 'short'])->assertSessionHas('inquiry_errors', fn ($e) => isset($e['name'], $e['contact'], $e['message']));
        $this->post($url, ['name' => 'Vic', 'contact' => '0917 123 4567', 'message' => 'Can I see the room on Saturday?'])->assertSessionHas('inquiry_msg');
        $this->assertSame(1, RoomInquiry::count());

        // The hidden "website" field filled in = a robot: looks fine, saves nothing.
        $this->post($url, ['name' => 'Bot', 'contact' => 'bot@example.com', 'message' => 'Buy cheap things now please', 'website' => 'http://spam'])->assertSessionHas('inquiry_msg');
        $this->assertSame(1, RoomInquiry::count());

        // A room with no landlord has nobody to answer.
        $orphan = $this->room(null, ['room_name' => 'Orphan']);
        $this->post(route('rooms.inquire', $orphan->room_id), ['name' => 'Vic', 'contact' => 'vic@example.com', 'message' => 'Anyone there at all?'])->assertSessionHas('inquiry_errors');
        $this->assertSame(1, RoomInquiry::count());
    }

    public function test_other_landlords_do_not_see_the_question(): void
    {
        $room = $this->room($this->user('l@gmail.com', 'landlord'));
        $this->post(route('rooms.inquire', $room->room_id), ['name' => 'Visitor Vic', 'contact' => 'vic@example.com', 'message' => 'Is the room still open?']);
        $other = $this->user('o@gmail.com', 'landlord');
        $this->actingAs($other)->get('/landlord/applicants')->assertOk()->assertDontSee('Visitor Vic');
    }

    // ───── ratings and feedback ─────

    public function test_only_tenants_who_rented_can_rate_a_room_and_its_landlord(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $stranger = $this->user('s@gmail.com', 'tenant', 'Sam Stranger');
        $tenant = $this->user('t@gmail.com', 'tenant', 'Tina Tenant');
        $this->rent($tenant, $room, 'Left');

        $this->actingAs($stranger)->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 5])
            ->assertSessionHas('review_err', 'Only tenants who rented this room can rate it.');
        $this->assertSame(0, Review::count());

        $this->actingAs($tenant)->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 4, 'comment' => 'Quiet and clean.'])
            ->assertRedirect(route('rooms.show', $room->room_id) . '#reviews')->assertSessionHas('review_msg');
        $this->post('/reviews', ['type' => 'landlord', 'room_id' => $room->room_id, 'rating' => 5, 'comment' => 'Fixes things fast.']);

        $this->assertSame(['avg' => 4.0, 'count' => 1], Review::summary('room', $room->room_id));
        $this->assertSame(['avg' => 5.0, 'count' => 1], Review::summary('landlord', $landlord->user_id));

        // Anyone, even a guest, can read them on the room page.
        auth()->logout();
        $this->get('/rooms/' . $room->room_id)->assertOk()
            ->assertSee('Quiet and clean.')->assertSee('Fixes things fast.')->assertSee('Tina T.')->assertSee('4.0 out of 5 · 1 rating');
    }

    public function test_sending_again_edits_the_review_and_stars_are_checked(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $tenant = $this->user('t@gmail.com', 'tenant');
        $this->rent($tenant, $room);

        $this->actingAs($tenant)->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 2]);
        $this->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 5, 'comment' => 'Better now']);
        $this->assertSame(1, Review::count());
        $this->assertSame(5, Review::first()->rating);

        foreach (['0', '6', 'abc', ''] as $bad) {
            $this->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => $bad])->assertSessionHas('review_err', 'Please choose 1 to 5 stars.');
        }
        $this->assertSame(5, Review::first()->rating);
    }

    public function test_anyone_logged_in_can_rate_the_website_and_guests_can_read(): void
    {
        $tenant = $this->user('t@gmail.com', 'tenant', 'Tina Tenant');
        $this->post('/reviews', ['type' => 'site', 'rating' => 5])->assertRedirect(route('login'));

        $this->actingAs($tenant)->post('/reviews', ['type' => 'site', 'rating' => 4, 'comment' => 'Easy to use'])->assertRedirect(route('feedback') . '#rate');
        $this->actingAs($this->user('l@gmail.com', 'landlord'))->post('/reviews', ['type' => 'site', 'rating' => 5]);
        $this->actingAs($this->user('a@gmail.com', 'admin'))->post('/reviews', ['type' => 'site', 'rating' => 1])->assertSessionHas('review_err', 'Admins do not rate the website.');

        auth()->logout();
        $this->get('/feedback')->assertOk()->assertSee('Easy to use')->assertSee('4.5 out of 5')->assertSee('log in');
    }

    public function test_landlord_reads_their_reviews_and_admin_can_hide_one(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $other = $this->user('o@gmail.com', 'landlord');
        $room = $this->room($landlord);
        $theirs = $this->room($other, ['room_name' => 'Theirs']);
        $tenant = $this->user('t@gmail.com', 'tenant');
        $this->rent($tenant, $room);
        $this->rent($tenant, $theirs, 'Left');
        $this->actingAs($tenant)->post('/reviews', ['type' => 'room', 'room_id' => $room->room_id, 'rating' => 3, 'comment' => 'Okay for the price']);
        $this->post('/reviews', ['type' => 'room', 'room_id' => $theirs->room_id, 'rating' => 1, 'comment' => 'Not about me']);

        $this->actingAs($landlord)->get('/landlord/reviews')->assertOk()->assertSee('Okay for the price')->assertDontSee('Not about me');
        $this->get('/landlord/dashboard')->assertOk()->assertSee(route('landlord.reviews'), false);
        $this->actingAs($tenant)->get('/landlord/reviews')->assertRedirect(route('login'));

        $admin = $this->user('a@gmail.com', 'admin');
        $this->actingAs($admin)->get('/admin/feedback')->assertOk()->assertSee('Okay for the price')->assertSee('Not about me');
        // Merge: hiding keeps the review (not deleted) but takes it off the site and out of the averages.
        $id = Review::where('comment', 'Not about me')->value('id');
        $this->post('/admin/feedback/' . $id . '/hide', ['hidden' => 1])->assertRedirect();
        $this->assertSame(2, Review::count());
        $this->assertNotNull(Review::find($id)->hidden_at);
        $this->assertSame(['avg' => null, 'count' => 0], Review::summary('room', $theirs->room_id));
        $this->get('/rooms/' . $theirs->room_id)->assertDontSee('Not about me');
        $this->post('/admin/feedback/' . $id . '/hide', ['hidden' => 0])->assertRedirect();
        $this->assertNull(Review::find($id)->hidden_at);
        $this->actingAs($landlord)->post('/admin/feedback/1/hide', ['hidden' => 1])->assertRedirect(route('login'));
    }
}
