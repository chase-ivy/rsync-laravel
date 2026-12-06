<?php

namespace Tests\Feature;

use App\Models\MaintenanceRequest;
use App\Models\MaintenanceRequestImage;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use App\Notifications\RepairNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Repair photos (ported from the Maintenance branch by 20237789): a tenant attaches up to 5 pictures to a repair
 * request. The files are private: only that tenant, the room's landlord and admins can open them.
 */
class MaintenancePhotosTest extends TestCase
{
    use RefreshDatabase;

    private User $tenant;

    private User $landlord;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Notification::fake();
        $this->landlord = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $this->tenant = $this->user('ana@gmail.com', 'tenant', 'Ana Cruz');
        $this->room = Room::create(['owner_id' => $this->landlord->user_id, 'room_name' => 'Room 7', 'price' => 4000, 'max_occupants' => 2, 'status' => 'Available']);
        Tenancy::create(['user_id' => $this->tenant->user_id, 'room_id' => $this->room->room_id, 'start_date' => '2026-10-09', 'end_date' => '2027-06-09', 'status' => 'Active']);
    }

    private function user(string $email, string $role, string $name): User
    {
        $u = User::create(['name' => $name, 'age' => 25, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function send(array $photos, string $text = 'The sink leaks')
    {
        return $this->actingAs($this->tenant)->post(route('tenant.maintenance.store'), ['room_id' => $this->room->room_id, 'description' => $text, 'photos' => $photos]);
    }

    public function test_tenant_sends_a_request_with_pictures_and_everyone_allowed_sees_them(): void
    {
        $this->send([UploadedFile::fake()->image('leak.jpg', 800, 600), UploadedFile::fake()->image('pipe.png', 400, 400)])
            ->assertRedirect(route('tenant.repairs'))
            ->assertSessionHas('msg', 'Repair request sent with 2 pictures. Nora was told.');

        $req = MaintenanceRequest::sole();
        $photos = $req->images;
        $this->assertCount(2, $photos);
        $this->assertSame(['image/jpeg', 'image/png'], $photos->pluck('mime_type')->all());
        foreach ($photos as $p) {
            $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.(jpg|png)$/', $p->filename);   // never the tenant's own file name
            Storage::disk('local')->assertExists('repairs/' . $p->filename);
        }
        Notification::assertSentTo($this->landlord, RepairNotice::class);

        $url = route('maintenance.images.show', $photos[0]->image_id);
        // The tenant's Repairs page and the landlord's board show them (Phase A: not admins).
        $this->actingAs($this->tenant)->get(route('tenant.repairs'))->assertSee($url, false)->assertSee('Picture 1 of 2 (opens in a new tab)');
        $this->actingAs($this->landlord)->get(route('landlord.maintenance'))->assertSee($url, false)->assertSee('2 pictures from Ana Cruz');
        $admin = $this->user('admin@gmail.com', 'admin', 'Boss');
        $this->actingAs($admin)->get('/admin/maintenance')->assertNotFound();
        $this->actingAs($admin)->get($url)->assertNotFound();   // photos are taken inside the tenant's room

        // The photo itself: private, never cached publicly, never run as anything but an image.
        foreach ([$this->tenant, $this->landlord] as $who) {
            $this->actingAs($who)->get($url)->assertOk()
                ->assertHeader('Content-Type', 'image/jpeg')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Cache-Control', 'max-age=300, private');
        }
    }

    public function test_nobody_else_can_open_a_repair_photo(): void
    {
        $this->send([UploadedFile::fake()->image('leak.jpg')]);
        $url = route('maintenance.images.show', MaintenanceRequestImage::sole()->image_id);

        $this->app['auth']->forgetGuards();   // a guest
        $this->get($url)->assertRedirect(route('login'));
        $otherTenant = $this->user('kim@gmail.com', 'tenant', 'Kim');
        $otherLandlord = $this->user('mar@gmail.com', 'landlord', 'Mar Other');
        $sublessor = $this->user('sub@gmail.com', 'sublessor', 'Sub Lessor');
        foreach ([$otherTenant, $otherLandlord, $sublessor] as $who) {
            $this->actingAs($who)->get($url)->assertNotFound();
        }
        $this->actingAs($this->tenant)->get(route('maintenance.images.show', 999))->assertNotFound();
    }

    public function test_pictures_are_checked_with_plain_messages(): void
    {
        $tooMany = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 6));
        $this->send($tooMany)->assertSessionHas('msg', 'err:You can add up to 5 pictures.');
        $this->send([UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])->assertSessionHas('msg', 'err:Pictures must be JPG, PNG or WEBP photos.');
        $this->send([UploadedFile::fake()->image('big.jpg')->size(6000)])->assertSessionHas('msg', 'err:Each picture must be 5 MB or smaller.');
        $this->send([UploadedFile::fake()->image('anim.gif')])->assertSessionHas('msg', 'err:Pictures must be JPG, PNG or WEBP photos.');
        $this->actingAs($this->tenant)->post(route('tenant.maintenance.store'), ['room_id' => $this->room->room_id, 'description' => 'x', 'photos' => 'abc'])
            ->assertSessionHas('msg', 'err:Please choose the pictures again.');

        $this->assertSame(0, MaintenanceRequest::count());
        $this->assertSame(0, MaintenanceRequestImage::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_without_pictures_it_works_as_before(): void
    {
        $this->send([])->assertSessionHas('msg', 'Repair request sent. Nora was told.');
        $this->assertSame(0, MaintenanceRequestImage::count());
        $this->actingAs($this->tenant)->get(route('tenant.repairs'))->assertOk()->assertDontSee('req-photos', false)
            ->assertSee('enctype="multipart/form-data"', false)->assertSee('name="photos[]"', false);
    }

    public function test_on_render_the_photos_go_to_the_private_supabase_bucket(): void
    {
        config(['services.photos.driver' => 'supabase', 'services.photos.supabase_url' => 'https://demo.supabase.co',
            'services.photos.supabase_key' => 'sb_secret_x', 'services.photos.private_bucket' => 'documents']);
        Http::fake(['demo.supabase.co/*' => Http::response(['Key' => 'ok'], 200)]);

        $this->send([UploadedFile::fake()->image('leak.jpg')])->assertSessionHas('msg', 'Repair request sent with 1 picture. Nora was told.');
        $name = MaintenanceRequestImage::sole()->filename;
        Http::assertSent(fn ($r) => $r->method() === 'POST'
            && $r->url() === 'https://demo.supabase.co/storage/v1/object/documents/repairs/' . $name   // the private bucket, never /object/public/
            && $r->hasHeader('apikey', 'sb_secret_x'));
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_a_failed_upload_saves_nothing(): void
    {
        config(['services.photos.driver' => 'supabase', 'services.photos.supabase_url' => 'https://demo.supabase.co',
            'services.photos.supabase_key' => 'sb_secret_x', 'services.photos.private_bucket' => 'documents']);
        Http::fake(['demo.supabase.co/*' => Http::sequence()->push(['Key' => 'ok'], 200)->push('down', 500)->push('', 200)]);

        $this->send([UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])
            ->assertSessionHas('msg', "err:We couldn't save your pictures right now. Please try again, or send the request without pictures.");

        $this->assertSame(0, MaintenanceRequest::count());
        Http::assertSent(fn ($r) => $r->method() === 'DELETE');   // the first picture is removed again
        Notification::assertNothingSent();
    }
}
