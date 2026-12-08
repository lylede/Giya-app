<?php

namespace App\Support;

use App\Models\Schedule;
use Illuminate\Support\Carbon;

/**
 * Did a check-in count as going to Mass?
 *
 * Yes on any day, when it falls within one of the church's published Mass
 * times that day: from half an hour before it starts until it ends, or 90
 * minutes after the start when no end is set. A church with no Mass times
 * entered yet counts for any check-in, so pilgrims are not held back by
 * missing data (an admin reviews the photo).
 */
final class MassTime
{
    public const EARLY_MINUTES = 30;

    /** Check in from this many minutes before a Mass starts... */
    public const CHECKIN_EARLY = 10;

    /** ...until this many minutes after it started (arriving late). */
    public const CHECKIN_LATE = 15;

    /** The stamp is collected after the Mass ends, for this many minutes. */
    public const COLLECT_FOR = 60;

    /** A church with no Mass times yet: collect this long after checking in. */
    public const NO_TIMES_WAIT = 60;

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

    /** A check-in during one of the church's Masses, any day (or at a church with no Mass times yet). */
    public static function countsAsMass(int $churchId, Carbon|string $when): bool
    {
        $at = Carbon::parse($when)->timezone(config('app.timezone'));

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

    /**
     * The Mass a pilgrim can check in to now at this church: from
     * CHECKIN_EARLY minutes before it starts until CHECKIN_LATE after.
     * A church with no Mass times yet: now, collected NO_TIMES_WAIT later.
     *
     * @return array{schedule: ?Schedule, starts: Carbon, ends: Carbon}|null
     */
    public static function checkInNow(\App\Models\Church $church, ?Carbon $now = null): ?array
    {
        $now = ($now ?? now())->copy()->timezone(config('app.timezone'));

        if (self::masses($church->id)->isEmpty()) {
            return ['schedule' => null, 'starts' => $now->copy(), 'ends' => $now->copy()->addMinutes(self::NO_TIMES_WAIT)];
        }

        foreach ([$now->copy()->subDay()->startOfDay(), $now->copy()->startOfDay()] as $day) {
            foreach (self::masses($church->id) as $mass) {
                if (! $mass->start_time || ! self::occursOn($mass, $day)) {
                    continue;
                }
                $start = self::clock($day, $mass->start_time);
                $end = $mass->end_time ? self::clock($day, $mass->end_time) : null;
                if (! $end || $end->lte($start)) {
                    $end = $start->copy()->addMinutes(self::DEFAULT_LENGTH);
                }
                if ($now->betweenIncluded($start->copy()->subMinutes(self::CHECKIN_EARLY), $start->copy()->addMinutes(self::CHECKIN_LATE))) {
                    return ['schedule' => $mass, 'starts' => $start, 'ends' => $end];
                }
            }
        }

        return null;
    }

    /** Can a pilgrim check in to this Mass now (10 minutes before to 15 after its start)? */
    public static function canCheckIn(array $mass, ?Carbon $now = null): bool
    {
        $now ??= now();

        return $now->betweenIncluded($mass['starts']->copy()->subMinutes(self::CHECKIN_EARLY), $mass['starts']->copy()->addMinutes(self::CHECKIN_LATE));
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
