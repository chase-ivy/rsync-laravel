<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UI/UX table fixes:
 *  - rooms.status can be "Under Maintenance" (Room Page rule: Available / Occupied / Under Maintenance)
 *  - maintenance_requests.status can be "Cancelled" (tenant may cancel a request nobody has started)
 *  - payments get a payment method and an optional reference number (Payment Screen rule)
 * The old "enum" columns are CHECK constraints, so they are replaced by plain short text columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->loosen('rooms', 'status', 'Available');
        $this->loosen('maintenance_requests', 'status', 'Pending');
        $this->loosen('payments', 'status', 'Pending');

        Schema::table('payments', function (Blueprint $table) {
            $table->string('method', 30)->nullable();
            $table->string('reference', 60)->nullable();
            $table->string('note', 200)->nullable();   // why an admin rejected the payment
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['method', 'reference', 'note']);
        });
    }

    /** enum (CHECK constraint) -> string(20), keeping the default. */
    private function loosen(string $table, string $column, string $default): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_{$column}_check");
            DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} TYPE VARCHAR(20)");

            return;
        }

        Schema::table($table, function (Blueprint $t) use ($column, $default) {
            $t->string($column, 20)->default($default)->change();
        });
    }
};
