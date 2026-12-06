<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When each side agreed to end the contract early (both set = ended by mutual agreement).
 * Ported from repair-reports/contracts (20237789). Additive and safe to run twice.
 */
return new class extends Migration
{
    private const COLUMNS = ['tenant_termination_confirmed_at', 'landlord_termination_confirmed_at'];

    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            foreach (self::COLUMNS as $c) {
                if (! Schema::hasColumn('tenants', $c)) {
                    $table->timestamp($c)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        $existing = array_values(array_filter(self::COLUMNS, fn ($c) => Schema::hasColumn('tenants', $c)));
        if ($existing) {
            Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn($existing));
        }
    }
};
