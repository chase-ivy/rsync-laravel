<?php

namespace Tests;

use App\Models\ContractTemplate;
use App\Models\User;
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

    /** A concrete, explicit "none" policy for fixtures that exercise tenant assignment. */
    protected function giveOwnerContractPolicy(User $owner): void
    {
        ContractTemplate::updateOrCreate(['user_id' => $owner->user_id], [
            'repairs_policy' => 'landlord',
            'advance_months' => 0,
            'deposit_months' => 0,
            'early_payment_days' => 7,
            'grace_period_days' => 5,
            'late_fee_type' => 'none',
            'late_fee_value' => 0,
            'deposit_return_days' => 30,
            'termination_notice_days' => 30,
            'terms' => [],
            'house_rules' => [],
        ]);
    }

    /**
     * Pages load their CSS/JS with @vite(...). Tests only check the HTML, so they don't
     * need "npm run build" — this tells Laravel not to look for the built files.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}