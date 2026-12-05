<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Water and electricity are utilities, not amenities. Rooms get their own `utilities` list (a JSON list of
 * keys like ["water","electricity"], see Room::UTILITIES). Rooms that had "water" or "electricity" ticked as
 * amenities keep that answer: the two keys move from `amenities` to `utilities`. Other rooms stay null
 * (the landlord was never asked), so the room page shows nothing about utilities until they answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->json('utilities')->nullable();
        });

        $moved = ['water', 'electricity'];
        foreach (DB::table('rooms')->whereNotNull('amenities')->get(['room_id', 'amenities']) as $row) {
            $amenities = json_decode((string) $row->amenities, true);
            if (! is_array($amenities) || ! array_intersect($amenities, $moved)) {
                continue;
            }
            DB::table('rooms')->where('room_id', $row->room_id)->update([
                'amenities' => json_encode(array_values(array_diff($amenities, $moved))),
                'utilities' => json_encode(array_values(array_intersect($moved, $amenities))),
            ]);
        }
    }

    public function down(): void
    {
        // Put the two keys back among the amenities before the column goes.
        foreach (DB::table('rooms')->whereNotNull('utilities')->get(['room_id', 'amenities', 'utilities']) as $row) {
            $utilities = json_decode((string) $row->utilities, true);
            if (! is_array($utilities) || ! $utilities) {
                continue;
            }
            $amenities = json_decode((string) ($row->amenities ?? '[]'), true);
            DB::table('rooms')->where('room_id', $row->room_id)->update([
                'amenities' => json_encode(array_values(array_unique(array_merge(is_array($amenities) ? $amenities : [], $utilities)))),
            ]);
        }

        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn('utilities');
        });
    }
};
