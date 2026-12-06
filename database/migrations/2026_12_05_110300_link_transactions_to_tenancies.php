<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * transactions.tenancy_id: the contract a record belongs to, so a landlord sees only the records of their own rooms.
 * Older rows are linked only when exactly one contract of that tenant covers the date; others stay unlinked (null)
 * and are not shown to landlords. Ported from feature/lease-admin-update (Zhoul09). Additive and safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('transactions', 'tenancy_id')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->unsignedInteger('tenancy_id')->nullable()->index();
                $table->foreign('tenancy_id')->references('tenant_id')->on('tenants')->nullOnDelete();
            });
        }

        DB::table('transactions')->whereNull('tenancy_id')->whereNotNull('user_id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    if (! $row->date) {
                        continue;
                    }
                    $matches = DB::table('tenants')->where('user_id', $row->user_id)
                        ->whereDate('start_date', '<=', $row->date)
                        ->whereDate('end_date', '>=', $row->date)
                        ->limit(2)->pluck('tenant_id');
                    if ($matches->count() === 1) {
                        DB::table('transactions')->where('transaction_id', $row->transaction_id)->update(['tenancy_id' => $matches->first()]);
                    }
                }
            }, 'transaction_id');
    }

    public function down(): void
    {
        if (Schema::hasColumn('transactions', 'tenancy_id')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropForeign(['tenancy_id']);
                // SQLite cannot drop a column that is still indexed; Postgres drops the index with the column anyway.
                $table->dropIndex(['tenancy_id']);
                $table->dropColumn('tenancy_id');
            });
        }
    }
};
