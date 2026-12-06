<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ending a contract early, and how serious a repair is. Ported from repair-reports/contracts (20237789), with the
 * request step added: either side asks (who, when, the last day, why); the other side confirms, or the contract
 * ends by itself once the contract's notice period has passed (App\Support\Terminations).
 * Additive (nullable columns only; severity has a default) and safe to run twice.
 */
return new class extends Migration
{
    private const TENANT_COLUMNS = ['termination_requested_by', 'termination_requested_at', 'termination_end_date', 'termination_reason', 'terminated_by', 'terminated_at'];

    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $has = fn (string $c) => Schema::hasColumn('tenants', $c);
            if (! $has('termination_requested_by')) {
                $table->string('termination_requested_by', 10)->nullable();   // tenant | landlord
            }
            if (! $has('termination_requested_at')) {
                $table->timestamp('termination_requested_at')->nullable();
            }
            if (! $has('termination_end_date')) {
                $table->date('termination_end_date')->nullable();             // the last day asked for
            }
            if (! $has('termination_reason')) {
                $table->text('termination_reason')->nullable();
            }
            if (! $has('terminated_by')) {
                $table->string('terminated_by', 20)->nullable();              // both | notice (ended after the notice period)
            }
            if (! $has('terminated_at')) {
                $table->timestamp('terminated_at')->nullable();
            }
        });

        if (! Schema::hasColumn('maintenance_requests', 'severity')) {
            Schema::table('maintenance_requests', function (Blueprint $table) {
                $table->string('severity', 20)->nullable()->default('Medium');   // Low | Medium | High | Emergency
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('maintenance_requests', 'severity')) {
            Schema::table('maintenance_requests', fn (Blueprint $table) => $table->dropColumn('severity'));
        }
        $existing = array_values(array_filter(self::TENANT_COLUMNS, fn ($c) => Schema::hasColumn('tenants', $c)));
        if ($existing) {
            Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
