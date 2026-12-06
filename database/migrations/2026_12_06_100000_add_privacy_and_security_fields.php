<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase A (privacy and security):
 * - users: consent at sign-up (when and which version of the Terms and Privacy notice), when an account was
 *   anonymised after a deletion request, and when a landlord was approved without documents (listed before
 *   document checks started, see the next migration).
 * - password_resets: wrong tries counted in the database (not the session) and the code stored hashed.
 * - tenants: the legal ground a landlord picked when asking to end a contract early (RA 9653 Sec. 9).
 * - account_deletion_requests: a person asks to delete their account; an admin carries it out.
 * Additive only (nullable columns, one new table locked down on Supabase) and safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'consented_at')) {
                $table->timestamp('consented_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'consent_version')) {
                $table->string('consent_version', 20)->nullable();
            }
            if (! Schema::hasColumn('users', 'anonymised_at')) {
                $table->timestamp('anonymised_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'approved_without_documents_at')) {
                $table->timestamp('approved_without_documents_at')->nullable();
            }
        });

        Schema::table('password_resets', function (Blueprint $table) {
            if (! Schema::hasColumn('password_resets', 'attempts')) {
                $table->unsignedSmallInteger('attempts')->default(0);
            }
            if (! Schema::hasColumn('password_resets', 'code_hash')) {
                $table->string('code_hash', 255)->nullable();
            }
        });

        Schema::table('tenants', function (Blueprint $table) {
            if (! Schema::hasColumn('tenants', 'termination_ground')) {
                $table->string('termination_ground', 40)->nullable();
            }
        });

        if (! Schema::hasTable('account_deletion_requests')) {
            Schema::create('account_deletion_requests', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('user_id')->nullable()->index();
                $table->string('reason', 500)->nullable();
                $table->string('status', 20)->default('Pending')->index();   // Pending, Done, Cancelled, Refused
                $table->timestamp('requested_at')->useCurrent();
                $table->timestamp('decided_at')->nullable();
                $table->unsignedInteger('decided_by')->nullable();
                $table->string('decision_note', 500)->nullable();
                $table->foreign('user_id')->references('user_id')->on('users')->nullOnDelete();
                $table->foreign('decided_by')->references('user_id')->on('users')->nullOnDelete();
            });
        }

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.account_deletion_requests ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.account_deletion_requests FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_deletion_requests');
        foreach (['users' => ['consented_at', 'consent_version', 'anonymised_at', 'approved_without_documents_at'],
            'password_resets' => ['attempts', 'code_hash'], 'tenants' => ['termination_ground']] as $tableName => $cols) {
            $existing = array_values(array_filter($cols, fn ($c) => Schema::hasColumn($tableName, $c)));
            if ($existing) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($existing));
            }
        }
    }
};
