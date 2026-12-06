<?php

namespace Tests\Feature\PhaseB;

use App\Models\ApplicationMessage;
use App\Models\MoveInChecklist;
use App\Models\MoveInChecklistPhoto;
use App\Models\Payment;
use App\Models\Room;
use App\Models\RoomApplication;
use App\Models\Tenancy;
use App\Models\User;
use App\Support\Retention;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase B: the two retention rules the Privacy notice promises (open item 3 of Phase A), run by the daily job.
 * Valid IDs: 30 days after the last application or contract ended. Contract records: anonymised after 5 years.
 */
class RetentionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.photos.driver' => 'local']);
        Storage::fake('local');
        $this->travelTo(\Carbon\Carbon::parse('2026-12-06 09:00', 'Asia/Manila'));
    }

    private function tenant(string $email, ?string $uploaded = '2026-01-01'): User
    {
        $u = User::create(['name' => 'T ' . $email, 'age' => 21, 'email' => $email, 'password' => Hash::make('x'), 'role' => 'tenant']);
        $u->forceFill(['valid_id' => 'id-' . $email . '.jpg', 'valid_id_uploaded_at' => $uploaded])->save();
        Storage::disk('local')->put('permits/id-' . $email . '.jpg', 'x');

        return $u;
    }

    private function room(): Room
    {
        $l = User::create(['name' => 'Nora L', 'age' => 30, 'email' => 'l' . uniqid() . '@gmail.com', 'password' => Hash::make('x'), 'role' => 'landlord']);

        return Room::create(['owner_id' => $l->user_id, 'room_name' => 'R', 'price' => 4000, 'max_occupants' => 2, 'status' => 'Available']);
    }

    public function test_valid_ids_go_30_days_after_the_last_contract_or_application_ended(): void
    {
        $room = $this->room();
        $old = $this->tenant('old@gmail.com');           // contract ended 40 days ago: removed
        Tenancy::create(['user_id' => $old->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => now()->subDays(40)->toDateString(), 'status' => 'Left']);
        $recent = $this->tenant('recent@gmail.com');     // ended 10 days ago: kept
        Tenancy::create(['user_id' => $recent->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => now()->subDays(10)->toDateString(), 'status' => 'Left']);
        $renting = $this->tenant('renting@gmail.com');   // running contract: kept
        Tenancy::create(['user_id' => $renting->user_id, 'room_id' => $room->room_id, 'start_date' => '2025-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        $applying = $this->tenant('applying@gmail.com'); // open application, even an old one: kept
        RoomApplication::create(['user_id' => $applying->user_id, 'room_id' => $room->room_id, 'status' => 'Pending', 'applied_at' => now()->subMonths(3)]);
        $rejected = $this->tenant('rejected@gmail.com'); // rejected 2 months ago: removed
        RoomApplication::create(['user_id' => $rejected->user_id, 'room_id' => $room->room_id, 'status' => 'Rejected', 'applied_at' => now()->subMonths(2)]);
        $fresh = $this->tenant('fresh@gmail.com', now()->subDays(3)->toDateTimeString());   // just uploaded, nothing yet: kept

        $this->assertSame(2, Retention::validIds());

        $this->assertNull($old->fresh()->valid_id);
        $this->assertNull($rejected->fresh()->valid_id);
        Storage::disk('local')->assertMissing('permits/id-old@gmail.com.jpg');
        foreach ([$recent, $renting, $applying, $fresh] as $u) {
            $this->assertNotNull($u->fresh()->valid_id, $u->email);
        }
    }

    public function test_contracts_after_five_years_are_anonymised_or_deleted(): void
    {
        $room = $this->room();
        $u = $this->tenant('t@gmail.com');
        $kept = Tenancy::create(['user_id' => $u->user_id, 'room_id' => $room->room_id, 'start_date' => '2020-01-01', 'end_date' => '2021-06-01', 'status' => 'Left', 'accepted_ip' => '1.2.3.4', 'accepted_user_agent' => 'Phone']);
        $kept->forceFill(['termination_reason' => 'Private reason'])->save();
        Payment::create(['user_id' => $u->user_id, 'tenancy_id' => $kept->tenant_id, 'amount' => 4000, 'date' => '2021-01-01', 'status' => 'Verified']);
        ApplicationMessage::create(['tenancy_id' => $kept->tenant_id, 'sender_id' => $u->user_id, 'body' => 'old private message']);
        $list = MoveInChecklist::for($kept);
        $item = $list->items()->first();
        Storage::disk('local')->put('checklists/old.jpg', 'x');
        MoveInChecklistPhoto::create(['item_id' => $item->id, 'filename' => 'old.jpg', 'mime_type' => 'image/jpeg', 'created_at' => now()]);

        $gone = Tenancy::create(['user_id' => $u->user_id, 'room_id' => $room->room_id, 'start_date' => '2019-01-01', 'end_date' => '2020-01-01', 'status' => 'Left']);
        $young = Tenancy::create(['user_id' => $u->user_id, 'room_id' => $room->room_id, 'start_date' => '2023-01-01', 'end_date' => '2024-01-01', 'status' => 'Left', 'accepted_ip' => '5.6.7.8']);

        $this->assertSame([1, 1], Retention::oldContracts());

        $kept->refresh();
        $this->assertNotNull($kept->records_anonymised_at);
        $this->assertNull($kept->accepted_ip);
        $this->assertNull($kept->accepted_user_agent);
        $this->assertNull($kept->termination_reason);
        $this->assertSame(1, Payment::where('tenancy_id', $kept->tenant_id)->count());   // the money record stays
        $this->assertSame(0, ApplicationMessage::where('tenancy_id', $kept->tenant_id)->count());
        $this->assertSame(0, MoveInChecklist::count());
        Storage::disk('local')->assertMissing('checklists/old.jpg');
        $this->assertNull(Tenancy::find($gone->tenant_id));
        $this->assertSame('5.6.7.8', $young->fresh()->accepted_ip);   // under 5 years: untouched

        $this->assertSame([0, 0], Retention::oldContracts());   // safe to run again
    }

    public function test_the_daily_job_runs_both_rules(): void
    {
        $result = Retention::purge();
        $this->assertArrayHasKey('valid_ids', $result);
        $this->assertArrayHasKey('contracts_anonymised', $result);
        $this->assertArrayHasKey('contracts_deleted', $result);
        $this->get(route('privacy'))->assertSee('Deleted automatically 30 days after your last application or contract ends');
    }
}
