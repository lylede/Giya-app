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
 * One stamp for every weekend the pilgrim goes to Sunday Mass: a check-in
 * on a Saturday (the anticipated Mass) or a Sunday during one of the
 * church's Mass times, or any weekend check-in at a church whose Mass
 * times are not entered yet (MassTime). The card rewards coming back to
 * Mass, not visiting many churches in one day. Seven stamps fill a card, and the
 * seventh gives the reward the admin set (Transactions > Stamp card).
 * Then a fresh card starts.
 *
 * The same weekends give the streak achievements: Sundays in a row.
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

    /**
     * The weekend a moment belongs to, named by its Saturday, in GIYA's own
     * time zone. On a weekday it is the coming weekend.
     */
    public static function weekOf(Carbon|string $at): string
    {
        $day = Carbon::parse($at)->timezone(config('app.timezone'))->startOfDay();

        return match (true) {
            $day->isSaturday() => $day->toDateString(),
            $day->isSunday()   => $day->subDay()->toDateString(),
            default            => $day->next(Carbon::SATURDAY)->toDateString(),
        };
    }

    /** @return array<int, string> the weekends (their Saturdays) with Sunday Mass, oldest first */
    public static function weeks(int $userId): array
    {
        return VisitHistory::where('user_id', $userId)
            ->whereNotNull('visited_at')
            ->get(['church_id', 'visited_at'])
            ->filter(fn ($v) => MassTime::countsAsSundayMass((int) $v->church_id, $v->visited_at))
            ->map(fn ($v) => self::weekOf($v->visited_at))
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

        /* The run still counts as current until the coming weekend is over:
           a pilgrim who went last Sunday has until this Sunday. */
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
        // "Stamped now" only means something on the weekend itself.
        $stampedNow = MassTime::isWeekend(now()->timezone(config('app.timezone'))) && in_array($thisWeek, $weeks, true);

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
            'stamps'      => array_map(fn ($w) => Carbon::parse($w)->addDay(), $stamps),   // the Sunday
            // A line from the Gospels with the latest stamp, or for the coming Sunday.
            'verse'       => GospelVerses::forWeekend(Carbon::parse($stamps ? end($stamps) : $thisWeek)),
            'completed'   => $done,
            'total'       => $total,
            'stamped_now' => $stampedNow,
            'streak'      => $current,
            'best'        => $best,
            'reward'      => $given ? $given->label() : self::rewardLabel(),
            'given'       => $given,
            'ends'        => Carbon::parse($thisWeek)->addDay(),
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
