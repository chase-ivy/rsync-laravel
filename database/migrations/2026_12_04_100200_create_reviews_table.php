<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ratings and feedback (1 to 5 stars and an optional comment) about a room, a landlord or the website itself.
 * `type` says which; `target_key` ("room:12", "landlord:3", "site") lets the database keep one review per person
 * and target (sending again edits it). Rooms and landlords can only be rated by tenants who rented there
 * (checked by the app). Additive only: one new table. Deleting a user, room or landlord removes their reviews.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');                 // who wrote it
            $table->string('type', 10);                         // room | landlord | site
            $table->unsignedInteger('room_id')->nullable();     // type room
            $table->unsignedInteger('landlord_id')->nullable(); // type landlord
            $table->string('target_key', 40);
            $table->unsignedTinyInteger('rating');              // 1..5
            $table->text('comment')->nullable();                // plain text, up to 1000 characters
            $table->timestamps();

            $table->unique(['user_id', 'target_key']);
            $table->index(['type', 'room_id']);
            $table->index(['type', 'landlord_id']);
            $table->foreign('user_id')->references('user_id')->on('users')->cascadeOnDelete();
            $table->foreign('room_id')->references('room_id')->on('rooms')->cascadeOnDelete();
            $table->foreign('landlord_id')->references('user_id')->on('users')->cascadeOnDelete();
        });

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
