<?php

namespace App\Support;

use App\Models\ItineraryStop;
use App\Models\QuestCompletion;

/**
 * The visit quests at one stop of a pilgrimage (panel revision).
 *
 * Arriving at a church, the pilgrim does a few small things before marking
 * it visited, so a visit is more than a tap:
 *
 *   pray       on a Visita Iglesia, that church's Stations of the Cross
 *              (the fourteen shared out among the stops); on any other
 *              trip, an Our Father, a Hail Mary and a Glory Be
 *   candle     light a candle, with an intention if they like
 *   highlight  find one thing worth seeing there (ChurchHighlight); only
 *              where the church has one
 *   photo      take a photo, kept in their Pilgrim Passport
 *
 * Administrators hide, rename or add quests, and choose which count for the
 * trip's 2 stamps (QuestSetup). At least MIN_TO_MARK of them must be done
 * before the stop can be marked.
 */
class VisitQuests
{
    public const MIN_TO_MARK = 1;

    public const KEYS = ['pray', 'candle', 'highlight', 'photo'];

    public const STATIONS = 14;

    /**
     * The quests for this stop, in order, each with whether it is done.
     *
     * @return array<int, array{key: string, done: bool}>
     */
    public static function forStop(ItineraryStop $stop, int $userId): array
    {
        $done = self::doneKeys($stop, $userId);
        $hasHighlight = $stop->church && $stop->church->highlights()->exists();
        $forStamps = QuestSetup::stampKeys($stop->church);

        $out = [];
        foreach (QuestSetup::builtIn($stop->church) as $key => $q) {
            if (! $q['on'] || ($key === 'highlight' && ! $hasHighlight)) {
                continue;
            }
            $out[] = ['key' => $key, 'done' => in_array($key, $done, true), 'stamps' => in_array($key, $forStamps, true)];
        }
        // The administrator's own quests, then the ones only this church has.
        foreach (QuestSetup::extras($stop->church) as $extra) {
            $out[] = ['key' => $extra->key(), 'done' => in_array($extra->key(), $done, true), 'stamps' => in_array($extra->key(), $forStamps, true)];
        }

        return $out;
    }

    /** @return string[] */
    public static function doneKeys(ItineraryStop $stop, int $userId): array
    {
        return QuestCompletion::where('user_id', $userId)
            ->where('itinerary_stop_id', $stop->id)
            ->pluck('quest')->all();
    }

    public static function canMark(ItineraryStop $stop, int $userId): bool
    {
        return count(self::doneKeys($stop, $userId)) >= self::MIN_TO_MARK;
    }

    public static function isVisita(ItineraryStop $stop): bool
    {
        return mb_strtolower((string) $stop->itinerary?->type) === 'visita iglesia';
    }

    /**
     * The Stations of the Cross prayed at this stop of a Visita Iglesia: the
     * fourteen shared evenly among the stops, in order (two each over seven
     * churches, one each over fourteen).
     *
     * @return int[] station numbers, 1 to 14; empty when not a Visita
     */
    public static function stations(ItineraryStop $stop): array
    {
        if (! self::isVisita($stop)) {
            return [];
        }

        $ids = $stop->itinerary->stops()->orderBy('stop_order')->orderBy('id')->pluck('id')->all();
        $n = count($ids);
        $i = array_search($stop->id, $ids, true);

        if ($n === 0 || $i === false) {
            return [];
        }

        $from = intdiv($i * self::STATIONS, $n) + 1;
        $to = intdiv(($i + 1) * self::STATIONS, $n);

        // More stops than stations: the later stops pray the last one again.
        if ($to < $from) {
            $from = $to = min(self::STATIONS, max(1, $from - 1));
        }

        return range($from, $to);
    }
}
