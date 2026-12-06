<?php

namespace Tests\Feature\PhaseA;

use App\Models\RoomApplication;
use App\Models\RoomInquiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Rooms of landlords who are not approved (users.verified) or are suspended are hidden from every public list and
 * take no applications or questions, even from a direct request (security review H2).
 */
class RoomVisibilityTest extends TestCase
{
    use RefreshDatabase, PhaseATestHelpers;

    public function test_unapproved_and_suspended_landlords_rooms_are_hidden_everywhere(): void
    {
        $ok = $this->person('ok@gmail.com', 'landlord', 'Approved Owner');
        $new = $this->person('new@gmail.com', 'landlord', 'New Owner', ['verified' => false]);
        $bad = $this->person('bad@gmail.com', 'landlord', 'Bad Owner', ['account_suspended_at' => now()]);
        $this->roomOf($ok, 'Pine Visible');
        $this->roomOf($new, 'Pine Unapproved');
        $this->roomOf($bad, 'Pine Suspended');

        foreach (['/', '/rooms'] as $url) {
            $this->get($url)->assertOk()->assertSee('Pine Visible')->assertDontSee('Pine Unapproved')->assertDontSee('Pine Suspended');
        }
        $this->getJson('/?search=pine')->assertJsonCount(1)->assertJsonPath('0.room_name', 'Pine Visible');
        $labels = array_column($this->getJson('/rooms/suggest?q=pine')->json(), 'label');
        $this->assertContains('Pine Visible', $labels);
        $this->assertNotContains('Pine Unapproved', $labels);
        $this->assertNotContains('Pine Suspended', $labels);
    }

    public function test_direct_link_says_not_taking_applications_and_the_server_refuses(): void
    {
        $new = $this->person('new@gmail.com', 'landlord', 'New Owner', ['verified' => false]);
        $room = $this->roomOf($new, 'Hidden Room');
        $tenant = $this->person('t@gmail.com');

        $this->actingAs($tenant)->get(route('rooms.show', $room->room_id))->assertOk()
            ->assertSee('Not taking applications right now.')
            ->assertDontSee('Apply now')->assertDontSee('Send question');

        $this->postJson('/rooms/apply', ['room_id' => $room->room_id])
            ->assertExactJson(['status' => 'error', 'message' => 'This room is not taking applications right now.']);
        $this->assertSame(0, RoomApplication::count());

        $this->post(route('rooms.inquire', $room->room_id), ['name' => 'Vic', 'contact' => 'vic@example.com', 'message' => 'Is the room still open?'])
            ->assertSessionHas('inquiry_errors', ['form' => 'This landlord is not taking questions right now. Please look at other rooms.']);
        $this->assertSame(0, RoomInquiry::count());
    }

    public function test_suspending_a_landlord_hides_their_rooms_at_once_and_restoring_shows_them(): void
    {
        $owner = $this->person('o@gmail.com', 'landlord', 'Owner');
        $this->roomOf($owner, 'Cedar Room');
        $admin = $this->person('a@gmail.com', 'admin', 'Admin');
        $this->get('/rooms')->assertSee('Cedar Room');   // now cached

        $this->actingAs($admin)->post(route('admin.accounts.suspend', $owner->user_id), ['reason' => 'Scam']);
        $this->get('/rooms')->assertDontSee('Cedar Room');
        $this->post(route('admin.accounts.restore', $owner->user_id));
        $this->get('/rooms')->assertSee('Cedar Room');
    }

    public function test_approving_documents_clears_the_approved_without_documents_stamp(): void
    {
        // A landlord approved by the one-time migration later uploads a permit (which un-approves them) and an admin
        // approves it: they are a normal approved landlord now, not "approved before document checks".
        $owner = $this->person('grand@gmail.com', 'landlord', 'Grand Owner', [
            'verified' => false, 'business_permit' => 'permit_test.pdf', 'business_permit_uploaded_at' => now(),
            'approved_without_documents_at' => now()->subDay(),
        ]);
        $admin = $this->person('a@gmail.com', 'admin', 'Admin');

        $this->actingAs($admin)->post(route('admin.users.approve', $owner->user_id))->assertRedirect();

        $owner->refresh();
        $this->assertTrue((bool) $owner->verified);
        $this->assertNull($owner->approved_without_documents_at);
    }

    public function test_landlord_dashboard_explains_why_rooms_are_hidden(): void
    {
        $new = $this->person('new@gmail.com', 'landlord', 'New Owner', ['verified' => false]);
        $this->actingAs($new)->get(route('landlord.dashboard'))->assertOk()
            ->assertSee('Your rooms are hidden from tenants until an admin approves your documents.');
        $ok = $this->person('ok@gmail.com', 'landlord', 'Approved Owner');
        $this->actingAs($ok)->get(route('landlord.dashboard'))->assertDontSee('Your rooms are hidden');
    }

    public function test_the_migration_approves_landlords_who_already_list_rooms_only(): void
    {
        $lister = $this->person('lister@gmail.com', 'landlord', 'Lister', ['verified' => false]);
        $this->roomOf($lister, 'Listed Before');
        $empty = $this->person('empty@gmail.com', 'landlord', 'No Rooms', ['verified' => false]);
        $rejected = $this->person('rej@gmail.com', 'landlord', 'Rejected', ['verified' => false, 'verification_rejected_at' => now()]);
        $this->roomOf($rejected, 'Rejected Room');

        $migration = require database_path('migrations/2026_12_06_100100_approve_landlords_already_listing.php');
        $migration->up();
        $migration->up();   // safe to run twice

        $this->assertTrue($lister->fresh()->verified);
        $this->assertNotNull($lister->fresh()->approved_without_documents_at);
        $this->assertFalse($empty->fresh()->verified);
        $this->assertFalse($rejected->fresh()->verified);
    }

    public function test_an_approved_landlord_is_warned_that_a_new_document_hides_their_rooms(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $owner = $this->person('o@gmail.com', 'landlord', 'Owner');
        $this->roomOf($owner, 'Cedar Room');

        $this->actingAs($owner)->get('/account?tab=documents')->assertOk()
            ->assertSee('Before you upload a new file:')
            ->assertSee('tenants cannot see or apply to your rooms until an admin checks the new file.');

        $this->from('/account')->post('/account/documents/sanitary_permit', ['document' => \Illuminate\Http\UploadedFile::fake()->create('s.pdf', 50, 'application/pdf')])
            ->assertSessionHas('msg', 'Sanitary Permit uploaded. An admin will review it. Your rooms are hidden from tenants until then.');
        $this->assertFalse($owner->fresh()->verified);
        $this->get('/rooms')->assertDontSee('Cedar Room');
        // Now waiting: the warning is not repeated, and a second upload does not claim the rooms were just hidden.
        $this->get('/account?tab=documents')->assertDontSee('Before you upload a new file:');
        $this->post('/account/documents/barangay_clearance', ['document' => \Illuminate\Http\UploadedFile::fake()->create('b.pdf', 50, 'application/pdf')])
            ->assertSessionHas('msg', 'Barangay Business Clearance uploaded. An admin will review it.');
    }
}
