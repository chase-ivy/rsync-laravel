<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A landlord's / sublessor's subscription plan (Starter, Professional, Enterprise; see Subscription::PLANS).
 * One row per person, changed in place when they subscribe, upgrade, downgrade or cancel. No row = the person
 * never picked a plan. Additive only: one new table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->string('plan', 20);                       // starter | professional | enterprise
            $table->string('billing', 10)->default('monthly'); // monthly | annual
            $table->string('status', 10)->default('Active');   // Active | Cancelled
            $table->decimal('amount', 10, 2)->default(0);      // price of one billing period
            $table->string('reference', 20)->nullable();       // receipt number of the last change
            $table->timestamp('started_at')->nullable();
            $table->timestamp('renews_at')->nullable();        // null for the free plan
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
        });

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.subscriptions ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.subscriptions FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
