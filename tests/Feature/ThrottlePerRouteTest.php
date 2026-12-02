<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Busy use of one throttled form must not block a different form (QA: 429 on Change password). */
class ThrottlePerRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_route_has_its_own_limit(): void
    {
        $u = User::create(['name' => 'Lan Lord', 'age' => 30, 'email' => 'l@gmail.com', 'password' => Hash::make('Secret123!'), 'role' => 'landlord']);
        $u->markEmailAsVerified();

        // Use up the profile form's limit (10 a minute).
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($u)->post('/account/profile', []);
        }
        $this->actingAs($u)->post('/account/profile', [])->assertStatus(429);

        // Change password still answers normally (validation error, not 429).
        $res = $this->actingAs($u)->post('/account/password', []);
        $this->assertNotSame(429, $res->getStatusCode());
    }
}
