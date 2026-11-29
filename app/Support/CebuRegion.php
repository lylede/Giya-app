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

    /**
     * "I'm from Santander and going to Bantayan Island": where the trip starts
     * and ends, and the parts of Cebu it passes through in between, in travel
     * order. Asked this, Giya AI used to see only "Bantayan" and suggested
     * Bantayan churches, with nothing to stop at on the way. Null when the
     * message is not a trip between two different parts of Cebu.
     *
     * @return array{from: string, to: string, origin: string, regions: string[]}|null
     */
    public static function journey(string $text): ?array
    {
        $t = self::plain($text);

        if (! preg_match('/ (?:from|gikan|galing|taga) (?:sa )?(.*)$/', $t, $m)) {
            return null;
        }

        $origin = self::firstPlace(' '.$m[1].' ');
        if (! $origin) {
            return null;
        }

        // The destination is the first other place in the message, before or after "from".
        $rest = preg_replace('/\b'.preg_quote($origin['town'], '/').'\b/', ' ', $t, 1);
        $dest = self::firstPlace(' '.$rest.' ');

        if (! $dest || $dest['region'] === $origin['region']) {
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
