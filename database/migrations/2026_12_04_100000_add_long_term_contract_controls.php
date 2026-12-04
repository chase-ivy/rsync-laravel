<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_templates', function (Blueprint $table) {
            $table->unsignedTinyInteger('deposit_months')->nullable();
            $table->unsignedTinyInteger('early_payment_days')->nullable();
            $table->unsignedTinyInteger('grace_period_days')->nullable();
            $table->string('late_fee_type', 12)->nullable();
            $table->decimal('late_fee_value', 10, 2)->nullable();
            $table->unsignedSmallInteger('deposit_return_days')->nullable();
            $table->unsignedSmallInteger('termination_notice_days')->nullable();
        });

        Schema::table('tenants', function (Blueprint $table) {
            $table->unsignedTinyInteger('deposit_months')->nullable();
            $table->unsignedTinyInteger('early_payment_days')->nullable();
            $table->unsignedTinyInteger('grace_period_days')->nullable();
            $table->string('late_fee_type', 12)->nullable();
            $table->decimal('late_fee_value', 10, 2)->nullable();
            $table->unsignedSmallInteger('deposit_return_days')->nullable();
            $table->unsignedSmallInteger('termination_notice_days')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['deposit_months', 'early_payment_days', 'grace_period_days', 'late_fee_type', 'late_fee_value', 'deposit_return_days', 'termination_notice_days']);
        });

        Schema::table('contract_templates', function (Blueprint $table) {
            $table->dropColumn(['deposit_months', 'early_payment_days', 'grace_period_days', 'late_fee_type', 'late_fee_value', 'deposit_return_days', 'termination_notice_days']);
        });
    }
};
