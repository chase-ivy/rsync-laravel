<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `reports` now holds two kinds: a report about a listing and a report about the landlord / sublessor of a room
 * (the room says which landlord). Old rows count as listing reports.
 * Ported from the final-updates branch (R3im0n). Additive and safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('reports', 'type')) {
            Schema::table('reports', function (Blueprint $table) {
                $table->string('type', 10)->default('listing');
                $table->index(['type', 'status']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('reports', 'type')) {
            Schema::table('reports', function (Blueprint $table) {
                $table->dropIndex(['type', 'status']);
                $table->dropColumn('type');
            });
        }
    }
};
