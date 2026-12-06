<?php

namespace Tests\Feature\PhaseA;

use App\Models\AccountDeletionRequest;
use App\Models\AdminAuditLog;
use App\Models\ApplicationMessage;
use App\Models\Payment;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Data Privacy Act minimum (security review H4): /privacy, /terms, download my data, account deletion. */
class PrivacyTest extends TestCase
{
    use RefreshDatabase, PhaseATestHelpers;

    public function test_privacy_and_terms_pages_and_footer_links(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Privacy notice')->assertSee('In short')
            ->assertSee('Who sees what')->assertSee('How long we keep it')->assertSee('Your rights')
            ->assertSee('RSYNC admin')->assertSee(config('privacy.contact_email'))->assertSee('National Privacy Commission');
        $this->get('/terms')->assertOk()->assertSee('Terms and conditions')->assertSee('In short')
            ->assertSee('RSYNC is not a landlord, agent or broker')->assertSee('Your landlord confirms them.');
        foreach (['/', '/rooms', '/how-it-works', '/feedback'] as $url) {
            $this->get($url)->assertSee('href="' . route('terms') . '"', false)->assertSee('href="' . route('privacy') . '"', false);
        }
    }

    public function test_download_my_data_has_my_records_and_nobody_elses(): void
    {
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara Landlord');
        $me = $this->person('me@gmail.com', 'tenant', 'Mia Tenant', ['emergency_contact_name' => 'Mama Mia']);
        $other = $this->person('o@gmail.com', 'tenant', 'Other Person', ['contact_number' => '09998887777']);
        $room = $this->roomOf($landlord, 'Room 7', 4500);
        $t = $this->stay($me, $room);
        $this->stay($other, $room);
        Payment::create(['user_id' => $me->user_id, 'tenancy_id' => $t->tenant_id, 'amount' => 4500, 'date' => '2026-11-01', 'status' => 'Verified']);
        Payment::create(['user_id' => $other->user_id, 'amount' => 7777, 'date' => '2026-11-01', 'status' => 'Pending']);
        ApplicationMessage::create(['tenancy_id' => $t->tenant_id, 'sender_id' => $me->user_id, 'body' => 'Hello landlord']);

        $res = $this->actingAs($me)->get(route('account.data'))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="rsync-my-data-' . now('Asia/Manila')->format('Y-m-d') . '.json"');
        $json = $res->json();
        $this->assertSame('me@gmail.com', $json['profile']['email']);
        $this->assertSame('Mama Mia', $json['profile']['emergency_contact']['name']);
        $this->assertSame('Room 7', $json['tenancies'][0]['room']);
        $this->assertCount(1, $json['payments']);
        $this->assertSame('Hello landlord', $json['messages_sent'][0]['body']);
        $raw = $res->getContent();
        foreach (['Other Person', '09998887777', '7777', 'o@gmail.com', 'password'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw, $secret);
        }
        $this->post('/logout');
        $this->get(route('account.data'))->assertRedirect(route('login'));
    }

