<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Which part of Cebu a town is in, and which part a question asks about.
 *
 * Giya AI used to get the churches grouped by town only, with nothing saying
 * where each town is. Asked for "churches in south Cebu" it guessed, and once
 * suggested Pilar on the Camotes Islands, which is north east. The prompt now
 * groups churches by these regions, so the model picks from the right list.
 *
 * Regions follow how pilgrims travel: the south (both coasts below Metro
 * Cebu), the midwest (Toledo side), the north, and the two island groups
 * reached by boat.
 */
final class CebuRegion
{
    /** In the order the prompt lists them. */
    public const REGIONS = [
        'metro' => [
            'label' => 'METRO CEBU',
            'towns' => ['cebu city', 'mandaue', 'lapu lapu', 'lapulapu', 'talisay', 'cordova', 'consolacion',
                        'liloan', 'minglanilla', 'naga', 'mactan', 'olango'],
        ],
        'south' => [
            'label' => 'SOUTH CEBU (south east and south west coasts)',
            'towns' => ['san fernando', 'carcar', 'sibonga', 'argao', 'dalaguete', 'alcoy', 'boljoon', 'oslob',
                        'santander', 'samboan', 'ginatilan', 'malabuyoc', 'alegria', 'badian', 'moalboal',
                        'alcantara', 'ronda', 'dumanjug', 'barili'],
        ],
        'midwest' => [
            'label' => 'MIDWEST CEBU (Toledo side)',
            'towns' => ['toledo', 'pinamungajan', 'aloguinsan', 'balamban', 'asturias', 'tuburan'],
        ],
        'north' => [
            'label' => 'NORTH CEBU',
            'towns' => ['compostela', 'danao', 'carmen', 'catmon', 'sogod', 'borbon', 'tabogon', 'tabuelan',
                        'bogo', 'san remigio', 'medellin', 'daanbantayan'],
        ],
        'camotes' => [
            'label' => 'CAMOTES ISLANDS (north east, by boat from Danao)',
            'towns' => ['pilar', 'poro', 'tudela', 'san francisco', 'camotes'],
        ],
        'bantayan' => [
            'label' => 'BANTAYAN ISLAND (far north, by boat from Hagnaya, San Remigio)',
            'towns' => ['bantayan', 'madridejos', 'santa fe'],
        ],
    ];

    /** Words a devotee uses for each region, in English, Cebuano and Filipino. */
    private const ASKED = [
        'south'    => '/\b(south\w*|habagatan|timog|katimugan)\b/',
        'north'    => '/\b(north\w*|amihanan|hilaga|hilagang)\b/',
        'midwest'  => '/\b(midwest|mid west|west|western|kasadpan|kanluran|kanlurang)\b/',
        'camotes'  => '/\bcamotes\b/',
        'bantayan' => '/\bbantayan\b/',
        'metro'    => '/\b(metro|downtown|cebu city|city proper)\b/',
    ];

    /**
     * How the parts of Cebu follow one another on the way from the south to
     * the far north. The island groups hang off the north by boat; the
     * midwest (Toledo side) sits level with Metro Cebu.
     */
    private const WAY = ['south' => 0, 'midwest' => 1, 'metro' => 1, 'north' => 2, 'bantayan' => 3, 'camotes' => 3];

    /** Words that say where a trip starts (in plain text, with a space each side). */
    private const FROM = '/ (?:from|start(?:s|ed|ing)?(?: out)?(?: in| at| from)?|leav(?:e|es|ing)(?: from)?|depart(?:s|ing)?(?: from)?|begin(?:s|ning)?(?: in| at)?|coming from|gikan(?: sa)?|galing(?: sa)?|taga|(?:i am|im|i m|we are|we re) (?:in|at)|currently in|based in) /';

    /** Words that say where a trip is going. */
    private const GOING = '/ (?:going to|go to|goin to|headed to|heading to|head to|travel(?:l?ing)? to|trip to|drive to|driving to|going|towards?|padulong sa|papunta sa|adto sa|punta sa) /';

