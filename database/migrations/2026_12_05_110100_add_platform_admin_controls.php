<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Platform admin controls: an admin can suspend and restore an account (a suspended person is logged out and cannot
 * log in), and a short audit log keeps who did what. Ported from feature/lease-admin-update (Zhoul09).
 * Additive (two nullable columns, one new table with the Supabase lockdown) and safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'account_suspended_at')) {
                $table->timestamp('account_suspended_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'account_suspension_reason')) {
                $table->string('account_suspension_reason', 500)->nullable();
            }
        });

        if (! Schema::hasTable('admin_audit_logs')) {
            Schema::create('admin_audit_logs', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('admin_user_id')->nullable()->index();
                $table->string('action', 80);
                $table->string('subject_type', 80)->nullable();
                $table->string('subject_id', 100)->nullable();
                $table->string('summary', 500);
                $table->timestamp('created_at')->useCurrent()->index();
                $table->foreign('admin_user_id')->references('user_id')->on('users')->nullOnDelete();
            });
        }

        // Same protection as 2026_10_16_100010: no access through Supabase's public API.
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
DO $$
BEGIN
    ALTER TABLE public.admin_audit_logs ENABLE ROW LEVEL SECURITY;
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'anon')
       AND EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'authenticated') THEN
        REVOKE ALL ON TABLE public.admin_audit_logs FROM anon, authenticated;
        REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;
    END IF;
END
$$;
SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        $existing = array_values(array_filter(['account_suspended_at', 'account_suspension_reason'], fn ($c) => Schema::hasColumn('users', $c)));
        if ($existing) {
            Schema::table('users', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