    public function test_deletion_request_cancel_refuse_and_approve(): void
    {
        Storage::fake('local');
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara Landlord');
        $me = $this->person('me@gmail.com', 'tenant', 'Mia Tenant', ['emergency_contact_name' => 'Mama Mia', 'emergency_contact_number' => '0917']);
        $room = $this->roomOf($landlord, 'Room 7', 4500);
        $this->actingAs($me)->post('/account/valid-id', ['valid_id' => UploadedFile::fake()->image('id.jpg')]);
        $idFile = $me->fresh()->valid_id;
        Storage::disk('local')->assertExists('permits/' . $idFile);
        $old = $this->stay($me, $room, ['status' => 'Left', 'end_date' => '2026-11-30']);
        Payment::create(['user_id' => $me->user_id, 'tenancy_id' => $old->tenant_id, 'amount' => 4500, 'date' => '2026-11-01', 'status' => 'Verified']);
        RoomApplication::create(['user_id' => $me->user_id, 'room_id' => $this->roomOf($landlord, 'Room 8')->room_id, 'status' => 'Pending', 'applied_at' => now(), 'note' => 'I have a cat']);

        $this->get(route('account', ['tab' => 'data']))->assertOk()->assertSee('Download my data')->assertSee('Request account deletion')
            ->assertSee('name="confirm" value="1" required>', false);
        $this->post(route('account.deletion'), [])->assertSessionHas('msg', 'err:Please tick the box to confirm you want your account deleted.');
        $this->post(route('account.deletion'), ['confirm' => 1, 'reason' => 'Found a place'])->assertSessionHas('msg');
        $this->post(route('account.deletion'), ['confirm' => 1])->assertSessionHas('msg', 'err:You already asked. An admin will handle it soon.');
        $this->post(route('account.deletion.cancel'));
        $this->assertSame(AccountDeletionRequest::CANCELLED, AccountDeletionRequest::first()->status);

        $this->post(route('account.deletion'), ['confirm' => 1]);
        $req = AccountDeletionRequest::where('status', 'Pending')->sole();

        // The admin's to-do list shows it; refusing needs a reason the person can read.
        $admin = $this->person('a@gmail.com', 'admin', 'Ana Admin');
        $this->actingAs($admin)->get('/admin/dashboard')->assertSee('<b>1</b><strong>Deletion requests</strong>', false)->assertSee('Mia Tenant');
        $this->post(route('admin.deletions.refuse', $req->id), ['note' => 'short'])->assertSessionHas('msg', 'err:Please write the reason the person will read (at least 10 characters).');

        $oldEmail = $me->email;
        AdminAuditLog::record($admin, 'user.note', 'user', $me->user_id, "Looked at {$oldEmail}.");
        $this->post(route('admin.deletions.approve', $req->id))->assertSessionHas('msg');
        // The activity log no longer holds the deleted person's email.
        $this->assertSame(0, AdminAuditLog::where('summary', 'like', '%' . $oldEmail . '%')->count());
        $u = User::find($me->user_id);
        $this->assertSame('Deleted user #' . $me->user_id, $u->name);
        $this->assertStringEndsWith('@deleted.invalid', $u->email);
        $this->assertNull($u->contact_number);
        $this->assertNull($u->emergency_contact_name);
        $this->assertNull($u->valid_id);
        $this->assertNotNull($u->anonymised_at);
        $this->assertNotNull($u->account_suspended_at);
        Storage::disk('local')->assertMissing('permits/' . $idFile);
        // Records the landlord needs stay, with the name replaced.
        $this->assertSame(1, Tenancy::where('user_id', $me->user_id)->count());
        $this->assertSame(1, Payment::where('user_id', $me->user_id)->count());
        $this->assertSame('Cancelled', RoomApplication::where('user_id', $me->user_id)->value('status'));
        $this->assertNull(RoomApplication::where('user_id', $me->user_id)->value('note'));
        $this->assertSame(AccountDeletionRequest::DONE, $req->fresh()->status);
        $this->assertSame(1, AdminAuditLog::where('action', 'deletion.done')->count());

        // They cannot log in any more, and the admin cannot restore the account.
        $this->post('/logout');
        $this->post('/login', ['email' => 'me@gmail.com', 'password' => 'Secret123'])->assertSee("That email and password don't match.");
        $this->actingAs($admin)->post(route('admin.accounts.restore', $me->user_id))->assertSessionHas('msg', 'err:That account is not suspended.');
    }

    public function test_deletion_waits_while_a_contract_is_running_and_admins_have_no_data_tab(): void
    {
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara');
        $me = $this->person('me@gmail.com', 'tenant', 'Mia');
        $this->stay($me, $this->roomOf($landlord));
        $this->actingAs($me)->post(route('account.deletion'), ['confirm' => 1]);
        $req = AccountDeletionRequest::sole();

        $admin = $this->person('a@gmail.com', 'admin', 'Ana');
        $this->actingAs($admin)->post(route('admin.deletions.approve', $req->id))
            ->assertSessionHas('msg', 'err:They still have a running contract. It has to end first, so the other side keeps their records.');
        $this->assertSame('Mia', $me->fresh()->name);
        $this->post(route('admin.deletions.refuse', $req->id), ['note' => 'Your contract runs until May. Ask again after it ends.']);
        $this->actingAs($me)->get(route('account', ['tab' => 'data']))->assertSee('Your contract runs until May. Ask again after it ends.');

        $this->actingAs($admin)->get('/account')->assertDontSee('id="tab-data"', false);
        $this->post(route('account.deletion'), ['confirm' => 1])->assertSessionHas('msg', 'err:Admin accounts are closed by another admin, not here.');
    }
}
