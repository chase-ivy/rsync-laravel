<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messages between a tenant and the landlord about one application (one thread per applications row),
 * and reports of a message to the admin (one per person per message).
 *
 * Additive only: two new tables, nothing else changes. Keys follow the real schema:
 * applications.application_id and users.user_id (both "increments"). Deleting an application, a user
 * or a message removes its messages / reports too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('application_id');
            $table->unsignedInteger('sender_id')->index();
            $table->text('body');                       // plain text, up to 1000 characters (checked by the app)
            $table->timestamp('read_at')->nullable();   // when the other person saw it
            $table->timestamps();

            $table->index(['application_id', 'id']);
            $table->foreign('application_id')->references('application_id')->on('applications')->cascadeOnDelete();
            $table->foreign('sender_id')->references('user_id')->on('users')->cascadeOnDelete();
        });

        Schema::create('message_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('message_id');
            $table->unsignedInteger('reporter_id')->index();
            $table->string('reason', 200)->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->unique(['message_id', 'reporter_id']);
            $table->foreign('message_id')->references('id')->on('application_messages')->cascadeOnDelete();
            $table->foreign('reporter_id')->references('user_id')->on('users')->cascadeOnDelete();
        });

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.application_messages ENABLE ROW LEVEL SECURITY;
    ALTER TABLE public.message_reports ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.application_messages FROM anon, authenticated;
        REVOKE ALL ON TABLE public.message_reports FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('message_reports');
        Schema::dropIfExists('application_messages');
    }
};
