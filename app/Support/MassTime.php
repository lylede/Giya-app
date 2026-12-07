<?php

namespace App\Support;

use App\Models\Schedule;
use Illuminate\Support\Carbon;

/**
 * Did a check-in count as going to Sunday Mass?
 *
 * Yes when it is on a Saturday (the anticipated Mass) or a Sunday, and falls
 * within one of the church's published Mass times that day: from half an
 * hour before it starts until it ends, or 90 minutes after the start when no
 * end is set. A church with no Mass times entered yet counts for any
 * weekend check-in, so pilgrims are not held back by missing data.
 */
final class MassTime
{
    public const EARLY_MINUTES = 30;

    public const DEFAULT_LENGTH = 90;

    /** @var array<int, \Illuminate\Support\Collection> */
    private static array $memo = [];

    public static function forget(): void
    {
        self::$memo = [];
    }

    public static function isWeekend(Carbon $at): bool
    {
        return $at->isSaturday() || $at->isSunday();
    }

    /** A Saturday or Sunday check-in at Mass (or at a church with no Mass times yet). */
    public static function countsAsSundayMass(int $churchId, Carbon|string $when): bool
    {
        $at = Carbon::parse($when)->timezone(config('app.timezone'));

        if (! self::isWeekend($at)) {
            return false;
        }

        $masses = self::masses($churchId);
        if ($masses->isEmpty()) {
            return true;
        }

        $day = $at->copy()->startOfDay();
        foreach ($masses as $mass) {
            if (! $mass->start_time || ! self::occursOn($mass, $day)) {
                continue;
            }

            $start = self::clock($day, $mass->start_time);
            $end = $mass->end_time ? self::clock($day, $mass->end_time) : null;
            if (! $end || $end->lte($start)) {
                $end = $start->copy()->addMinutes(self::DEFAULT_LENGTH);
            }

            if ($at->betweenIncluded($start->copy()->subMinutes(self::EARLY_MINUTES), $end)) {
                return true;
            }
        }

        return false;
    }

    private static function occursOn(Schedule $s, Carbon $day): bool
    {
        $days = $s->weekdays();

        return $days !== null
            ? in_array($day->dayOfWeek, $days, true)
            : (bool) ($s->schedule_date && $s->schedule_date->isSameDay($day));
    }

    private static function masses(int $churchId)
    {
        return self::$memo[$churchId] ??= Schedule::where('church_id', $churchId)
            ->whereRaw('LOWER(event_type) = ?', ['mass'])
            ->where('status', 'Published')
            ->get();
    }

    private static function clock(Carbon $day, string $time): Carbon
    {
        $parts = array_map('intval', explode(':', $time));

        return $day->copy()->setTime($parts[0] ?? 0, $parts[1] ?? 0);
    }
}
