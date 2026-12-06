<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Detailed repair and damage terms (move-in condition, who repairs what, damage charges, reporting, move-out check)
 * on the landlord's contract format and on each contract's saved copy. JSON: section key => list of lines.
 * Null = the standard wording (ContractDefaults::REPAIR_TERMS). Ported from repair-reports/contracts (20237789).
 * Additive and safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['contract_templates', 'tenants'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'repair_terms')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->json('repair_terms')->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['tenants', 'contract_templates'] as $tableName) {
            if (Schema::hasColumn($tableName, 'repair_terms')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('repair_terms'));
            }
        }
    }
};
