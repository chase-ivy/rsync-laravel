<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Questions about a room from people who may not have an account yet ("Ask the landlord" on the room page).
 * The landlord reads them on the Applicants page and gets a notice. The visitor's contact is stored only for the
 * landlord of that room. Ported from the final-updates branch (R3im0n). Additive: one new table, safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('room_inquiries')) {
            Schema::create('room_inquiries', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('room_id');
                $table->unsignedInteger('user_id')->nullable();   // set when a logged-in person asked
                $table->string('name', 100);
                $table->string('contact', 120);                   // the email address or phone number to answer to
                $table->text('message');                          // plain text, up to 1000 characters (checked by the app)
                $table->timestamp('created_at')->nullable()->useCurrent();

                $table->index(['room_id', 'id']);
                $table->foreign('room_id')->references('room_id')->on('rooms')->cascadeOnDelete();
                $table->foreign('user_id')->references('user_id')->on('users')->nullOnDelete();
            });
        }

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.room_inquiries ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.room_inquiries FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('room_inquiries');
    }
};
