<?php

namespace App\Support;

/**
 * The drawn icons an administrator can pick for a quest or an event task,
 * all in the same hand (resources/views/partials/art.blade.php). An empty
 * choice is the default: a camera when a photo is the proof, otherwise a
 * pennant for quests and a star for event tasks.
 */
class QuestArt
{
    /** key => [view, kind in that view, label for the picker] */
    public const ICONS = [
        'flag'     => ['plan.quest-icon', 'flag', 'Pilgrim pennant'],
        'star'     => ['plan.quest-icon', 'star', 'Star'],
        'photo'    => ['plan.quest-icon', 'photo', 'Camera'],
        'pray'     => ['plan.quest-icon', 'pray', 'Rosary'],
        'hands'    => ['churches.guide-icon', 'praying', 'Praying hands'],
        'candle'   => ['plan.quest-icon', 'candle', 'Candle'],
        'offering' => ['churches.guide-icon', 'offerings', 'Candles and offering box'],
        'cross'    => ['plan.quest-icon', 'cross', 'Cross'],
        'priest'   => ['plan.quest-icon', 'priest', 'Priest'],
        'bell'     => ['plan.quest-icon', 'bell', 'Church bell'],
        'look'     => ['plan.quest-icon', 'highlight', 'Look closely'],
        'dove'     => ['churches.svc-icon', 'confirmation', 'Dove'],
        'chalice'  => ['churches.svc-icon', 'first_communion', 'Chalice and host'],
        'shell'    => ['churches.svc-icon', 'baptism', 'Shell and holy water'],
        'book'     => ['churches.svc-icon', 'mass_intention', 'Missal'],
        'church'   => ['churches.svc-icon', 'other', 'Church'],
        'clock'    => ['churches.guide-icon', 'time', 'Tower clock'],
    ];

    public static function keys(): array
    {
        return array_keys(self::ICONS);
    }

    /** The picked icon, or the default for a quest (pennant) or an event task (star). */
    public static function pick(?string $icon, bool $photo, string $otherwise = 'flag'): string
    {
        if ($icon && isset(self::ICONS[$icon])) {
            return $icon;
        }

        return $photo ? 'photo' : $otherwise;
    }

    public static function label(string $key): string
    {
        return self::ICONS[$key][2] ?? $key;
    }
}
