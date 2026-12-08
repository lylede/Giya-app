<?php

namespace App\Support;

use App\Models\CardStamp;
use App\Models\Church;
use App\Models\Itinerary;
use App\Models\Notification;
use App\Models\PassportBadge;
use App\Models\PassportEventCompletion;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Where the stamps on the 7-stamp card come from.
 *
 *   trip   2 stamps for a finished trip of 4 or more churches with the visit
 *          quests that count for stamps (by default pray, light a candle,
 *          take a photo; Admin > Passport > Visit quests) done at every
 *          church. A Visita Iglesia counts the same. One pair a week (Monday
 *          to Sunday), for a trip finished that week.
 *   event  1 stamp for each passport event finished (a scavenger hunt, a
 *          selfie with the priest).
 *   admin  stamps an administrator gave by hand, with a reason
 *   mass   1 stamp a weekend for a check-in at Mass, Saturday evening or
 *          Sunday, with a photo as proof (MassCheckInController). An admin
 *          can remove a fake one.
 */
class StampLedger
{
    public const PER_TRIP = 2;

    public const TRIP_MIN_CHURCHES = 4;

    /** The quests counted by default; the administrator can change them (QuestSetup). */
    public const TRIP_QUESTS = ['pray', 'candle', 'photo'];

    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('card_stamps');
    }

    /** The Monday of the week a moment falls in, in GIYA's own time zone. */
    public static function weekKey(Carbon|string|null $at = null): string
    {
        return Carbon::parse($at ?? now())->timezone(config('app.timezone'))
            ->startOfWeek(Carbon::MONDAY)->toDateString();
    }

    /** @return \Illuminate\Support\Collection<int, CardStamp> kept stamps, oldest first */
    public static function stamps(int $userId)
    {
        return self::ready()
            ? CardStamp::kept()->where('user_id', $userId)->orderBy('earned_at')->orderBy('id')->get()
            : collect();
    }

    /** Bring the card up to date, then give any full card its reward. */
    public static function sync(User $user): void
    {
        if (! self::ready()) {
            return;
        }

        self::syncTrips($user);
        self::syncEvents($user);
        StampCard::grant($user);
    }

    /* ── Trips ──────────────────────────────────────────────────────────── */

    /**
     * What a trip still needs for its 2 stamps: [qualifies, churches, missing
     * quests by church name, finished at].
     */
    public static function tripStatus(Itinerary $trip): array
    {
        $stops = $trip->stops()->with('church')->get();
        $churchIds = $stops->pluck('church_id')->filter()->unique()->values();
        $finished = $stops->isNotEmpty() && $stops->every->is_visited;

        /* A quest counts whether it is on the church's passport page or only in
           the trip's own quest record (QuestCompletion, per stop): the passport
           copy is skipped when the passport tables are missing. */
        /* What counts for the stamps is the administrator's choice
           (QuestSetup); a church without a highlight is not asked for one. */
        /* Each church can ask for its own (QuestSetup: a church's changes and
           quests only it has), so look for every quest any of them needs. */
        $needs = [];
        foreach ($stops->unique('church_id') as $stop) {
            $needs[(int) $stop->church_id] = $stop->church ? QuestSetup::stampKeys($stop->church) : QuestSetup::stampKeys();
        }
        $wanted = array_values(array_unique(array_merge(QuestSetup::stampKeys(), ...array_values($needs ?: [[]]))));
        $have = PassportBadge::where('user_id', $trip->user_id)
            ->whereIn('church_id', $churchIds)->whereIn('badge', $wanted)
            ->get(['church_id', 'badge'])->map(fn ($r) => ['church_id' => (int) $r->church_id, 'quest' => $r->badge])
            ->concat(\App\Models\QuestCompletion::where('user_id', $trip->user_id)
                ->whereIn('itinerary_stop_id', $stops->pluck('id'))->whereIn('quest', $wanted)
                ->get(['church_id', 'quest'])->map(fn ($r) => ['church_id' => (int) $r->church_id, 'quest' => $r->quest]))
            ->groupBy('church_id')->map(fn ($rows) => $rows->pluck('quest')->unique()->all());

        $missing = [];
        $missingStops = [];   // stop id => [church name, quests left], to link to that stop's quests
        foreach ($stops->unique('church_id') as $stop) {
            $need = $needs[(int) $stop->church_id] ?? $wanted;
            $left = array_values(array_diff($need, $have->get((int) $stop->church_id, [])));
            if ($left) {
                $name = $stop->church?->name ?? '#'.$stop->church_id;
                $missing[$name] = $left;
                $missingStops[$stop->id] = ['name' => $name, 'left' => $left];
            }
        }

        $at = $stops->max('visited_at');

        return [
            'qualifies' => $finished && $churchIds->count() >= self::TRIP_MIN_CHURCHES && ! $missing,
            'churches'  => $churchIds->count(),
            'finished'  => $finished,
            'missing'   => $missing,
            'missing_stops' => $missingStops,
            'at'        => $at ? Carbon::parse($at) : null,
        ];
    }

    /** Has the pilgrim had their trip stamps this week? */
    public static function tripPairThisWeek(int $userId): ?CardStamp
    {
        return CardStamp::kept()->where('user_id', $userId)->where('source', 'trip')
            ->where('period', self::weekKey())->first();
    }

    /** Give 2 stamps for a trip finished this week, if none were given this week yet. */
    public static function syncTrips(User $user): int
    {
        if (self::tripPairThisWeek($user->id)) {
            return 0;
        }

        $weekStart = Carbon::parse(self::weekKey(), config('app.timezone'))->startOfDay();
        $stamped = CardStamp::where('user_id', $user->id)->where('source', 'trip')->pluck('source_id');

        $trips = Itinerary::where('user_id', $user->id)->where('status', 'Completed')
            ->whereNotIn('id', $stamped)
            ->where('updated_at', '>=', $weekStart->copy()->subDay())
            ->orderBy('updated_at')->get();

        foreach ($trips as $trip) {
            $s = self::tripStatus($trip);
            if (! $s['qualifies'] || ! $s['at'] || $s['at']->lt($weekStart)) {
                continue;
            }

            foreach (range(1, self::PER_TRIP) as $seq) {
                CardStamp::firstOrCreate(
                    ['user_id' => $user->id, 'source' => 'trip', 'source_id' => $trip->id, 'seq' => $seq],
                    ['period' => self::weekKey(), 'earned_at' => now()]
                );
            }

            Notification::notify($user->id, __('giya.ledger.trip_title'), [
                'type'    => 'system',
                'message' => __('giya.ledger.trip_body', ['trip' => $trip->name]),
                'url'     => route('profile'),
            ]);

            return self::PER_TRIP;
        }

        return 0;
    }

    /* ── Events ─────────────────────────────────────────────────────────── */

    /**
     * Keep exactly $count stamps for one event on a pilgrim's card: stamps
     * removed before come back, extra ones are removed with the reason.
     */
    public static function setEvent(User $user, int $eventId, int $count, ?string $reason = null, ?int $adminId = null): void
    {
        self::setCount($user, 'event', $eventId, $count, $reason, $adminId);
    }

    /**
     * An administrator sets how many stamps a finished trip gives (0 to 7),
     * past the one-pair-a-week limit if need be: a trip finished in a week
     * that already had its pair, or one that missed out by a fault.
     */
    public static function setTrip(Itinerary $trip, int $count, ?string $reason = null, ?int $adminId = null): void
    {
        self::setCount($trip->user, 'trip', $trip->id, $count, $reason, $adminId);
    }

    /** Keep exactly $count stamps from one source (a trip or an event). */
    private static function setCount(User $user, string $source, int $sourceId, int $count, ?string $reason, ?int $adminId): void
    {
        if (! self::ready()) {
            return;
        }

        $count = max(0, min(7, $count));
        $eventId = $sourceId;
        $have = CardStamp::where('user_id', $user->id)->where('source', $source)->where('source_id', $sourceId)->get()->keyBy('seq');

        foreach (range(1, max(7, $have->keys()->max() ?? 0)) as $seq) {
            $stamp = $have->get($seq);
            if ($seq <= $count) {
                if (! $stamp) {
                    CardStamp::create(['user_id' => $user->id, 'source' => $source, 'source_id' => $sourceId, 'seq' => $seq,
                        'period' => self::weekKey(), 'earned_at' => now(), 'seen_at' => now(), 'changed_by' => $adminId,
                        'note' => $adminId ? ($reason ?: null) : null]);
                } elseif ($stamp->revoked_at) {
                    $stamp->update(['revoked_at' => null, 'revoked_reason' => null, 'changed_by' => $adminId]);
                }
            } elseif ($stamp && ! $stamp->revoked_at) {
                $stamp->update(['revoked_at' => now(), 'revoked_reason' => $reason ?: 'Changed by GIYA', 'changed_by' => $adminId]);
            }
        }

        StampCard::grant($user);
    }

    /** The stamps an event gives, as many as the admin set (Admin > Passport > Events). */
    public static function addEvent(User $user, int $eventId, ?int $count = null): bool
    {
        if (! self::ready()) {
            return false;
        }

        $count ??= (int) (\App\Models\PassportEvent::whereKey($eventId)->value('stamps') ?? 1);
        $made = false;
        foreach (range(1, max(1, min(7, $count))) as $seq) {
            $made = CardStamp::firstOrCreate(
                ['user_id' => $user->id, 'source' => 'event', 'source_id' => $eventId, 'seq' => $seq],
                // The event's own completion shows the window, not each stamp.
                ['period' => self::weekKey(), 'earned_at' => now(), 'seen_at' => now()]
            )->wasRecentlyCreated || $made;
        }

        return $made;
    }

    public static function syncEvents(User $user): void
    {
        if (! Schema::hasTable('passport_event_completions')) {
            return;
        }

        $have = CardStamp::where('user_id', $user->id)->where('source', 'event')->pluck('source_id');
        PassportEventCompletion::approved()->where('user_id', $user->id)->whereNotIn('event_id', $have)->get()
            ->each(fn ($c) => self::addEvent($user, $c->event_id));
    }

    /* ── Sunday Mass ────────────────────────────────────────────────────── */

    /** The Mass stamp for this weekend, if there is one. */
    /** Today's Mass stamp, if there is one: Mass stamps are one a day. */
    public static function massToday(int $userId): ?CardStamp
    {
        // Timestamps are kept in the app's own time zone, so today is its today.
        return self::ready()
            ? CardStamp::kept()->where('user_id', $userId)->where('source', 'mass')
                ->where('earned_at', '>=', now()->startOfDay())->latest('earned_at')->first()
            : null;
    }

    public static function massThisWeekend(int $userId): ?CardStamp
    {
        return self::ready()
            ? CardStamp::kept()->where('user_id', $userId)->where('source', 'mass')
                ->where('period', StampCard::weekOf(now()))->first()
            : null;
    }

    /** @return array<int, string> the weekends (their Saturdays) with a Mass stamp, oldest first */
    public static function massWeekends(int $userId): array
    {
        return self::ready()
            ? CardStamp::kept()->where('user_id', $userId)->where('source', 'mass')
                ->orderBy('period')->pluck('period')->unique()->values()->all()
            : [];
    }

    public static function addMass(User $user, Church $church, int $visitId, string $photo, ?int $scheduleId = null): CardStamp
    {
        return CardStamp::create([
            'schedule_id' => $scheduleId,
            'user_id'   => $user->id,
            'source'    => 'mass',
            'source_id' => $visitId,
            'seq'       => 1,
            'period'    => StampCard::weekOf(now()),
            'church_id' => $church->id,
            'photo_url' => $photo,
            'earned_at' => now(),
            'seen_at'   => now(),   // the check-in page shows it
        ]);
    }

    /** An admin removes a stamp whose proof was not real. */
    public static function revoke(CardStamp $stamp, string $reason, ?int $adminId = null): void
    {
        $stamp->update(['revoked_at' => now(), 'revoked_reason' => $reason, 'reviewed_at' => now(), 'changed_by' => $adminId]);

        Notification::notify($stamp->user_id, __($stamp->source === 'mass' ? 'giya.ledger.revoked_title' : 'giya.ledger.removed_title'), [
            'type'    => 'system',
            'message' => __('giya.ledger.revoked_body', ['reason' => $reason]),
            'url'     => route('profile.stamps').'#stampHistory',
        ]);
    }

    /**
     * An administrator gives stamps by hand (a correction, a parish event run
     * offline), with the reason the pilgrim sees in their stamp history.
     */
    public static function addByAdmin(User $user, int $count, string $note, ?int $adminId = null): int
    {
        $count = max(1, min(7, $count));
        $next = (int) CardStamp::where('user_id', $user->id)->where('source', 'admin')->max('source_id') + 1;

        foreach (range(1, $count) as $seq) {
            CardStamp::create([
                'user_id' => $user->id, 'source' => 'admin', 'source_id' => $next, 'seq' => $seq,
                'period' => self::weekKey(), 'earned_at' => now(), 'note' => $note, 'changed_by' => $adminId,
                'reviewed_at' => now(),
            ]);
        }

        StampCard::grant($user);
        Notification::notify($user->id, trans_choice('giya.ledger.added_title', $count, ['count' => $count]), [
            'type'    => 'system',
            'message' => $note,
            'url'     => route('profile.stamps').'#stampHistory',
        ]);

        return $count;
    }
}
