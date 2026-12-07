<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * A short line from the Gospels with each Sunday Mass stamp, one a week in
 * turn, from the World English Bible (public domain). These are not the
 * readings of the day's Mass.
 */
final class GospelVerses
{
    /** @var array<int, array{0: string, 1: string}> [reference, text] */
    public const VERSES = [
        ['John 6:35', 'I am the bread of life. Whoever comes to me will not be hungry, and whoever believes in me will never be thirsty.'],
        ['Matthew 11:28', 'Come to me, all you who labor and are heavily burdened, and I will give you rest.'],
        ['John 14:6', 'I am the way, the truth, and the life. No one comes to the Father, except through me.'],
        ['Matthew 18:20', 'For where two or three are gathered together in my name, there I am in the middle of them.'],
        ['John 15:5', 'I am the vine. You are the branches. He who remains in me and I in him bears much fruit, for apart from me you can do nothing.'],
        ['Luke 22:19', 'This is my body which is given for you. Do this in memory of me.'],
        ['Matthew 5:8', 'Blessed are the pure in heart, for they shall see God.'],
        ['John 8:12', 'I am the light of the world. He who follows me will not walk in the darkness, but will have the light of life.'],
        ['Luke 6:36', 'Therefore be merciful, even as your Father is also merciful.'],
        ['John 10:11', 'I am the good shepherd. The good shepherd lays down his life for the sheep.'],
        ['Matthew 7:7', 'Ask, and it will be given you. Seek, and you will find. Knock, and it will be opened for you.'],
        ['John 13:34', 'A new commandment I give to you, that you love one another. Just as I have loved you, you also love one another.'],
        ['Matthew 5:9', 'Blessed are the peacemakers, for they shall be called children of God.'],
        ['John 14:27', 'Peace I leave with you. My peace I give to you; not as the world gives, I give to you. Don\'t let your heart be troubled, neither let it be fearful.'],
        ['Luke 9:23', 'If anyone desires to come after me, let him deny himself, take up his cross, and follow me.'],
        ['Matthew 6:33', 'But seek first God\'s Kingdom and his righteousness; and all these things will be given to you as well.'],
        ['John 6:51', 'I am the living bread which came down out of heaven. If anyone eats of this bread, he will live forever.'],
        ['Matthew 5:14', 'You are the light of the world. A city located on a hill can\'t be hidden.'],
        ['John 11:25', 'I am the resurrection and the life. He who believes in me will still live, even if he dies.'],
        ['Luke 6:31', 'As you would like people to do to you, do exactly so to them.'],
        ['John 3:16', 'For God so loved the world, that he gave his one and only Son, that whoever believes in him should not perish, but have eternal life.'],
        ['Matthew 28:20', 'Behold, I am with you always, even to the end of the age.'],
    ];

    /** The verse for the weekend this day belongs to: [reference, text]. */
    public static function forWeekend(Carbon $day): array
    {
        $sunday = $day->copy()->isSunday() ? $day->copy() : $day->copy()->next(Carbon::SUNDAY);
        $weeks = intdiv((int) $sunday->startOfDay()->timestamp, 7 * 86400);

        return self::VERSES[$weeks % count(self::VERSES)];
    }
}
