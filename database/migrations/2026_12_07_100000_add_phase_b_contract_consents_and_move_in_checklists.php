<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase B:
 * - tenants: the separate ticks of the contract acceptance (house rules, privacy consent, the optional
 *   announcements), the browser that accepted, a SHA-256 code of the exact contract text that was accepted, and when
 *   old records were anonymised by the 5-year retention job.
 * - move_in_checklists / move_in_checklist_items / move_in_checklist_photos: the move-in check of a contract, per area
 *   and item (Good / Has damage / Missing, a note and up to 3 private photos). The tenant sends it, the landlord
 *   acknowledges it.
 * Additive only (nullable columns, three new tables locked down on Supabase) and safe to run twice.
 */
return new class extends Migration
{
    private const TENANT_COLUMNS = ['accepted_rules_at', 'consent_data_at', 'consent_announcements_at', 'accepted_user_agent', 'accepted_hash', 'records_anonymised_at'];

    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            foreach (['accepted_rules_at', 'consent_data_at', 'consent_announcements_at', 'records_anonymised_at'] as $col) {
                if (! Schema::hasColumn('tenants', $col)) {
                    $table->timestamp($col)->nullable();
                }
            }
            if (! Schema::hasColumn('tenants', 'accepted_user_agent')) {
                $table->string('accepted_user_agent', 255)->nullable();
            }
            if (! Schema::hasColumn('tenants', 'accepted_hash')) {
                $table->string('accepted_hash', 64)->nullable();
            }
        });

        if (! Schema::hasTable('move_in_checklists')) {
            Schema::create('move_in_checklists', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('tenancy_id')->unique();   // one move-in checklist per contract
                $table->timestamp('submitted_at')->nullable();      // the tenant sent it
                $table->timestamp('acknowledged_at')->nullable();   // the landlord saw and acknowledged it
                $table->string('landlord_note', 1000)->nullable();
                $table->timestamps();
                $table->foreign('tenancy_id')->references('tenant_id')->on('tenants')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('move_in_checklist_items')) {
            Schema::create('move_in_checklist_items', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('checklist_id')->index();
                $table->string('area', 20);                 // room, bathroom, furniture, appliances, keys
                $table->string('item_key', 40);             // e.g. walls, toilet, room_key
                $table->string('label', 80);
                $table->string('condition', 20)->nullable();   // good, damaged, missing (null = not checked yet)
                $table->string('note', 500)->nullable();
                $table->string('updated_by', 10)->nullable();  // tenant or landlord
                $table->timestamps();
                $table->unique(['checklist_id', 'item_key']);
                $table->foreign('checklist_id')->references('id')->on('move_in_checklists')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('move_in_checklist_photos')) {
            Schema::create('move_in_checklist_photos', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('item_id')->index();
                $table->string('filename', 100)->unique();   // random name, never the person's own file name
                $table->string('mime_type', 50);
                $table->unsignedInteger('file_size')->default(0);
                $table->unsignedInteger('uploaded_by')->nullable();
                $table->timestamp('created_at')->nullable()->useCurrent();
                $table->foreign('item_id')->references('id')->on('move_in_checklist_items')->cascadeOnDelete();
            });
        }

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.move_in_checklists ENABLE ROW LEVEL SECURITY;
    ALTER TABLE public.move_in_checklist_items ENABLE ROW LEVEL SECURITY;
    ALTER TABLE public.move_in_checklist_photos ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.move_in_checklists FROM anon, authenticated;
        REVOKE ALL ON TABLE public.move_in_checklist_items FROM anon, authenticated;
        REVOKE ALL ON TABLE public.move_in_checklist_photos FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('move_in_checklist_photos');
        Schema::dropIfExists('move_in_checklist_items');
        Schema::dropIfExists('move_in_checklists');
        $existing = array_values(array_filter(self::TENANT_COLUMNS, fn ($c) => Schema::hasColumn('tenants', $c)));
        if ($existing) {
            Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
