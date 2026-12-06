<?php

namespace Tests\Feature\PhaseA;

use App\Http\Controllers\RoomInquiryController;
use App\Models\Payment;
use App\Models\PasswordReset;
use App\Models\RoomInquiry;
use App\Support\Retention;
use App\Support\RoomPhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phase A hardening: headers, rate limits, inquiry caps, private files, CSV mark, EXIF, retention. */
class SecurityTest extends TestCase
{
    use RefreshDatabase, PhaseATestHelpers;

    public function test_every_page_sends_the_security_headers(): void
    {
        $res = $this->get('/rooms')->assertOk();
        $res->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), payment=(), usb=(), geolocation=(self)');
        $csp = $res->headers->get('Content-Security-Policy');
        foreach (["frame-ancestors 'none'", "object-src 'none'", "base-uri 'self'", "form-action 'self'", 'https://fonts.googleapis.com',
            'https://fonts.gstatic.com', 'https://unpkg.com', 'https://tile.openstreetmap.org', 'https://photon.komoot.io'] as $part) {
            $this->assertStringContainsString($part, $csp, $part);
        }
        $this->assertFalse($res->headers->has('Strict-Transport-Security'));   // only in production

        $this->get('/login')->assertHeader('X-Frame-Options', 'DENY');
        $this->post('/cron/bills')->assertNotFound()->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_private_pictures_open_sandboxed_and_pdfs_download(): void
    {
        Storage::fake('local');
        $me = $this->person('l@gmail.com', 'landlord', 'Lara');
        $this->actingAs($me)->post('/account/documents/business_permit', ['document' => UploadedFile::fake()->create('permit.pdf', 20, 'application/pdf')]);
        $this->get(route('account.permit.show', $me->user_id))->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="business-permit-' . $me->user_id . '.pdf"');

        $t = $this->person('t@gmail.com');
        $this->actingAs($t)->post('/account/valid-id', ['valid_id' => UploadedFile::fake()->image('id.jpg')]);
        $res = $this->get(route('account.valid-id.show', $t->user_id))->assertOk();
        $this->assertStringContainsString('sandbox', $res->headers->get('Content-Security-Policy'));
        $this->assertStringStartsWith('inline', $res->headers->get('Content-Disposition'));
        // An admin can open a landlord's documents but never a tenant's ID.
        $admin = $this->person('a@gmail.com', 'admin', 'Ana');
        $this->actingAs($admin)->get(route('account.permit.show', $me->user_id))->assertOk();
        $this->actingAs($admin)->get(route('account.valid-id.show', $t->user_id))->assertForbidden();
    }

