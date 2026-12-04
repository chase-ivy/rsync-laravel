<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedInteger('tenancy_id')->nullable()->index();
            $table->foreign('tenancy_id')->references('tenant_id')->on('tenants')->nullOnDelete();
        });

        // Associate only records with one clear tenancy based on tenant and transaction date.
        DB::table('transactions')->whereNotNull('user_id')->orderBy('transaction_id')->chunk(500, function ($rows): void {
            foreach ($rows as $row) {
                $matches = DB::table('tenants')->where('user_id', $row->user_id)
                    ->whereDate('start_date', '<=', $row->date)
                    ->whereDate('end_date', '>=', $row->date)
                    ->limit(2)->pluck('tenant_id');
                if ($matches->count() === 1) {
                    DB::table('transactions')->where('transaction_id', $row->transaction_id)->update(['tenancy_id' => $matches->first()]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropForeign(['tenancy_id']);
            $table->dropColumn('tenancy_id');
        });
    }
};
