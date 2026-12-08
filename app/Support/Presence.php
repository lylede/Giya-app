<?php

namespace App\Support;

use App\Models\SiteSetting;

/**
 * "Be at the church": visit quests, Mass check-in and church badges count
 * only when the phone is near the church (or the pilgrim checked in there
 * today). See PassportBook::isThere.
 *
 * An admin can turn it off (Faith Quests > Visit quests), for a demo away
 * from the churches or a church whose position is wrong. Off, every check
 * passes and pilgrims are trusted.
 */
final class Presence
{
    public const SETTING = 'require_location';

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
