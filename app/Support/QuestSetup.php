<?php

namespace App\Support;

use App\Models\Church;
use App\Models\PassportQuest;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;

/**
 * The visit quests pilgrims do at every church of a trip, as the
 * administrator set them up (Admin > Passport > Visit quests).
 *
 *   built-in  pray, candle, highlight, photo: each can be hidden, renamed,
 *             and counted (or not) for the trip's 2 card stamps. Pray is the
 *             Stations of the Cross on a Visita Iglesia; the highlight only
 *             shows at churches that have one.
 *   extra     the administrator's own quests (g<id>): a name, what to do,
 *             a photo or a tap as proof, and whether they count for stamps.
 *
 * A renamed quest shows that name in every language; left blank, the
 * built-in translated name is used.
 *
 * One church can differ (Admin > Destinations > a church > Quests):
 *   churches.quest_setup  per quest key: on, stamps, title, sub, over the
 *                         settings for every church ({"candle": {"title":
 *                         "Light a candle at the Cross"}, "g3": {"on": false}})
 *   church_badges         quests only that church has (b<id>), after the rest
 * Every method takes the church; without one it answers for every church.
 */
class QuestSetup
{
    public const BUILT_IN = ['pray', 'candle', 'highlight', 'photo'];

    private const DEFAULTS = [
        'pray'      => ['on' => true, 'stamps' => true, 'title' => null, 'sub' => null],
        'candle'    => ['on' => true, 'stamps' => true, 'title' => null, 'sub' => null],
        'highlight' => ['on' => true, 'stamps' => false, 'title' => null, 'sub' => null],
        'photo'     => ['on' => true, 'stamps' => true, 'title' => null, 'sub' => null],
    ];

    /** @return array<string, array{on: bool, stamps: bool, title: ?string, sub: ?string}> */
    public static function builtIn(?Church $church = null): array
    {
        $saved = json_decode((string) SiteSetting::read('visit_quests', ''), true);
        $out = [];
        foreach (self::DEFAULTS as $key => $d) {
            $out[$key] = array_merge($d, array_intersect_key(is_array($saved[$key] ?? null) ? $saved[$key] : [], $d));
            if ($church) {
                $out[$key] = array_merge($out[$key], self::here($church, $key));
            }
        }

        return $out;
    }

    /**
     * What one church changes about a quest: only the keys it set.
     *
     * @return array{on?: bool, stamps?: bool, title?: string, sub?: string}
     */
    public static function here(Church $church, string $key): array
    {
        $all = is_array($church->quest_setup ?? null) ? $church->quest_setup : [];
        $mine = is_array($all[$key] ?? null) ? $all[$key] : [];
        $out = [];
        foreach (['on', 'stamps'] as $f) {
            if (array_key_exists($f, $mine)) {
                $out[$f] = (bool) $mine[$f];
            }
        }
        foreach (['title', 'sub'] as $f) {
            if (! empty($mine[$f])) {
                $out[$f] = (string) $mine[$f];
            }
        }

        return $out;
    }

    /** Save one church's changes to a quest; an empty list puts it back to the usual. */
    public static function saveHere(Church $church, string $key, array $values): void
    {
        $all = is_array($church->quest_setup) ? $church->quest_setup : [];
        $values = array_filter($values, fn ($v) => $v !== null && $v !== '');
        if ($values) {
            $all[$key] = $values;
        } else {
            unset($all[$key]);
        }
        $church->forceFill(['quest_setup' => $all ?: null])->save();
        self::forget();
    }

    public static function saveBuiltIn(string $key, array $values): void
    {
        $all = self::builtIn();
        $all[$key] = array_merge($all[$key], array_intersect_key($values, self::DEFAULTS[$key]));
        SiteSetting::write(['visit_quests' => json_encode($all)]);
    }

    /** After an administrator changes their quests. */
    public static function forget(): void
    {
        request()->attributes->remove('giya.extra_quests');
        request()->attributes->remove('giya.church_quests');
    }

    /**
     * The administrator's own quests shown at a church: those for every
     * church (less any hidden there), then the church's own.
     */
    public static function extras(?Church $church = null)
    {
        if (! $church) {
            return self::everywhere();
        }

        return self::everywhere()
            ->filter(fn ($q) => self::here($church, $q->key())['on'] ?? true)
            ->concat(self::own($church))
            ->values();
    }

    /** Quests only this church has (b<id>), in order. */
    public static function own(Church $church)
    {
        $memo = request()->attributes;
        $all = $memo->get('giya.church_quests', []);
        if (! array_key_exists($church->id, $all)) {
            $all[$church->id] = Schema::hasTable('church_badges')
                ? \App\Models\ChurchBadge::where('church_id', $church->id)->orderBy('sort_order')->orderBy('id')->get() : collect();
            $memo->set('giya.church_quests', $all);
        }

        return $all[$church->id];
    }