    public function test_login_and_register_are_throttled_per_address(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => "x$i@gmail.com", 'password' => 'nope'])->assertOk();
        }
        $this->post('/login', ['email' => 'x@gmail.com', 'password' => 'nope'])->assertStatus(429);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', ['email' => "bad$i"])->assertOk();
        }
        $this->post('/register', ['email' => 'bad'])->assertStatus(429);
    }

    public function test_wrong_logins_from_one_address_across_many_emails_are_stopped(): void
    {
        \Illuminate\Support\Facades\RateLimiter::increment('login-ip:127.0.0.1', \App\Http\Controllers\Auth\LoginController::TRIES_WINDOW, \App\Http\Controllers\Auth\LoginController::MAX_IP_TRIES);
        $this->person('real@gmail.com');
        $this->post('/login', ['email' => 'real@gmail.com', 'password' => 'Secret123'])->assertSee('Too many tries.');
        $this->assertGuest();
    }

    public function test_inquiries_are_capped_per_visitor_across_all_rooms(): void
    {
        $owner = $this->person('o@gmail.com', 'landlord', 'Owner');
        $rooms = collect(range(1, RoomInquiryController::MAX_PER_DAY_ALL + 1))->map(fn ($i) => $this->roomOf($owner, "Room $i"));
        $this->withoutMiddleware(\App\Http\Middleware\ThrottlePerRoute::class);   // the per-minute limit is tested elsewhere

        foreach ($rooms->take(RoomInquiryController::MAX_PER_DAY_ALL) as $i => $room) {
            $this->post(route('rooms.inquire', $room->room_id), ['name' => 'Vic', 'contact' => 'vic@example.com', 'message' => "Question number $i about this room."])
                ->assertSessionHas('inquiry_msg');
        }
        $this->post(route('rooms.inquire', $rooms->last()->room_id), ['name' => 'Vic', 'contact' => 'vic@example.com', 'message' => 'One more question please.'])
            ->assertSessionHas('inquiry_errors', ['form' => 'You have sent many questions today. Please wait for the landlords to answer, and try again tomorrow.']);
        $this->assertSame(RoomInquiryController::MAX_PER_DAY_ALL, RoomInquiry::count());
    }

    public function test_landlord_csv_starts_with_the_utf8_mark(): void
    {
        $landlord = $this->person('l@gmail.com', 'landlord', 'Lara');
        $tenant = $this->person('t@gmail.com', 'tenant', 'Niño Peña');
        $t = $this->stay($tenant, $this->roomOf($landlord));
        Payment::create(['user_id' => $tenant->user_id, 'tenancy_id' => $t->tenant_id, 'amount' => 100, 'date' => '2026-11-01', 'status' => 'Pending']);
        $csv = $this->actingAs($landlord)->get(route('landlord.finance.export.csv'))->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}", $csv);
        $this->assertStringContainsString('Niño Peña', $csv);
    }

    public function test_small_jpegs_are_re_encoded_so_camera_data_is_removed(): void
    {
        if (! extension_loaded('gd')) {
            $this->markTestSkipped('GD is not installed');
        }
        $im = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($im);
        $jpeg = (string) ob_get_clean();
        // Put an EXIF block (with a fake GPS marker) right after the start of the file.
        $exif = "Exif\0\0" . 'MM' . "\0\x2A\0\0\0\x08" . str_repeat("\0", 6) . 'GPSLatitude16.41';
        $withExif = substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'exif') . '.jpg';
        file_put_contents($path, $withExif);
        $this->assertLessThan(300 * 1024, filesize($path));

        $out = RoomPhotos::shrunk(new UploadedFile($path, 'small.jpg', 'image/jpeg', null, true));
        $this->assertNotNull($out, 'a small JPEG is re-encoded too');
        $this->assertStringNotContainsString('Exif', $out);
        $this->assertStringNotContainsString('GPSLatitude', $out);
        $this->assertNotFalse(imagecreatefromstring($out));
        @unlink($path);
    }

    public function test_the_daily_job_removes_old_records_by_the_retention_rules(): void
    {
        $owner = $this->person('o@gmail.com', 'landlord', 'Owner');
        $room = $this->roomOf($owner);
        $old = RoomInquiry::create(['room_id' => $room->room_id, 'name' => 'Old', 'contact' => 'a@b.c', 'message' => 'An old question here']);
        DB::table('room_inquiries')->where('id', $old->id)->update(['created_at' => now()->subMonths(13)]);
        RoomInquiry::create(['room_id' => $room->room_id, 'name' => 'New', 'contact' => 'a@b.c', 'message' => 'A new question here']);
        PasswordReset::create(['email' => 'x@y.z', 'otp' => '', 'expires_at' => now()->subDays(2), 'used' => false]);
        DB::table('password_resets')->update(['created_at' => now()->subDays(2)]);
        DB::table('notifications')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'x', 'notifiable_type' => \App\Models\User::class, 'notifiable_id' => $owner->user_id, 'data' => '{}', 'read_at' => now()->subMonths(7), 'created_at' => now()->subMonths(7), 'updated_at' => now()]);

        $this->assertSame(['reset_codes' => 1, 'read_notices' => 1, 'inquiries' => 1, 'valid_ids' => 0, 'contracts_anonymised' => 0, 'contracts_deleted' => 0], Retention::purge());
        $this->assertSame(['New'], RoomInquiry::pluck('name')->all());
    }
}