    /**
     * "I'm from Santander and going to Bantayan Island", "I want to start in
     * Santander going to Bantayan", "Santander to Bantayan": where the trip
     * starts and ends, and the parts of Cebu it passes through in between, in
     * travel order. Asked this, Giya AI used to see only "Bantayan" and
     * suggested Bantayan churches, with nothing to stop at on the way. Null
     * when the message is not a trip between two different parts of Cebu.
     *
     * @return array{from: string, to: string, origin: string, regions: string[]}|null
     */
    public static function journey(string $text): ?array
    {
        $t = self::plain($text);

        $origin = self::placeAfter($t, self::FROM);
        $dest   = self::placeAfter($t, self::GOING);

        if (! $origin && ! $dest) {
            // "Santander to Bantayan"
            $towns = array_merge(...array_column(self::REGIONS, 'towns'));
            usort($towns, fn ($x, $y) => strlen($y) <=> strlen($x));
            $names = implode('|', array_map(fn ($n) => preg_quote($n, '/'), $towns));

            if (preg_match('/ ('.$names.') to ('.$names.') /', $t, $m)) {
                $origin = self::firstPlace(' '.$m[1].' ');
                $dest   = self::firstPlace(' '.$m[2].' ');
            }
        }

        if (! $origin && ! $dest) {
            return null;
        }

        // One end is known: the other is the first other place the message names.
        $other = function (array $known) use ($t) {
            $rest = preg_replace('/\b'.preg_quote($known['town'], '/').'\b/', ' ', $t, 1);

            return self::firstPlace(' '.$rest.' ');
        };
        $origin ??= $other($dest);
        $dest   ??= $other($origin);

        if (! $origin || ! $dest || $dest['region'] === $origin['region']) {
            return null;
        }

        [$from, $to] = [$origin['region'], $dest['region']];
        [$a, $b] = [self::WAY[$from], self::WAY[$to]];

        $regions = array_values(array_filter(array_keys(self::WAY), function ($r) use ($a, $b, $from, $to) {
            $at = self::WAY[$r];

            return $at >= min($a, $b) && $at <= max($a, $b)
                && ! ($at === 3 && $r !== $from && $r !== $to)          // the other island group is a different trip
                && ! ($r === 'midwest' && ! in_array('midwest', [$from, $to], true));
        }));

        usort($regions, fn ($x, $y) => self::WAY[$x] <=> self::WAY[$y]);

        return [
            'from'    => $from,
            'to'      => $to,
            'origin'  => $origin['town'],
            'regions' => $a > $b ? array_reverse($regions) : $regions,
        ];
    }

    /** The place named right after one of these marker words ("start in ...", "going to ..."). */
    private static function placeAfter(string $plain, string $markers): ?array
    {
        if (! preg_match_all($markers, $plain, $all, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        foreach ($all[0] as [$found, $at]) {
            // From the space that ends the marker, so the place must follow within a few words.
            $place = self::firstPlace(substr($plain, $at + strlen($found) - 1, 40).' ');

            if ($place && $place['at'] <= 22) {
                return $place;
            }
        }

        return null;
    }

    /** The town or place named earliest in already-plain text, with its region. */
    private static function firstPlace(string $plain): ?array
    {
        $best = null;

        foreach (self::REGIONS as $key => $region) {
            foreach ($region['towns'] as $town) {
                $at = strpos($plain, ' '.$town.' ');

                if ($at !== false && ($best === null || $at < $best['at'])) {
                    $best = ['region' => $key, 'town' => $town, 'at' => $at];
                }
            }
        }

        return $best;
    }

    /** The region key for a town or address; null when the town is unknown. */
    public static function of(?string $where): ?string
    {
        $where = self::plain((string) $where);
        if (trim($where) === '') {
            return null;
        }

        /* Metro last: "Cebu" appears in many addresses ("Lindogon, Sibonga,
           Cebu"), and the town is the better clue. */
        foreach (['south', 'midwest', 'north', 'camotes', 'bantayan', 'metro'] as $key) {
            foreach (self::REGIONS[$key]['towns'] as $town) {
                if (str_contains($where, ' '.$town.' ')) {
                    return $key;
                }
            }
        }

        return null;
    }

    public static function label(?string $key): string
    {
        return self::REGIONS[$key]['label'] ?? 'OTHER CEBU';
    }

    /** The region a message asks about ("churches in south cebu"), if any. */
    public static function asked(string $text): ?string
    {
        $text = self::plain($text);

        foreach (self::ASKED as $key => $pattern) {
            if (preg_match($pattern, $text)) {
                return $key;
            }
        }

        return null;
    }

    private static function plain(string $text): string
    {
        return ' '.trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text)))).' ';
    }
}
