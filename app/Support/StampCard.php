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
 * Stamps come from StampLedger: 2 for a finished trip of 4+ churches with
 * its quests (one pair a week), 1 for each passport event, and 1 for each
 * weekend at Mass with a photo. Seven stamps fill a card, and the seventh
 * gives the reward the admin set for that card (Transactions > Stamp card:
 * Card 1, 2, 3, and 4 and after; by default Card 2 a Pilgrim Certificate and
 * Card 3 a gold profile frame with a title). Then a fresh card starts.
 *
 * The Mass weekends give the streak achievements: Sundays in a row.
 */
class StampCard
{
    public const PER_CARD = 7;

    public const DEFAULT_TYPE = 'itinerary';

    public const DEFAULT_VALUE = 1;

    /** Rewards set per card: Card 1, Card 2, Card 3, and Card 4 and after. */
    public const LEVELS = 4;

    /**
     * The reward the admin set for one card level. Without a level set, a
     * card gives the single reward saved before levels existed (or the
     * default): Card 2 the certificate, Card 3 the gold frame.
     *
     * @return array{type: string, value: int, title: ?string}
     */
    public static function level(int $level): array
    {
        $ladder = json_decode((string) SiteSetting::read('stamp_reward_ladder', ''), true);
        $row = is_array($ladder[$level - 1] ?? null) ? $ladder[$level - 1] : null;

        if (! $row) {
            $row = match ($level) {
                2 => ['type' => 'certificate'],
                3 => ['type' => 'frame', 'title' => StampReward::DEFAULT_TITLE],
                default => ['type' => SiteSetting::read('stamp_reward_type', self::DEFAULT_TYPE),
                    'value' => (int) SiteSetting::read('stamp_reward_value', (string) self::DEFAULT_VALUE)],
            };
        }

        return self::clean($row);
    }

    /** Keep a reward within what GIYA can give. */
    public static function clean(array $row): array
    {
        $type = in_array($row['type'] ?? null, StampReward::TYPES, true) ? $row['type'] : self::DEFAULT_TYPE;
        $value = (int) ($row['value'] ?? 0);

        return [
            'type'  => $type,
            'value' => match ($type) {
                'itinerary'     => max(1, min(10, $value ?: 1)),
                'discount'      => max(5, min(90, $value ?: 20)),
                'premium_week'  => 7,
                'premium_month' => 30,
                default         => 1,
            },
            'title' => $type === 'frame' ? (trim((string) ($row['title'] ?? '')) ?: StampReward::DEFAULT_TITLE) : null,
        ];
    }

    /** All the levels, for the admin form. @return array<int, array> */
    public static function ladder(): array
    {
        return collect(range(1, self::LEVELS))->mapWithKeys(fn ($l) => [$l => self::level($l)])->all();
    }

    /**
     * The reward a card would give: [type, value, title]. Card 4 and every
     * card after it give the fourth level's reward.
     */
    public static function reward(?int $card = 1): array
    {
        $r = self::level(max(1, min(self::LEVELS, (int) ($card ?: 1))));

        return [$r['type'], $r['value'], $r['title']];
    }

    public static function rewardLabel(?int $card = 1): string
    {
        [$type, $value, $title] = self::reward($card);

        return StampReward::describe($type, $value, $title);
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

    /** @return array<int, string> the weekends (their Saturdays) with a Mass stamp, oldest first */
    public static function weeks(int $userId): array
    {
        return StampLedger::massWeekends($userId);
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
        $all = StampLedger::stamps($user->id)->values();
        $total = $all->count();
        [$current, $best] = self::streaks(self::weeks($user->id));
        $thisWeek = self::weekOf(now());
        $massNow = StampLedger::massThisWeekend($user->id);
        $stampedNow = (bool) $massNow;

        $done = intdiv($total, self::PER_CARD);
        $filled = $total % self::PER_CARD;
        $card = $done + 1;

        /* Just filled: keep showing the full card with its reward for a week,
           until the next stamp starts the new one. */
        if ($filled === 0 && $done > 0 && $all->last()?->earned_at?->gt(now()->subWeek())) {
            $card = $done;
            $filled = self::PER_CARD;
        }

        $stamps = $all->slice(($card - 1) * self::PER_CARD, $filled)->values();
        $lastMass = $all->where('source', 'mass')->last();

        $given = StampReward::ready()
            ? StampReward::where('user_id', $user->id)->where('card_number', $card)->first()
            : null;

        return [
            'card'        => $card,
            'filled'      => $filled,
            'per_card'    => self::PER_CARD,
            'stamps'      => $stamps,   // CardStamp rows: source trip, event or mass
            // A line from the Gospels with the latest Mass stamp, or for the coming Sunday.
            'verse'       => GospelVerses::forWeekend(Carbon::parse($lastMass ? $lastMass->period : $thisWeek)),
            'is_weekend'  => MassTime::isWeekend(now()->timezone(config('app.timezone'))),
            'trip_done'   => StampLedger::ready() && (bool) StampLedger::tripPairThisWeek($user->id),
            'completed'   => $done,
            'total'       => $total,
            'stamped_now' => $stampedNow,
            'streak'      => $current,
            'best'        => $best,
            'reward'      => $given ? $given->label() : self::rewardLabel($card),
            'given'       => $given,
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

        $done = intdiv(StampLedger::stamps($user->id)->count(), self::PER_CARD);
        $have = (int) StampReward::where('user_id', $user->id)->max('card_number');
        $given = [];

        for ($card = $have + 1; $card <= $done; $card++) {
            [$type, $value, $title] = self::reward($card);

            $reward = DB::transaction(function () use ($user, $card, $type, $value, $title) {
                if (StampReward::where('user_id', $user->id)->where('card_number', $card)->lockForUpdate()->exists()) {
                    return null;
                }

                return self::give($user, $type, $value, ['card_number' => $card, 'title' => $title]);
            });

            if ($reward) {
                Notifier::stampReward($reward);
                $given[] = $reward;
            }
        }

        return $given;
    }
}
