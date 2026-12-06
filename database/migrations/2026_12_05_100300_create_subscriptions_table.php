<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A landlord's / sublessor's subscription plan (Starter, Professional, Enterprise; see Subscription::PLANS).
 * One row per person, changed in place when they subscribe, upgrade, downgrade or cancel. No row = the person
 * never picked a plan. A downgrade or cancel takes effect at the end of the paid period (pending_plan, ends_at).
 * Ported from the final-updates branch (R3im0n), with the effective-date columns added. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscriptions')) {
            Schema::create('subscriptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->unique();
                $table->string('plan', 20);                        // starter | professional | enterprise
                $table->string('billing', 10)->default('monthly'); // monthly | annual
                $table->string('status', 10)->default('Active');   // Active | Cancelled
                $table->decimal('amount', 10, 2)->default(0);      // price of one billing period
                $table->string('reference', 20)->nullable();       // receipt number of the last change
                $table->timestamp('started_at')->nullable();
                $table->timestamp('renews_at')->nullable();        // end of the paid period; null for the free plan
                $table->timestamp('cancelled_at')->nullable();     // when Cancel was pressed
                $table->timestamp('ends_at')->nullable();          // a cancelled paid plan keeps working until then
                $table->string('pending_plan', 20)->nullable();    // a downgrade waiting for the end of the period
                $table->timestamp('trial_ends_at')->nullable();    // plan chosen at sign-up: 14 free days first
                $table->timestamps();

                $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            });
        } else {
            Schema::table('subscriptions', function (Blueprint $table) {
                if (! Schema::hasColumn('subscriptions', 'ends_at')) {
                    $table->timestamp('ends_at')->nullable();
                }
                if (! Schema::hasColumn('subscriptions', 'pending_plan')) {
                    $table->string('pending_plan', 20)->nullable();
                }
                if (! Schema::hasColumn('subscriptions', 'trial_ends_at')) {
                    $table->timestamp('trial_ends_at')->nullable();
                }
            });
        }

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
