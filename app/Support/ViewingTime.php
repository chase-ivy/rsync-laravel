<?php

namespace App\Support;

use App\Models\RoomApplication;
use Carbon\Carbon;

/**
 * The day and time of a room viewing, from two form fields (viewing_date = Y-m-d, viewing_time = H:i).
 * Rules, the same for tenants and landlords: a real date and time, later than now, at most 30 days ahead,
 * between 7:00 AM and 8:00 PM. Times are Baguio time (Asia/Manila, the app's timezone).
 */
class ViewingTime
{
    public const FIRST_HOUR = 7;

    public const LAST_HOUR = 20;   // 8:00 PM is the last start time

    /** The times offered in the drop-down: every 30 minutes, 8:00 AM to 7:00 PM. value (H:i) => words. */
    public static function slots(): array
    {
        $slots = [];
        for ($m = 8 * 60; $m <= 19 * 60; $m += 30) {
            $t = Carbon::createFromTime(intdiv($m, 60), $m % 60);
            $slots[$t->format('H:i')] = $t->format('g:i A');
        }

        return $slots;
    }

    /**
     * @return array{0: ?Carbon, 1: ?string} [the time, null] or [null, a plain message].
     *         Both empty: [null, null] (no viewing asked for).
     */
    public static function parse(mixed $date, mixed $time, bool $required = false): array
    {
        // Form fields are text; anything else (e.g. viewing_date[]=...) is refused instead of crashing.
        if (! (is_string($date) || $date === null) || ! (is_string($time) || $time === null)) {
            return [null, 'Please choose a real day and time.'];
        }
        $date = trim((string) $date);
        $time = trim((string) $time);

        if ($date === '' && $time === '') {
            return [null, $required ? 'Please choose a day and a time.' : null];
        }
        if ($date === '') {
            return [null, 'Please choose the day too, or leave the time empty.'];
        }
        if ($time === '') {
            return [null, 'Please choose a time too, or leave the day empty.'];
        }

        $at = \DateTime::createFromFormat('!Y-m-d H:i', $date . ' ' . $time, new \DateTimeZone(config('app.timezone')));
        if (! $at || $at->format('Y-m-d H:i') !== $date . ' ' . $time) {
            return [null, 'Please choose a real day and time.'];
        }
        $at = Carbon::instance($at);

        $minutes = $at->hour * 60 + $at->minute;
        if ($minutes < self::FIRST_HOUR * 60 || $minutes > self::LAST_HOUR * 60) {
            return [null, 'Please choose a time between 7:00 AM and 8:00 PM.'];
        }
        if ($at->lessThanOrEqualTo(now())) {
            return [null, 'That time has already passed. Please choose a later time.'];
        }
        if ($at->greaterThan(now()->addDays(RoomApplication::VIEWING_DAYS_AHEAD)->endOfDay())) {
            return [null, 'Please choose a day within the next ' . RoomApplication::VIEWING_DAYS_AHEAD . ' days.'];
        }

        return [$at, null];
    }
}
