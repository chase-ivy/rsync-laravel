<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * SAFETY: tests wipe and rebuild their database. This check runs as soon as the test
     * application boots — BEFORE any database work — and refuses everything except a
     * throwaway database, so tests can never touch Supabase or your real data.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $default = $app['config']->get('database.default');
        $driver = $app['config']->get("database.connections.$default.driver");
        $database = (string) $app['config']->get("database.connections.$default.database");

        $safe = ($driver === 'sqlite' && $database === ':memory:') || str_ends_with($database, '_test');

        if (! $safe) {
            throw new RuntimeException(
                "Refusing to run tests on database '$database'. Tests may only use SQLite :memory: "
                . "(the phpunit.xml default) or a database whose name ends in _test."
            );
        }

                return $app;
    }

    /**
     * Pages load their CSS/JS with @vite(...). Tests only check the HTML, so they don't
     * need "npm run build" — this tells Laravel not to look for the built files.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Phase A: rooms are public only when their landlord is approved (users.verified). Landlords and sublessors
        // made by tests start approved, like every landlord who listed rooms before the rule (migration
        // 2026_12_06_100100). Tests about unapproved landlords set verified = false themselves
        // (see Tests\Feature\PhaseA\RoomVisibilityTest).
        \App\Models\User::creating(function (\App\Models\User $u) {
            if (in_array($u->role, ['landlord', 'sublessor'], true) && ! array_key_exists('verified', $u->getAttributes())) {
                $u->verified = true;
            }
        });
        // Rooms made by tests without an owner get one approved fixture landlord, so the public lists (which show
        // only rooms of approved landlords) behave as before. Pass 'owner_id' => null explicitly to keep none.
        \App\Models\Room::creating(function (\App\Models\Room $r) {
            if (! array_key_exists('owner_id', $r->getAttributes())) {
                $r->owner_id = \App\Models\User::firstOrCreate(
                    ['email' => 'fixture-landlord@rsync.test'],
                    ['name' => 'Fixture Landlord', 'password' => 'x', 'role' => 'landlord'],
                )->user_id;
            }
        });
    }
}