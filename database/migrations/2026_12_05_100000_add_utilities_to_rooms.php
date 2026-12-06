<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Water and electricity are utilities, not amenities. Rooms get their own `utilities` list (a JSON list of
 * keys like ["water","electricity"], see Room::UTILITIES). Rooms that had "water" or "electricity" ticked as
 * amenities get the same answer in `utilities`; the old keys stay in `amenities` (nothing is deleted, the
 * amenity list simply no longer shows them). Other rooms stay null: the landlord was never asked.
 * Ported from the final-updates branch (R3im0n). Additive and safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('rooms', 'utilities')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->json('utilities')->nullable();
            });
        }

        $moved = ['water', 'electricity'];
        foreach (DB::table('rooms')->whereNotNull('amenities')->whereNull('utilities')->get(['room_id', 'amenities']) as $row) {
            $amenities = json_decode((string) $row->amenities, true);
            if (! is_array($amenities) || ! array_intersect($amenities, $moved)) {
                continue;
            }
            DB::table('rooms')->where('room_id', $row->room_id)->update([
                'utilities' => json_encode(array_values(array_intersect($moved, $amenities))),
            ]);
        }
    }

    public function down(): void
    {
        // The amenities were never changed, so only the new column goes.
        if (Schema::hasColumn('rooms', 'utilities')) {
            Schema::table('rooms', function (Blueprint $table) {
                $table->dropColumn('utilities');
            });
        }
    }
};
