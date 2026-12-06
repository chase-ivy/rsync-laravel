<?php

namespace Tests\Feature\PhaseB;

use App\Models\MoveInChecklist;
use App\Models\MoveInChecklistPhoto;
use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Phase B (adviser item 5): the move-in checklist. Who may see and change it, photos, sending and acknowledging. */
class ChecklistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.photos.driver' => 'local']);
        Storage::fake('local');
    }

    private function user(string $email, string $role = 'tenant', string $name = 'Kenneth Dela Cruz'): User
    {
        $u = User::create(['name' => $name, 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => $role]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function contract(): array
    {
        $nora = $this->user('nora@gmail.com', 'landlord', 'Nora Fernandez');
        $me = $this->user('k@gmail.com');
        $room = Room::create(['owner_id' => $nora->user_id, 'room_name' => 'Lourdes Room 2B', 'price' => 5600, 'max_occupants' => 2, 'status' => 'Available']);
        $t = Tenancy::create(['user_id' => $me->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-12-01', 'end_date' => '2027-06-01', 'status' => 'Active']);

        return [$t, $me, $nora];
    }

    private function allGood(): array
    {
        $out = [];
        foreach (MoveInChecklist::AREAS as [, $items]) {
            foreach (array_keys($items) as $k) {
                $out[$k] = 'good';
            }
        }

        return $out;
    }

    public function test_both_sides_see_the_standard_areas_and_others_get_403(): void
    {
        [$t, $me, $nora] = $this->contract();
        $url = route('checklists.show', $t->tenant_id);
        foreach ([$me, $nora] as $who) {
            $this->actingAs($who)->get($url)->assertOk()
                ->assertSeeInOrder(['Room', 'Bathroom', 'Furniture', 'Appliances', 'Keys'])
                ->assertSee('Good')->assertSee('Has damage')->assertSee('Missing');
        }
        $this->actingAs($this->user('o@gmail.com'))->get($url)->assertForbidden();
        $this->actingAs($this->user('l2@gmail.com', 'landlord', 'Other Landlord'))->get($url)->assertForbidden();
        $this->actingAs($this->user('a@gmail.com', 'admin', 'Ana Admin'))->get($url)->assertForbidden();
        $this->actingAs($this->user('o2@gmail.com'))->post($url, ['condition' => ['walls' => 'damaged']])->assertForbidden();
        $this->post('/logout');
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_tenant_and_landlord_fill_it_in_with_notes_and_photos(): void
    {
        [$t, $me, $nora] = $this->contract();
        $url = route('checklists.save', $t->tenant_id);

        $this->actingAs($me)->post($url, [
            'condition' => ['walls' => 'damaged', 'floor' => 'good'],
            'note' => ['walls' => 'Stain <b>near</b> the window'],
            'photos' => ['walls' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]],
        ])->assertSessionHas('msg', 'Checklist saved with 2 new pictures.');
        $this->actingAs($nora)->post($url, ['condition' => ['door' => 'missing']])->assertSessionHas('msg', 'Checklist saved.');

        $list = MoveInChecklist::where('tenancy_id', $t->tenant_id)->first();
        $walls = $list->items()->where('item_key', 'walls')->first();
        $this->assertSame(['damaged', 'Stain <b>near</b> the window', 'tenant'], [$walls->condition, $walls->note, $walls->updated_by]);
        $this->assertSame('landlord', $list->items()->where('item_key', 'door')->value('updated_by'));
        $this->assertSame(2, $walls->photos()->count());
        foreach ($walls->photos as $p) {
            Storage::disk('local')->assertExists('checklists/' . $p->filename);
            $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.(jpg|png)$/', $p->filename);   // never the person's own file name
        }
        // The note is escaped on the page.
        $this->actingAs($nora)->get(route('checklists.show', $t->tenant_id))->assertSee('Stain &lt;b&gt;near&lt;/b&gt; the window', false);
    }

    public function test_at_most_three_photos_per_item_and_only_pictures(): void
    {
        [$t, $me] = $this->contract();
        $url = route('checklists.save', $t->tenant_id);
        $four = array_map(fn ($i) => UploadedFile::fake()->image("p$i.jpg"), range(1, 4));
        $this->actingAs($me)->post($url, ['photos' => ['walls' => $four]])->assertSessionHas('msg', 'err:You can add up to 3 pictures for each item.');
        $this->actingAs($me)->post($url, ['photos' => ['walls' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]]])
            ->assertSessionHas('msg', 'err:Pictures must be JPG, PNG or WEBP photos.');
        $this->actingAs($me)->post($url, ['photos' => ['walls' => [UploadedFile::fake()->image('1.jpg'), UploadedFile::fake()->image('2.jpg')]]]);
        $this->actingAs($me)->post($url, ['photos' => ['walls' => [UploadedFile::fake()->image('3.jpg'), UploadedFile::fake()->image('4.jpg')]]])
            ->assertSessionHas('msg', 'err:"Walls and ceiling" can have up to 3 pictures. Remove one first.');
        $this->actingAs($me)->post($url, ['photos' => ['not_an_item' => [UploadedFile::fake()->image('5.jpg')]]])
            ->assertSessionHas('msg', 'err:Please add pictures to the items on the list.');
        $this->assertSame(2, MoveInChecklistPhoto::count());
    }

    public function test_photos_open_only_for_the_two_sides(): void
    {
        [$t, $me, $nora] = $this->contract();
        $this->actingAs($me)->post(route('checklists.save', $t->tenant_id), ['photos' => ['walls' => [UploadedFile::fake()->image('a.jpg')]]]);
        $photo = MoveInChecklistPhoto::firstOrFail();

        $this->actingAs($me)->get(route('checklists.photos.show', $photo->id))->assertOk()
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox")->assertHeader('Cache-Control', 'max-age=300, private');
        $this->actingAs($nora)->get(route('checklists.photos.show', $photo->id))->assertOk();
        $this->actingAs($this->user('o@gmail.com'))->get(route('checklists.photos.show', $photo->id))->assertNotFound();
        $this->actingAs($this->user('a@gmail.com', 'admin', 'Ana Admin'))->get(route('checklists.photos.show', $photo->id))->assertNotFound();
        $this->actingAs($this->user('o2@gmail.com'))->post(route('checklists.photos.delete', $photo->id))->assertNotFound();
        $this->assertSame(1, MoveInChecklistPhoto::count());

        $this->actingAs($nora)->post(route('checklists.photos.delete', $photo->id))->assertSessionHas('msg', 'Picture removed.');
        $this->assertSame(0, MoveInChecklistPhoto::count());
        Storage::disk('local')->assertMissing('checklists/' . $photo->filename);
    }

    public function test_jpeg_photos_lose_their_exif_data(): void
    {
        if (! function_exists('imagecreatefromjpeg')) {
            $this->markTestSkipped('GD with JPEG is not installed here.');
        }
        [$t, $me] = $this->contract();
        // A real JPEG with an EXIF block (APP1 "Exif") put in right after the start marker.
        $img = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($img);
        $jpeg = ob_get_clean();
        $exif = "Exif\0\0" . str_repeat('GPS-SECRET', 4);
        $app1 = "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif;
        $withExif = substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2);
        $path = tempnam(sys_get_temp_dir(), 'ck') . '.jpg';
        file_put_contents($path, $withExif);
        $this->assertStringContainsString('GPS-SECRET', file_get_contents($path));

        $this->actingAs($me)->post(route('checklists.save', $t->tenant_id), ['photos' => ['walls' => [new UploadedFile($path, 'me.jpg', 'image/jpeg', null, true)]]]);
        $stored = Storage::disk('local')->get('checklists/' . MoveInChecklistPhoto::firstOrFail()->filename);
        $this->assertStringNotContainsString('GPS-SECRET', $stored);
    }

    public function test_tenant_sends_it_when_every_item_has_a_condition_then_it_is_locked(): void
    {
        [$t, $me, $nora] = $this->contract();
        $submit = route('checklists.submit', $t->tenant_id);
        $this->actingAs($nora)->post($submit, ['confirm' => '1'])->assertForbidden();   // only the tenant sends it
        $this->actingAs($me)->post($submit, ['confirm' => '1'])->assertSessionHas('msg', fn ($m) => str_starts_with($m, 'err:Please choose Good, Has damage or Missing for every item first'));

        $this->actingAs($me)->post(route('checklists.save', $t->tenant_id), ['condition' => $this->allGood()]);
        $this->actingAs($me)->post($submit, [])->assertSessionHas('msg', 'err:Please tick the box to confirm the checklist is right.');
        $this->actingAs($me)->post($submit, ['confirm' => '1'])->assertSessionHas('msg', 'Checklist sent. Nora can now see it and acknowledge it.');
        $this->assertNotNull(MoveInChecklist::first()->submitted_at);

        // Locked for both sides.
        $this->actingAs($nora)->post(route('checklists.save', $t->tenant_id), ['condition' => ['walls' => 'damaged']])
            ->assertSessionHas('msg', 'err:The checklist was already sent, so it cannot be changed.');
        $this->assertSame('good', MoveInChecklist::first()->items()->where('item_key', 'walls')->value('condition'));
    }

    public function test_landlord_acknowledges_after_it_was_sent(): void
    {
        [$t, $me, $nora] = $this->contract();
        $ack = route('checklists.acknowledge', $t->tenant_id);
        $this->actingAs($nora)->post($ack)->assertSessionHas('msg', 'err:The tenant has not sent the checklist yet.');

        $this->actingAs($me)->post(route('checklists.save', $t->tenant_id), ['condition' => $this->allGood()]);
        $this->actingAs($me)->post(route('checklists.submit', $t->tenant_id), ['confirm' => '1']);
        $this->actingAs($me)->post($ack)->assertForbidden();   // only the landlord acknowledges
        $this->actingAs($nora)->post($ack, ['landlord_note' => 'Thank you'])->assertSessionHas('msg', 'Acknowledged. The tenant can see it.');
        $this->assertNotNull(MoveInChecklist::first()->acknowledged_at);

        $this->actingAs($me)->get(route('checklists.show', $t->tenant_id))->assertSee('acknowledged by Nora')->assertSee('Thank you');
        $this->actingAs($me)->get(route('tenant.dashboard'))->assertSee('Sent and acknowledged');
    }

    public function test_an_ended_contract_shows_its_checklist_read_only(): void
    {
        [$t, $me] = $this->contract();
        $this->actingAs($me)->post(route('checklists.save', $t->tenant_id), ['condition' => ['walls' => 'damaged']]);
        $t->update(['status' => 'Left']);
        $this->actingAs($me)->get(route('checklists.show', $t->tenant_id))->assertOk()->assertSee('Has damage')->assertDontSee('Save checklist');
        $this->actingAs($me)->post(route('checklists.save', $t->tenant_id), ['condition' => ['walls' => 'good']])
            ->assertSessionHas('msg', 'err:This contract has ended. Its checklist can only be read.');
    }
}
