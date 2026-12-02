<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messages between a tenant and the room's landlord during a stay (one thread per contract), next to the
 * existing application threads. Additive only, no new tables:
 *
 * 1. tenants.application_id (nullable): the application the contract was made from. Filled when the
 *    landlord assigns a Verified applicant; older contracts are linked here by the same tenant + room
 *    (unique per applications.unique_application), only to a Verified application.
 *    Deleting the application only clears the link.
 * 2. application_messages.tenancy_id (nullable, FK tenants.tenant_id, cascade) and application_id becomes
 *    nullable: a message belongs to an application thread OR to a contract thread. On Postgres a check
 *    constraint keeps it to exactly one; the model checks it everywhere (App\Models\ApplicationMessage).
 *    message_reports, the admin list and the cascades keep working unchanged.
 *
 * Keys follow the real schema: tenants.tenant_id and applications.application_id are "increments"
 * (unsigned integer). No new table, so the RLS lockdown of 2026_10_16_100010 / 2026_11_25 still covers it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tenants', 'application_id')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->unsignedInteger('application_id')->nullable()->index();
                $table->foreign('application_id')->references('application_id')->on('applications')->nullOnDelete();
            });
        }

        // Older contracts: the Verified application of the same tenant for the same room (at most one).
        DB::statement(<<<'SQL'
UPDATE tenants SET application_id = (
    SELECT a.application_id FROM applications a
    WHERE a.user_id = tenants.user_id AND a.room_id = tenants.room_id AND a.status = 'Verified'
    LIMIT 1
)
WHERE application_id IS NULL
SQL);

        if (! Schema::hasColumn('application_messages', 'tenancy_id')) {
            Schema::table('application_messages', function (Blueprint $table) {
                $table->unsignedInteger('tenancy_id')->nullable();
                $table->index(['tenancy_id', 'id']);
                $table->foreign('tenancy_id')->references('tenant_id')->on('tenants')->cascadeOnDelete();
            });
            Schema::table('application_messages', function (Blueprint $table) {
                $table->unsignedInteger('application_id')->nullable()->change();
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE application_messages DROP CONSTRAINT IF EXISTS application_messages_one_thread');
            DB::statement('ALTER TABLE application_messages ADD CONSTRAINT application_messages_one_thread CHECK ((application_id IS NULL) <> (tenancy_id IS NULL))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE application_messages DROP CONSTRAINT IF EXISTS application_messages_one_thread');
        }
        if (Schema::hasColumn('application_messages', 'tenancy_id')) {
            DB::table('application_messages')->whereNull('application_id')->delete();   // contract threads go with the column
            Schema::table('application_messages', function (Blueprint $table) {
                $table->dropForeign(['tenancy_id']);
                $table->dropIndex(['tenancy_id', 'id']);
                $table->dropColumn('tenancy_id');
            });
            Schema::table('application_messages', function (Blueprint $table) {
                $table->unsignedInteger('application_id')->nullable(false)->change();
            });
        }
        if (Schema::hasColumn('tenants', 'application_id')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropForeign(['application_id']);
                $table->dropIndex(['application_id']);
                $table->dropColumn('application_id');
            });
        }
    }
};
