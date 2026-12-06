<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Long-term contract controls on the landlord's contract format and on each contract's saved copy:
 * deposit in months of rent, how many days early rent may be paid, grace period, late charge (none / fixed / percent),
 * days to return the deposit, and the written notice needed to end the contract early.
 * Null = not chosen (older contracts show "not recorded"). Ported from feature/lease-admin-update (Zhoul09).
 * Additive (nullable columns only) and safe to run twice.
 */
return new class extends Migration
{
    private const COLUMNS = ['deposit_months', 'early_payment_days', 'grace_period_days', 'late_fee_type', 'late_fee_value', 'deposit_return_days', 'termination_notice_days'];

    public function up(): void
    {
        foreach (['contract_templates', 'tenants'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $has = fn (string $c) => Schema::hasColumn($tableName, $c);
                if (! $has('deposit_months')) {
                    $table->unsignedTinyInteger('deposit_months')->nullable();
                }
                if (! $has('early_payment_days')) {
                    $table->unsignedTinyInteger('early_payment_days')->nullable();
                }
                if (! $has('grace_period_days')) {
                    $table->unsignedTinyInteger('grace_period_days')->nullable();
                }
                if (! $has('late_fee_type')) {
                    $table->string('late_fee_type', 12)->nullable();          // none | fixed | percent
                }
                if (! $has('late_fee_value')) {
                    $table->decimal('late_fee_value', 10, 2)->nullable();
                }
                if (! $has('deposit_return_days')) {
                    $table->unsignedSmallInteger('deposit_return_days')->nullable();
                }
                if (! $has('termination_notice_days')) {
                    $table->unsignedSmallInteger('termination_notice_days')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['tenants', 'contract_templates'] as $tableName) {
            $existing = array_values(array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn($tableName, $c)));
            if ($existing) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($existing));
            }
        }
    }
};
