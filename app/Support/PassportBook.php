<?php

namespace App\Support;

use App\Http\Controllers\VisitController;
use App\Models\Church;
use App\Models\ChurchBadge;
use App\Models\ChurchStamp;
use App\Models\Notification;
use App\Models\PassportBadge;
use App\Models\User;
use App\Models\VisitHistory;
use App\Services\RoutePlanner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * The Pilgrim Passport as a book of church pages, like visa pages.
 *
 * Every church has a page. On it are badges, earned by small quests done at
 * the church: the standard ones every church has (pray, light a candle, find
 * the highlight where it has one, take a photo) and any an admin added for
 * that church ("Photo with the Santo Niño"). Once every required badge is
 * collected, over one visit or several, the church's official stamp is
 * given: the visa is approved.
 *
 * A badge is collected at the church: the phone's location must be within
 * the church area, or the pilgrim checked in there today (from the map or a
 * trip). Quests done on a trip stop count too (QuestController).
 */
class PassportBook
{
    public const STANDARD = ['pray', 'candle', 'highlight', 'photo'];

    private const ICONS = [
        'pray'      => 'giya-pilgrim',
        'candle'    => 'giya-candle',
        'highlight' => 'gem',
        'photo'     => 'camera-fill',
    ];

    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('church_stamps');
    }

    /**
     * The badges on a church's page, in order.
     *
     * @return array<int, array{key: string, title: string, desc: string, icon: string, photo: bool, required: bool, custom: ?ChurchBadge}>
     */
    public static function badgesFor(Church $church): array
    {
        $out = [];
        foreach (self::STANDARD as $key) {
            if ($key === 'highlight' && ! $church->highlights()->exists()) {
                continue;
            }
            $out[] = [
                'key'      => $key,
                'title'    => __('giya.book.std_'.$key),
                'desc'     => __('giya.book.std_'.$key.'_d'),
                'icon'     => self::ICONS[$key],
                'art'      => $key === 'highlight' ? 'look' : $key,
                'photo'    => $key === 'photo',
                'required' => true,
                'custom'   => null,
            ];
        }

        // Quests an admin set for every church.
        foreach (self::globalQuests() as $q) {
            $out[] = [
                'key'      => $q->key(),
                'title'    => $q->title,
                'desc'     => (string) $q->description,
                'icon'     => $q->needs_photo ? 'camera-fill' : 'giya-footprint',
                'art'      => $q->art(),
                'photo'    => $q->needs_photo,
                'required' => $q->is_required,
                'custom'   => null,
            ];
        }

        foreach ($church->passportBadges()->get() as $b) {
            $out[] = [
                'key'      => $b->key(),
                'title'    => $b->title,
                'desc'     => (string) $b->description,
                'icon'     => $b->needs_photo ? 'camera-fill' : 'giya-footprint',
                'art'      => $b->art(),
                'photo'    => $b->needs_photo,
                'required' => $b->is_required,
                'custom'   => $b,
            ];
        }

        return $out;
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\PassportQuest> */
    public static function globalQuests()
    {
        return Schema::hasTable('passport_quests')
            ? \App\Models\PassportQuest::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()
            : collect();
    }

    public static function find(Church $church, string $key): ?array
    {
        return collect(self::badgesFor($church))->firstWhere('key', $key);
    }

    /** One church's page for a pilgrim: the badges with what they collected, and the stamp. */
    public static function page(User $user, Church $church): array
    {
        $have = PassportBadge::where('user_id', $user->id)->where('church_id', $church->id)
            ->get()->keyBy('badge');

        $badges = collect(self::badgesFor($church))->map(fn ($b) => $b + [
            'done' => $have->get($b['key']),
        ]);

        $required = $badges->where('required', true);

        return [
            'church'   => $church,
            'badges'   => $badges->values(),
            'need'     => $required->count(),
            'got'      => $required->filter(fn ($b) => $b['done'])->count(),
            'extra'    => $badges->where('required', false)->filter(fn ($b) => $b['done'])->count(),
            'stamp'    => ChurchStamp::where('user_id', $user->id)->where('church_id', $church->id)->first(),
            'visited'  => VisitHistory::where('user_id', $user->id)->where('church_id', $church->id)->min('visited_at'),
        ];
    }

    /**
     * Every page the pilgrim has started: churches they visited or collected
     * a badge at. Stamped pages first (newest stamp first), then the rest by
     * how close they are to their stamp.
     */
    public static function pages(User $user): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        $ids = VisitHistory::where('user_id', $user->id)->distinct()->pluck('church_id')
            ->merge(PassportBadge::where('user_id', $user->id)->distinct()->pluck('church_id'))
            ->unique()->values();

        return Church::with(['primaryImage', 'images'])->whereIn('id', $ids)->get()
            ->map(fn (Church $c) => self::page($user, $c))
            ->sortBy([
                fn ($a, $b) => (int) (bool) $b['stamp'] <=> (int) (bool) $a['stamp'],
                fn ($a, $b) => $a['stamp'] && $b['stamp']
                    ? $b['stamp']->stamped_at <=> $a['stamp']->stamped_at
                    : ($b['got'] / max(1, $b['need'])) <=> ($a['got'] / max(1, $a['need'])),
            ])->values();
    }

    /**
     * Is the pilgrim at the church? The phone's position within the church
     * area, or a check-in there today.
     */
    public static function isThere(User $user, Church $church, ?float $lat, ?float $lng, ?float $accuracy = null): bool
    {
        // The admin turned "be at the church" off (a demo): trusted.
        if (! Presence::required()) {
            return true;
        }

        /* Only the phone's own position, sent just now, counts. An earlier
           check-in there today does not: it let quests through from home
           all day after one visit. A position rougher than MAX_ACCURACY_M
           (a laptop guessing from its internet connection) is no proof. */
        if ($lat === null || $lng === null || $church->latitude === null || $church->longitude === null) {
            return false;
        }
        if ($accuracy !== null && $accuracy > Presence::MAX_ACCURACY_M) {
            return false;
        }

        $metres = RoutePlanner::km([$lat, $lng], [(float) $church->latitude, (float) $church->longitude]) * 1000;

        return $metres <= VisitController::ACCEPT_M;
    }

    /**
     * Collect a badge, then give the church stamp if that was the last one
     * needed. Returns the stamp when it was given just now.
     */
    public static function collect(User $user, Church $church, string $key, ?string $photo = null, ?string $note = null): ?ChurchStamp
    {
        if (! self::ready()) {
            return null;
        }

        $row = PassportBadge::firstOrNew(['user_id' => $user->id, 'church_id' => $church->id, 'badge' => $key]);
        $row->fill([
            'photo_url'    => $photo ?? $row->photo_url,
            'note'         => $note ?? $row->note,
            'completed_at' => $row->completed_at ?? now(),
        ])->save();

        return self::stampIfDue($user, $church);
    }

    /** Give the church stamp when every required badge is collected. */
    public static function stampIfDue(User $user, Church $church): ?ChurchStamp
    {
        $page = self::page($user, $church);

        if ($page['stamp'] || $page['need'] === 0 || $page['got'] < $page['need']) {
            return null;
        }

        $stamp = ChurchStamp::firstOrCreate(
            ['user_id' => $user->id, 'church_id' => $church->id],
            ['stamped_at' => now()]
        );

        if ($stamp->wasRecentlyCreated) {
            // Kept quietly on the church's passport page: no window, no bell.
            // Stamps on the card come from whole trips (StampLedger), not single churches.
            $stamp->update(['seen_at' => now()]);

            return $stamp;
        }

        return null;
    }

    /**
     * Which church the pilgrim is at: one they checked in at today, else the
     * nearest within the church area. For events at any church.
     */
    public static function churchHere(User $user, ?float $lat, ?float $lng): ?Church
    {
        $today = VisitHistory::where('user_id', $user->id)->where('visited_at', '>=', now()->startOfDay())
            ->latest('visited_at')->value('church_id');

        if ($lat !== null && $lng !== null) {
            $near = Church::active()->whereNotNull('latitude')->whereNotNull('longitude')
                ->whereBetween('latitude', [$lat - 0.01, $lat + 0.01])
                ->whereBetween('longitude', [$lng - 0.01, $lng + 0.01])
                ->get()
                ->map(fn ($c) => [$c, RoutePlanner::km([$lat, $lng], [(float) $c->latitude, (float) $c->longitude]) * 1000])
                ->filter(fn ($x) => $x[1] <= VisitController::ACCEPT_M)
                ->sortBy(fn ($x) => $x[1])->first();

            if ($near) {
                return $near[0];
            }
        }

        // An earlier check-in today counts only while "be at the church" is off.
        if ($today && ! Presence::required()) {
            return Church::find($today);
        }

        /* "Be at the church" is off (a demo): the nearest church to the
           phone counts, however far away it is. */
        if (! Presence::required() && $lat !== null && $lng !== null) {
            return Church::active()->whereNotNull('latitude')->whereNotNull('longitude')->get()
                ->sortBy(fn ($c) => RoutePlanner::km([$lat, $lng], [(float) $c->latitude, (float) $c->longitude]))
                ->first();
        }

        return null;
    }

    /** How many church stamps the pilgrim has. */
    public static function stampCount(User $user): int
    {
        return self::ready() ? ChurchStamp::where('user_id', $user->id)->count() : 0;
    }
}
