<?php

namespace App\Support;

use App\Models\Church;
use App\Models\Itinerary;
use App\Models\QuestCompletion;
use App\Models\User;
use App\Models\VisitHistory;

/**
 * The Pilgrim Passport (panel revision: make GIYA more enticing).
 *
 * Stamps: one for every church the pilgrim has visited, dated by the first
 * visit. Badges: milestones worked out from their visits and quests, so
 * nothing extra is stored and a badge can never disagree with the history
 * it is based on. No leaderboard: each pilgrim sees only their own.
 */
class PilgrimPassport
{
    /**
     * Each badge: its icon, and how far along the pilgrim is.
     * Keys are also the language keys (giya.badge.<key>_t / _b).
     */
    private const BADGES = [
        'first_visit'     => ['icon' => 'giya-footprint', 'goal' => 1],
        'visita_complete' => ['icon' => 'giya-seven',     'goal' => 1],
        // Coming back to Sunday Mass (the stamp card's weekends in a row).
        'sundays_4'       => ['icon' => 'giya-candle',    'goal' => 4],
        'sundays_8'       => ['icon' => 'giya-road',      'goal' => 8],
        'sundays_12'      => ['icon' => 'giya-magellan',  'goal' => 12],
        'sundays_52'      => ['icon' => 'trophy-fill',    'goal' => 52],
        'card_filled'     => ['icon' => 'giya-tally',     'goal' => 1],
        'first_basilica'  => ['icon' => 'giya-spires',    'goal' => 1],
        'churches_10'     => ['icon' => 'geo-alt-fill',   'goal' => 10],
        'churches_25'     => ['icon' => 'giya-nearby',    'goal' => 25],
        'candles_10'      => ['icon' => 'giya-candle',    'goal' => 10],
        'photos_5'        => ['icon' => 'camera-fill',    'goal' => 5],
        'quests_25'       => ['icon' => 'award-fill',     'goal' => 25],
        // Sharing the experience: approved trip stories.
        'story_1'         => ['icon' => 'pencil-square',  'goal' => 1],
        'story_5'         => ['icon' => 'giya-comment',   'goal' => 5],
        'story_10'        => ['icon' => 'trophy-fill',    'goal' => 10],
    ];

    /**
     * @return array<int, array{key: string, icon: string, earned: bool, have: int, goal: int}>
     */
    public static function badges(User $user): array
    {
        $have = self::counts($user);

        // Earned ones first, in their own order; then the rest, closest first.
        return collect(self::BADGES)->map(fn ($b, $key) => [
            'key'    => $key,
            'icon'   => $b['icon'],
            'have'   => min($have[$key], $b['goal']),
            'goal'   => $b['goal'],
            'earned' => $have[$key] >= $b['goal'],
        ])->values()
            ->sortBy([
                fn ($a, $b) => (int) $b['earned'] <=> (int) $a['earned'],
                fn ($a, $b) => $a['earned'] ? 0 : ($b['have'] / $b['goal']) <=> ($a['have'] / $a['goal']),
            ])->values()->all();
    }

    /** @return string[] keys of the badges earned */
    public static function earnedKeys(User $user): array
    {
        return collect(self::badges($user))->where('earned', true)->pluck('key')->all();
    }

    /**
     * One stamp per church visited, newest first.
     *
     * @return \Illuminate\Support\Collection<int, array{church: Church, first: \Carbon\CarbonInterface}>
     */
    public static function stamps(User $user)
    {
        $firsts = VisitHistory::where('user_id', $user->id)
            ->selectRaw('church_id, MIN(visited_at) as first_visit')
            ->groupBy('church_id')
            ->pluck('first_visit', 'church_id');

        $churches = Church::with(['primaryImage', 'images'])->whereIn('id', $firsts->keys())->get()->keyBy('id');

        return $firsts->map(fn ($first, $id) => $churches->has($id)
                ? ['church' => $churches[$id], 'first' => \Illuminate\Support\Carbon::parse($first)]
                : null)
            ->filter()->sortByDesc(fn ($s) => $s['first'])->values();
    }

    /** @return array{stamps: int, badges: int, quests: int, churches: int} */
    public static function stats(User $user): array
    {
        $have = self::counts($user);

        return [
            'stamps'   => PassportBook::stampCount($user),
            'badges'   => count(self::earnedKeys($user)),
            'quests'   => $have['quests_25'],
            'churches' => Church::active()->count(),
        ];
    }

    /** @return array<string, int> how many of each badge's thing the pilgrim has */
    private static function counts(User $user): array
    {
        $churches = VisitHistory::where('user_id', $user->id)->distinct()->count('church_id');

        $basilicas = VisitHistory::where('visit_history.user_id', $user->id)
            ->join('churches', 'churches.id', '=', 'visit_history.church_id')
            ->join('church_categories', 'church_categories.id', '=', 'churches.category_id')
            ->whereRaw('LOWER(church_categories.name) = ?', ['basilica'])
            ->distinct()->count('visit_history.church_id');

        $visita = Itinerary::where('user_id', $user->id)->where('status', 'Completed')
            ->whereHas('itineraryType', fn ($q) => $q->whereRaw('LOWER(name) = ?', ['visita iglesia']))
            ->count();

        // Badges collected on passport pages (trip quests are copied there too).
        $quests = PassportBook::ready()
            ? \App\Models\PassportBadge::where('user_id', $user->id)
            : QuestCompletion::where('user_id', $user->id);
        $badge = PassportBook::ready() ? 'badge' : 'quest';

        [, $bestSundays] = StampCard::streaks(StampCard::weeks($user->id));
        $stories = \Illuminate\Support\Facades\Schema::hasTable('trip_stories')
            ? \App\Models\TripStory::where('user_id', $user->id)->where('status', 'Approved')->count()
            : 0;
        $cards = \App\Models\StampReward::ready()
            ? \App\Models\StampReward::where('user_id', $user->id)->whereNotNull('card_number')->count()
            : 0;

        return [
            'first_visit'     => $churches,
            'first_basilica'  => $basilicas,
            'churches_10'     => $churches,
            'churches_25'     => $churches,
            'visita_complete' => $visita,
            'candles_10'      => (clone $quests)->where($badge, 'candle')->count(),
            'photos_5'        => (clone $quests)->whereNotNull('photo_url')->count(),
            'quests_25'       => (clone $quests)->count(),
            'sundays_4'       => $bestSundays,
            'sundays_8'       => $bestSundays,
            'sundays_12'      => $bestSundays,
            'sundays_52'      => $bestSundays,
            'card_filled'     => $cards,
            'story_1'         => $stories,
            'story_5'         => $stories,
            'story_10'        => $stories,
        ];
    }
}
