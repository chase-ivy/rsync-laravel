<?php

namespace Tests\Feature\PhaseA;

use App\Models\Room;
use App\Models\Tenancy;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/** Small helpers shared by the Phase A tests. */
trait PhaseATestHelpers
{
    protected function person(string $email, string $role = 'tenant', string $name = 'Person One', array $extra = []): User
    {
        $u = User::create(['name' => $name, 'age' => 22, 'email' => $email, 'password' => Hash::make('Secret123'), 'role' => $role]);
        $u->forceFill(['birthday' => '2003-01-01', 'contact_number' => '09171234567'] + $extra)->save();
        $u->markEmailAsVerified();

        return $u;
    }

    protected function roomOf(User $owner, string $name = 'Room 1', float $price = 5000, int $max = 2): Room
    {
        return Room::create(['owner_id' => $owner->user_id, 'room_name' => $name, 'price' => $price, 'max_occupants' => $max, 'status' => 'Available', 'description' => 'A quiet room near the school.', 'address' => '12 Lower Magsaysay Ave, Brgy. Lourdes']);
    }

    protected function stay(User $tenant, Room $room, array $extra = []): Tenancy
    {
        return Tenancy::create($extra + ['user_id' => $tenant->user_id, 'room_id' => $room->room_id, 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'status' => 'Active', 'monthly_rent' => (float) $room->price]);
    }
}
