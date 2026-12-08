<?php

namespace App\Support;

use App\Models\SiteSetting;

/**
 * "Be at the church": visit quests, Mass check-in and church badges count
 * only when the phone's own position, sent with the tap, is near the church
 * and precise enough. See PassportBook::isThere.
 *
 * An admin can turn it off (Faith Quests > Visit quests), for a demo away
 * from the churches or a church whose position is wrong. Off, every check
 * passes and pilgrims are trusted.
 */
final class Presence
{
    public const SETTING = 'require_location';

    /** A position rougher than this (metres) does not show the pilgrim is at the church. */
    public const MAX_ACCURACY_M = 300;

    public static function required(): bool
    {
        try {
            return SiteSetting::read(self::SETTING, '1') !== '0';
        } catch (\Throwable) {
            return true;   // no settings table yet: the safe default
        }
    }

    public static function set(bool $on): void
    {
        SiteSetting::write([self::SETTING => $on ? '1' : '0']);
    }
}
