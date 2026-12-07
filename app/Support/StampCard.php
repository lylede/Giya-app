<?php

namespace App\Support;

use App\Models\SiteSetting;
use App\Models\StampReward;
use App\Models\Transaction;
use App\Models\User;
use App\Models\VisitHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The pilgrim stamp card on Profile, like a coffee shop's loyalty card.
 *
 * One stamp for every week (Monday to Sunday) with at least one church
 * visit, however many churches that week held: the card rewards coming
 * back, not visiting a lot in one day. Seven stamps fill a card, and the
 * seventh gives the reward the admin set (Transactions > Stamp card).
 * Then a fresh card starts.
 *
 * The same weeks give the streak achievements: weeks in a row with a visit.
 */
class StampCard
{
    public const PER_CARD = 7;

    public const DEFAULT_TYPE = 'itinerary';

    public const DEFAULT_VALUE = 1;

    /** The reward a card filled now would give: [type, value]. */
    public static function reward(): array
    {
        $type = SiteSetting::read('stamp_reward_type', self::DEFAULT_TYPE);
        if (! in_array($type, StampReward::TYPES, true)) {
            $type = self::DEFAULT_TYPE;
        }

        $value = (int) SiteSetting::read('stamp_reward_value', (string) self::DEFAULT_VALUE);
        $value = match ($type) {
            'itinerary'     => max(1, min(10, $value)),
            'discount'      => max(5, min(90, $value)),
            'premium_week'  => 7,
            'premium_month' => 30,
        };

        return [$type, $value];
    }

    public static function rewardLabel(): string
    {
        [$type, $value] = self::reward();

        return StampReward::describe($type, $value);
    }

    /** The Monday of the week a moment falls in, in GIYA's own time zone. */
    public static function weekOf(Carbon|string $at): string
    {
        return Carbon::parse($at)->timezone(config('app.timezone'))
            ->startOfWeek(Carbon::MONDAY)->toDateString();
    }

    /** @return array<int, string> the Mondays of the weeks with a visit, oldest first */
    public static function weeks(int $userId): array
    {
        return VisitHistory::where('user_id', $userId)
            ->whereNotNull('visited_at')
            ->pluck('visited_at')
            ->map(fn ($at) => self::weekOf($at))
            ->unique()->sort()->values()->all();
    }

    /** Runs of weeks in a row: [current, best]. */
    public static function streaks(array $weeks, ?Carbon $now = null): array
    {
        $now ??= now();
        $best = 0;
        $run = 0;
        $prev = null;

        foreach ($weeks as $week) {
            $run = $prev && Carbon::parse($prev)->addWeek()->toDateString() === $week ? $run + 1 : 1;
            $best = max($best, $run);
            $prev = $week;
        }

        /* The run still counts as current while this week is not over: a
           pilgrim who went last week has until Sunday to keep it going. */
        $thisWeek = self::weekOf($now);
        $lastWeek = Carbon::parse($thisWeek)->subWeek()->toDateString();
        $current = in_array($prev, [$thisWeek, $lastWeek], true) ? $run : 0;

        return [$current, $best];
    }

    /**
     * Give a reward: extra itineraries, a discount, or Premium. Premium
     * starts when any Premium they already have ends, so no day is lost.
     * Also used for passport events (PassportEvents).
     */
    public static function give(User $user, string $type, int $value, array $extra = []): StampReward
    {
        $row = $extra + ['user_id' => $user->id, 'type' => $type, 'value' => $value, 'granted_at' => now()];

        if (str_starts_with($type, 'premium_')) {
            $start = collect([
                now(),
                Transaction::premiumExpiryByUser([$user->id])[$user->id] ?? null,
            ])->filter()->max();
            $row['starts_at'] = $start;
            $row['expires_at'] = $start->copy()->addDays($value);
        }

        return StampReward::create($row);
    }

    /** Everything the card on Profile shows. */
    public static function for(User $user): array
    {
        $weeks = self::weeks($user->id);
        $total = count($weeks);
        [$current, $best] = self::streaks($weeks);
        $thisWeek = self::weekOf(now());
        $stampedNow = in_array($thisWeek, $weeks, true);

        $done = intdiv($total, self::PER_CARD);
        $filled = $total % self::PER_CARD;
        $card = $done + 1;

        /* Just filled this week: keep showing the full card with its reward
           until next week's stamp starts the new one. */
        if ($filled === 0 && $done > 0 && $stampedNow) {
            $card = $done;
            $filled = self::PER_CARD;
        }

        $stamps = array_slice($weeks, ($card - 1) * self::PER_CARD, $filled);

        $given = StampReward::ready()
            ? StampReward::where('user_id', $user->id)->where('card_number', $card)->first()
            : null;

        return [
            'card'        => $card,
            'filled'      => $filled,
            'per_card'    => self::PER_CARD,
            'stamps'      => array_map(fn ($w) => Carbon::parse($w), $stamps),
            'completed'   => $done,
            'total'       => $total,
            'stamped_now' => $stampedNow,
            'streak'      => $current,
            'best'        => $best,
            'reward'      => $given ? $given->label() : self::rewardLabel(),
            'given'       => $given,
            'ends'        => Carbon::parse($thisWeek)->endOfWeek(Carbon::SUNDAY),
        ];
    }

    /**
     * Give every full card its reward, once. Called after a visit is
     * recorded and when Profile opens, so nothing is missed.
     *
     * @return array<int, StampReward> the rewards given just now
     */
    public static function grant(User $user): array
    {
        if (! StampReward::ready()) {
            return [];
        }

        $done = intdiv(count(self::weeks($user->id)), self::PER_CARD);
        $have = (int) StampReward::where('user_id', $user->id)->max('card_number');
        $given = [];

        for ($card = $have + 1; $card <= $done; $card++) {
            [$type, $value] = self::reward();

            $reward = DB::transaction(function () use ($user, $card, $type, $value) {
                if (StampReward::where('user_id', $user->id)->where('card_number', $card)->lockForUpdate()->exists()) {
                    return null;
                }

                return self::give($user, $type, $value, ['card_number' => $card]);
            });

            if ($reward) {
                Notifier::stampReward($reward);
                $given[] = $reward;
            }
        }

        return $given;
    }
}
