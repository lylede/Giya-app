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
    public static function builtIn(): array
    {
        $saved = json_decode((string) SiteSetting::read('visit_quests', ''), true);
        $out = [];
        foreach (self::DEFAULTS as $key => $d) {
            $out[$key] = array_merge($d, array_intersect_key(is_array($saved[$key] ?? null) ? $saved[$key] : [], $d));
        }

        return $out;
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
    }

    /** The administrator's own quests that are shown. */
    public static function extras()
    {
        // Read once per request: every quest name on a page asks for them.
        $memo = request()->attributes;
        if (! $memo->has('giya.extra_quests')) {
            $memo->set('giya.extra_quests', Schema::hasTable('passport_quests')
                ? PassportQuest::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get() : collect());
        }

        return $memo->get('giya.extra_quests');
    }

    public static function extra(string $key): ?PassportQuest
    {
        return preg_match('/^g(\d+)$/', $key, $m) ? self::extras()->firstWhere('id', (int) $m[1]) : null;
    }

    /** Is this a quest pilgrims can do now? */
    public static function isShown(string $key): bool
    {
        return in_array($key, self::BUILT_IN, true) ? self::builtIn()[$key]['on'] : (bool) self::extra($key);
    }

    public static function needsPhoto(string $key): bool
    {
        return $key === 'photo' || (bool) self::extra($key)?->needs_photo;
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
        foreach (self::builtIn() as $key => $q) {
            if ($q['on'] && $q['stamps'] && ($key !== 'highlight' || ! $church || $church->highlights()->exists())) {
                $keys[] = $key;
            }
        }

        return array_merge($keys, self::extras()->where('is_required', true)->map->key()->all());
    }

    /** The name pilgrims see; Pray names the stations on a Visita Iglesia. */
    public static function title(string $key, array $stations = []): string
    {
        if ($extra = self::extra($key)) {
            return $extra->title;
        }
        $custom = self::builtIn()[$key]['title'] ?? null;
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

    public static function sub(string $key, array $stations = [], ?string $highlight = null): ?string
    {
        if ($extra = self::extra($key)) {
            return $extra->description;
        }
        $custom = self::builtIn()[$key]['sub'] ?? null;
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
    public static function name(string $key): string
    {
        if ($extra = self::extra($key)) {
            return $extra->title;
        }

        return self::builtIn()[$key]['title'] ?? null ?: match ($key) {
            'pray' => __('giya.quest.pray_plain'),
            'candle' => __('giya.quest.candle_t'),
            'highlight' => __('giya.quest.highlight_t'),
            'photo' => __('giya.quest.photo_t'),
            default => $key,
        };
    }

    public static function icon(string $key): string
    {
        return ['pray' => 'journal-text', 'candle' => 'giya-candle', 'highlight' => 'search', 'photo' => 'camera-fill'][$key]
            ?? (self::needsPhoto($key) ? 'camera-fill' : 'flag-fill');
    }
}
