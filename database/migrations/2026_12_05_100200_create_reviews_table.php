<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ratings and feedback (1 to 5 stars and an optional comment) about a room, a landlord or the website itself.
 * Rooms and landlords: only by a tenant with a running or finished stay (tenancy_id), one review per stay and target
 * (target_key "room:12:stay:45" / "landlord:3:stay:45"; sending again edits it). The website: "site", one per person.
 * An admin can hide an abusive review (hidden_at); hidden reviews are not shown or counted, but are kept.
 * Ported from the final-updates branch (R3im0n), with the stay link and hiding added. Safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('reviews')) {
            Schema::create('reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');                 // who wrote it
                $table->string('type', 10);                         // room | landlord | site
                $table->unsignedInteger('room_id')->nullable();     // type room
                $table->unsignedInteger('landlord_id')->nullable(); // type landlord
                $table->unsignedInteger('tenancy_id')->nullable();  // the stay the review is about (room, landlord)
                $table->string('target_key', 60);
                $table->unsignedTinyInteger('rating');              // 1..5
                $table->text('comment')->nullable();                // plain text, up to 1000 characters
                $table->timestamp('hidden_at')->nullable();         // hidden by an admin (kept, not shown)
                $table->unsignedInteger('hidden_by')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'target_key']);
                $table->index(['type', 'room_id']);
                $table->index(['type', 'landlord_id']);
                $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
                $table->foreign('room_id')->references('room_id')->on('rooms')->cascadeOnDelete();
                $table->foreign('landlord_id')->references('user_id')->on('users')->cascadeOnDelete();
                $table->foreign('tenancy_id')->references('tenant_id')->on('tenants')->nullOnDelete();
                $table->foreign('hidden_by')->references('user_id')->on('users')->nullOnDelete();
            });
        } else {
            // The table came from the team branch: add what this version needs.
            Schema::table('reviews', function (Blueprint $table) {
                if (! Schema::hasColumn('reviews', 'tenancy_id')) {
                    $table->unsignedInteger('tenancy_id')->nullable();
                }
                if (! Schema::hasColumn('reviews', 'hidden_at')) {
                    $table->timestamp('hidden_at')->nullable();
                }
                if (! Schema::hasColumn('reviews', 'hidden_by')) {
                    $table->unsignedInteger('hidden_by')->nullable();
                }
            });
        }

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.reviews ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.reviews FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
