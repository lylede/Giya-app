<?php

namespace App\Support;

use App\Models\SiteSetting;
use App\Models\StampReward;
use App\Models\User;

/**
 * The Pilgrim Certificate a full stamp card can give (Transactions > Stamp
 * card). The wording is the admin's (Transactions > Stamp card > Certificate
 * template) with :name, :card, :churches, :trips and :date filled in; the
 * page prints on one landscape sheet, or saves as a PDF from the browser.
 */
class Certificate
{
    private const DEFAULTS = [
        'heading'     => 'Certificate of Pilgrimage',
        'intro'       => 'This certifies that',
        'body'        => 'completed stamp card :card on GIYA, visiting :churches churches across Cebu in prayer, devotion and faith.',
        'verse'       => 'I have fought the good fight, I have finished the race, I have kept the faith.',
        'verse_ref'   => '2 Timothy 4:7',
        'signer'      => 'The GIYA Team',
        'signer_role' => 'Pilgrimage companion for the churches of Cebu',
    ];

    /** @return array<string, string> */
    public static function template(): array
    {
        $saved = json_decode((string) SiteSetting::read('certificate_template', ''), true);

        return array_merge(self::DEFAULTS, array_filter(array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULTS), fn ($v) => $v !== null));
    }

    public static function save(array $values): void
    {
        SiteSetting::write(['certificate_template' => json_encode(array_intersect_key($values, self::DEFAULTS))]);
    }

    /** What one certificate shows. */
    public static function for(StampReward $reward): array
    {
        $user = $reward->user;

        return self::fill([
            'name'     => $user->name ?? 'Pilgrim',
            'card'     => (int) $reward->card_number,
            'churches' => (int) ($user->total_churches_visited ?? 0),
            'trips'    => (int) ($user->total_pilgrimages ?? 0),
            'date'     => ($reward->granted_at ?? now())->translatedFormat('F j, Y'),
            'no'       => $reward->certificateNo(),
        ]);
    }

    /** A certificate with made-up details, for the admin's preview. */
    public static function sample(): array
    {
        return self::fill(['name' => 'Juan dela Cruz', 'card' => 2, 'churches' => 14, 'trips' => 3,
            'date' => now()->translatedFormat('F j, Y'), 'no' => 'GIYA-'.now()->format('Y').'-000000']);
    }

    private static function fill(array $d): array
    {
        $tpl = self::template();
        $swap = [':name' => $d['name'], ':card' => $d['card'], ':churches' => $d['churches'], ':trips' => $d['trips'], ':date' => $d['date']];

        return $d + [
            'heading'     => strtr($tpl['heading'], $swap),
            'intro'       => strtr($tpl['intro'], $swap),
            'body'        => strtr($tpl['body'], $swap),
            'verse'       => $tpl['verse'],
            'verse_ref'   => $tpl['verse_ref'],
            'signer'      => $tpl['signer'],
            'signer_role' => $tpl['signer_role'],
        ];
    }
}
