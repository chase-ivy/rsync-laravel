<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedInteger('tenancy_id')->nullable()->after('user_id')->index();
            $table->foreign('tenancy_id')->references('tenant_id')->on('tenants')->nullOnDelete();
        });

        // Backfill only unambiguous historical records: the payment date must fall within exactly one tenancy.
        DB::table('payments')->orderBy('payment_id')->chunkById(500, function ($payments): void {
            foreach ($payments as $payment) {
                $matches = DB::table('tenants')->where('user_id', $payment->user_id)
                    ->whereDate('start_date', '<=', $payment->date)
                    ->whereDate('end_date', '>=', $payment->date)
                    ->limit(2)->pluck('tenant_id');
                if ($matches->count() === 1) {
                    DB::table('payments')->where('payment_id', $payment->payment_id)->update(['tenancy_id' => $matches->first()]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropForeign(['tenancy_id']);
            $table->dropColumn('tenancy_id');
        });
    }
};
