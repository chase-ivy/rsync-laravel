<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Photos a tenant attaches to a repair request (up to 5 per request). The files are private
 * (App\Support\MaintenancePhotos): only the request's tenant, the room's landlord and admins can open them,
 * through GET /maintenance-images/{image}. This table only keeps the stored file name.
 *
 * Additive only: one new table. Deleting a request removes its photo rows too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_request_images', function (Blueprint $table) {
            $table->increments('image_id');
            $table->unsignedInteger('request_id')->index();
            $table->string('filename', 100)->unique();   // random name, e.g. 9b1d….webp (never the tenant's own file name)
            $table->string('mime_type', 50);
            $table->unsignedInteger('file_size')->default(0);   // bytes
            $table->timestamp('created_at')->nullable()->useCurrent();

            $table->foreign('request_id')->references('request_id')->on('maintenance_requests')->cascadeOnDelete();
        });

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.maintenance_request_images ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.maintenance_request_images FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_request_images');
    }
};
