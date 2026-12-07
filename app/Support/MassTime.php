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

    /**
     * A church's Masses in the next few days, soonest first, including one
     * going on now: [schedule, starts, ends, language].
     *
     * @return array<int, array{schedule: Schedule, starts: Carbon, ends: Carbon}>
     */
    public static function upcoming(\App\Models\Church $church, int $days = 7): array
    {
        $now = now()->timezone(config('app.timezone'));
        $out = [];

        foreach ($church->schedules as $s) {
            if (strcasecmp((string) $s->event_type, 'Mass') !== 0 || ! $s->start_time || $s->status !== 'Published') {
                continue;
            }
            for ($i = 0; $i < $days; $i++) {
                $day = $now->copy()->startOfDay()->addDays($i);
                if (! self::occursOn($s, $day)) {
                    continue;
                }
                $starts = self::clock($day, $s->start_time);
                $ends = $s->end_time ? self::clock($day, $s->end_time) : null;
                if (! $ends || $ends->lte($starts)) {
                    $ends = $starts->copy()->addMinutes(self::DEFAULT_LENGTH);
                }
                if ($ends->lt($now)) {
                    continue;
                }
                $out[] = ['schedule' => $s, 'starts' => $starts, 'ends' => $ends];
            }
        }

        usort($out, fn ($a, $b) => $a['starts'] <=> $b['starts']);

        return $out;
    }

    /** Is this Mass on now, within the check-in window? */
    public static function isOpen(array $mass, ?Carbon $now = null): bool
    {
        $now ??= now();

        return $now->betweenIncluded($mass['starts']->copy()->subMinutes(self::EARLY_MINUTES), $mass['ends']);
    }

    public static function occursOn(Schedule $s, Carbon $day): bool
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
