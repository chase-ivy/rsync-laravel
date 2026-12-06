<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * bills — one row per amount a tenant has to pay: the monthly rent (made automatically from the contract)
 * or a water / electricity / internet / other bill the landlord adds.
 * status: unpaid → reported (the tenant says they paid) → paid (the landlord confirmed); the landlord may also go
 * straight from unpaid to paid.
 * reminders_sent: which reminders already went out (e.g. ["lead_7","lead_1"]), so none is ever sent twice.
 *
 * Additive only: one new table. Ending a contract keeps its bills; deleting the contract row removes them.
 * (Ported from the billsNotification branch by R3im0n.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bills', function (Blueprint $table) {
            $table->increments('bill_id');
            $table->unsignedInteger('tenancy_id');   // tenants.tenant_id (the contract)
            $table->string('type', 20);                 // rent, water, electricity, internet, other
            $table->string('label', 60)->nullable();    // e.g. "November water"; required for "other"
            $table->decimal('amount', 10, 2);
            $table->date('due_date')->index();
            $table->string('status', 10)->default('unpaid')->index();
            $table->timestamp('reported_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('reminders_sent')->nullable();
            $table->timestamps();

            $table->index(['tenancy_id', 'status']);

            $table->foreign('tenancy_id')->references('tenant_id')->on('tenants')->cascadeOnDelete();
        });

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.bills ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.bills FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bills');
    }
};