    /** The administrator's own quests for every church that are shown. */
    public static function everywhere()
    {
        // Read once per request: every quest name on a page asks for them.
        $memo = request()->attributes;
        if (! $memo->has('giya.extra_quests')) {
            $memo->set('giya.extra_quests', Schema::hasTable('passport_quests')
                ? PassportQuest::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get() : collect());
        }

        return $memo->get('giya.extra_quests');
    }

    /** An own quest by its key: g<id> for every church, b<id> for one church. */
    public static function extra(string $key, ?Church $church = null): PassportQuest|\App\Models\ChurchBadge|null
    {
        if (preg_match('/^g(\d+)$/', $key, $m)) {
            return self::everywhere()->firstWhere('id', (int) $m[1]);
        }
        if (preg_match('/^b(\d+)$/', $key, $m)) {
            return $church
                ? self::own($church)->firstWhere('id', (int) $m[1])
                : (Schema::hasTable('church_badges') ? \App\Models\ChurchBadge::find((int) $m[1]) : null);
        }

        return null;
    }

    /** Is this a quest pilgrims can do now (at this church)? */
    public static function isShown(string $key, ?Church $church = null): bool
    {
        if (in_array($key, self::BUILT_IN, true)) {
            return self::builtIn($church)[$key]['on'];
        }

        return $church
            ? self::extras($church)->contains(fn ($q) => $q->key() === $key)
            : (bool) self::extra($key);
    }

    public static function needsPhoto(string $key, ?Church $church = null): bool
    {
        return $key === 'photo' || (bool) self::extra($key, $church)?->needs_photo;
    }

    /**
     * The quests that must be done at every church for the trip's 2 stamps.
     * The highlight counts only at a church that has one.
     *
     * @return string[]
     */
    public static function stampKeys(?Church $church = null): array
    {
        $keys = [];
        foreach (self::builtIn($church) as $key => $q) {
            if ($q['on'] && $q['stamps'] && ($key !== 'highlight' || ! $church || $church->highlights()->exists())) {
                $keys[] = $key;
            }
        }

        return array_merge($keys, self::extras($church)->where('is_required', true)->map->key()->values()->all());
    }

    /** The name pilgrims see; Pray names the stations on a Visita Iglesia. */
    public static function title(string $key, array $stations = [], ?Church $church = null): string
    {
        if ($extra = self::extra($key, $church)) {
            return $extra->title;
        }
        $custom = self::builtIn($church)[$key]['title'] ?? null;
        // On a Visita Iglesia the prayer is always named by its stations.
        if ($custom && ! ($key === 'pray' && $stations)) {
            return $custom;
        }

        return match ($key) {
            'pray' => count($stations) === 0 ? __('giya.quest.pray_plain')
                : (count($stations) === 1 ? __('giya.quest.pray_one', ['a' => $stations[0]])
                : __('giya.quest.pray_two', ['a' => $stations[0], 'b' => end($stations)])),
            'candle' => __('giya.quest.candle_t'),
            'highlight' => __('giya.quest.highlight_t'),
            'photo' => __('giya.quest.photo_t'),
            default => $key,
        };
    }

    public static function sub(string $key, array $stations = [], ?string $highlight = null, ?Church $church = null): ?string
    {
        if ($extra = self::extra($key, $church)) {
            return $extra->description;
        }
        $custom = self::builtIn($church)[$key]['sub'] ?? null;
        if ($custom) {
            return $custom;
        }

        return match ($key) {
            'pray' => count($stations) ? __('giya.quest.pray_sub_visita') : __('giya.quest.pray_sub_plain'),
            'candle' => __('giya.quest.candle_sub'),
            'highlight' => $highlight,
            'photo' => __('giya.quest.photo_sub'),
            default => null,
        };
    }

    /** The plain name, for lists ("Sacred Heart: Light a candle, Take a photo"). */
    public static function name(string $key, ?Church $church = null): string
    {
        if ($extra = self::extra($key, $church)) {
            return $extra->title;
        }

        return self::builtIn($church)[$key]['title'] ?? null ?: match ($key) {
            'pray' => __('giya.quest.pray_plain'),
            'candle' => __('giya.quest.candle_t'),
            'highlight' => __('giya.quest.highlight_t'),
            'photo' => __('giya.quest.photo_t'),
            default => $key,
        };
    }

    /** Which drawn icon (plan/quest-icon) a quest shows. */
    public static function art(string $key, ?Church $church = null): string
    {
        return ['pray' => 'pray', 'candle' => 'candle', 'highlight' => 'highlight', 'photo' => 'photo'][$key]
            ?? (self::needsPhoto($key, $church) ? 'photo' : 'flag');
    }

    public static function icon(string $key, ?Church $church = null): string
    {
        return ['pray' => 'journal-text', 'candle' => 'giya-candle', 'highlight' => 'search', 'photo' => 'camera-fill'][$key]
            ?? (self::needsPhoto($key, $church) ? 'camera-fill' : 'flag-fill');
    }
}
