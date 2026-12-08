<?php

namespace App\Support;

use App\Models\CardStamp;
use App\Models\StampReward;
use App\Models\User;

/**
 * The frame around a pilgrim's photo (profile/gold-frame), in three
 * finishes. The best one earned is shown:
 *
 *   silver   after SILVER_CARDS full stamp cards
 *   gold     with a frame reward from the stamp card (and its title)
 *   jubilee  for a year of Mass: JUBILEE_WEEKS weeks in a row with a Mass
 *            stamp. Gold with red enamel and pearls.
 */
final class PilgrimFrame
{
    public const FINISHES = ['silver', 'gold', 'jubilee'];

    public const SILVER_CARDS = 2;

    public const JUBILEE_WEEKS = 52;

    /** @var array<int, array{silver: bool, gold: bool, jubilee: bool}> */
    private static array $memo = [];

    public static function forget(): void
    {
        self::$memo = [];
    }

    /** The finish shown on this pilgrim's photo, or null for no frame. */
    public static function for(?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        $earned = self::earned($user->id);
        foreach (array_reverse(self::FINISHES) as $finish) {
            if ($earned[$finish]) {
                return $finish;
            }
        }

        return null;
    }

    /** @return array{silver: bool, gold: bool, jubilee: bool} */
    public static function earned(int $userId): array
    {
        if (isset(self::$memo[$userId])) {
            return self::$memo[$userId];
        }

        $stamps = StampLedger::ready() ? CardStamp::kept()->where('user_id', $userId)->count() : 0;
        $gold = StampReward::ready() && StampReward::where('user_id', $userId)->where('type', 'frame')->exists();
        [, $best] = StampLedger::ready() ? StampCard::streaks(StampCard::weeks($userId)) : [0, 0];

        return self::$memo[$userId] = [
            'silver'  => $stamps >= StampCard::PER_CARD * self::SILVER_CARDS,
            'gold'    => $gold,
            'jubilee' => $best >= self::JUBILEE_WEEKS,
        ];
    }

    /** The first stamp card whose reward is a frame, for "Fill stamp card :n". */
    public static function goldCard(): ?int
    {
        foreach (StampCard::ladder() as $level => $r) {
            if ($r['type'] === 'frame') {
                return $level;
            }
        }

        return null;
    }
}
