<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Review;
use App\Models\Room;
use App\Models\Subscription;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Bugs found by the Baseline 18 QA (design/merge6/qa/qa-report.md), one test per fix. */
class MergeSixQaFixesTest extends TestCase
{
    use RefreshDatabase;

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

    private function roomForm(string $name): array
    {
        return ['room_name' => $name, 'address' => '12 Lower Magsaysay Ave', 'price' => '3900', 'max_occupants' => '2',
            'description' => 'Quiet room near the school, with a bed, a study table and a window. No pets.', 'images' => [UploadedFile::fake()->image('c.jpg')]];
    }

    /** QA B2: a waiting downgrade could be dodged by adding rooms before it starts. */
    public function test_rooms_cannot_be_added_past_the_limit_of_a_waiting_downgrade(): void
    {
        $me = $this->user('l@gmail.com', 'landlord');
        Subscription::startFromSignUp($me, 'professional');   // trial: renews in 14 days
        $this->actingAs($me)->post('/landlord/subscription/downgrade', ['plan' => 'starter'])->assertSessionHas('sub_msg');
        $this->assertSame('starter', Subscription::first()->pending_plan);

        $this->post('/landlord/rooms', $this->roomForm('First Room'));
        $this->assertSame(1, Room::where('owner_id', $me->user_id)->count());   // fits Starter

        $this->post('/landlord/rooms', $this->roomForm('Second Room'));
        $this->assertSame(1, Room::where('owner_id', $me->user_id)->count(), 'a second room would not fit the waiting Starter plan');
        [$ok, $why] = Subscription::canAddRoom($me);
        $this->assertFalse($ok);
        $this->assertStringContainsString('Keep Professional', $why);

        // Keep the plan: adding works again.
        $this->post('/landlord/subscription/keep');
        $this->post('/landlord/rooms', $this->roomForm('Second Room'));
        $this->assertSame(2, Room::where('owner_id', $me->user_id)->count());
    }

    /** QA B3: searches on Admin → Accounts and the landlord Money pages ignore case (Postgres LIKE does not). */
    public function test_account_and_money_searches_ignore_case_and_treat_wildcards_as_text(): void
    {
        $admin = $this->user('admin@gmail.com', 'admin', 'Admin');
        $this->user('maria.santos@gmail.com', 'tenant', 'Maria Santos');
        $this->user('juan@gmail.com', 'tenant', 'Juan Cruz');
        $this->actingAs($admin)->get('/admin/accounts?q=MARIA')->assertOk()->assertSee('maria.santos@gmail.com')->assertDontSee('juan@gmail.com');
        $this->get('/admin/accounts?q=%25')->assertOk()->assertDontSee('maria.santos@gmail.com');

        $landlord = $this->user('l@gmail.com', 'landlord', 'Lara');
        $tenant = User::where('email', 'maria.santos@gmail.com')->first();
        $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => 'Pine Loft', 'price' => 4000, 'status' => 'Occupied', 'max_occupants' => 1]);
        $t = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'Active']);
        Payment::create(['user_id' => $tenant->user_id, 'tenancy_id' => $t->tenant_id, 'amount' => 4321, 'date' => '2026-11-01', 'status' => 'Pending']);
        $this->actingAs($landlord)->get('/landlord/finance?q=pine%20LOFT')->assertOk()->assertSee('4,321');
        $this->get('/landlord/finance?q=maria')->assertOk()->assertSee('4,321');
        $this->get('/landlord/finance?q=_')->assertOk()->assertDontSee('4,321');
    }

    /** QA P1: the landlord's Ratings page used one query per room. */
    public function test_landlord_reviews_page_uses_the_same_queries_for_many_rooms(): void
    {
        $landlord = $this->user('l@gmail.com', 'landlord');
        $tenant = $this->user('t@gmail.com', 'tenant');
        $count = function () use ($landlord) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($landlord)->get('/landlord/reviews')->assertOk();
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $make = function (int $i) use ($landlord, $tenant) {
            $room = Room::create(['owner_id' => $landlord->user_id, 'room_name' => "Room {$i}", 'price' => 4000, 'status' => 'Available', 'max_occupants' => 1]);
            $t = Tenancy::create(['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-01-01', 'end_date' => '2026-06-01', 'status' => 'Left']);
            Review::create(['user_id' => $tenant->user_id, 'type' => 'room', 'room_id' => $room->room_id, 'tenancy_id' => $t->tenant_id,
                'target_key' => Review::key('room', $room->room_id, $t->tenant_id), 'rating' => $i % 5 + 1]);
        };
        $make(1);
        $few = $count();
        foreach (range(2, 8) as $i) {
            $make($i);
        }
        $this->assertSame($few, $count());
        $this->get('/landlord/reviews')->assertSee('Room 8');
    }

    /** QA B1: rolling back the payment / transaction links failed on SQLite (the index outlived the column). */
    public function test_the_new_migrations_roll_back_and_run_again_on_sqlite(): void
    {
        $file = sys_get_temp_dir() . '/rsync-qa-migrate-' . uniqid() . '.sqlite';
        touch($file);
        config(['database.connections.qa_tmp' => ['driver' => 'sqlite', 'database' => $file, 'prefix' => '', 'foreign_key_constraints' => true]]);
        try {
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'qa_tmp', '--force' => true]));
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--database' => 'qa_tmp', '--step' => 12, '--force' => true]), Artisan::output());
            $this->assertFalse(DB::connection('qa_tmp')->getSchemaBuilder()->hasColumn('payments', 'tenancy_id'));
            $this->assertSame(0, Artisan::call('migrate', ['--database' => 'qa_tmp', '--force' => true]));
            $this->assertTrue(DB::connection('qa_tmp')->getSchemaBuilder()->hasColumn('transactions', 'tenancy_id'));
        } finally {
            DB::purge('qa_tmp');
            @unlink($file);
        }
    }
}
