<?php

namespace App\Support;

use App\Models\MassReminder;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * "Remind me" on a Mass in a church's Schedule tab: a bell note and a push
 * an hour before it starts. A weekly Mass is reminded every week until the
 * pilgrim turns it off; a dated Mass once.
 *
 * Sent by the scheduler every five minutes, and also when the pilgrim
 * opens GIYA, in case the scheduler is off.
 */
class MassReminders
{
    public const BEFORE_MINUTES = 60;

    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('mass_reminders');
    }

    /** Turn a reminder on or off; returns whether it is on now. */
    public static function toggle(User $user, Schedule $mass, ?int $weekday): bool
    {
        $row = MassReminder::where('user_id', $user->id)->where('schedule_id', $mass->id)
            ->where('weekday', $weekday)->first();

        if ($row) {
            $row->delete();

            return false;
        }

        MassReminder::create(['user_id' => $user->id, 'schedule_id' => $mass->id, 'weekday' => $weekday, 'created_at' => now()]);

        return true;
    }

    /** @return array<string, true> "scheduleId:weekday" keys the pilgrim has on */
    public static function keysFor(int $userId): array
    {
        if (! self::ready()) {
            return [];
        }

        return MassReminder::where('user_id', $userId)->get()
            ->mapWithKeys(fn ($r) => [$r->schedule_id.':'.($r->weekday ?? 'd') => true])->all();
    }

    /** For everyone, from the scheduler. */
    public static function deliverAll(): int
    {
        if (! self::ready()) {
            return 0;
        }

        $sent = 0;
        MassReminder::with('schedule.church')->chunkById(500, function ($rows) use (&$sent) {
            foreach ($rows as $r) {
                $sent += (int) self::deliver($r);
            }
        });

        return $sent;
    }

    /** From a page load: at most every five minutes per pilgrim. */
    public static function deliverIfDue(User $user): void
    {
        if (! self::ready()) {
            return;
        }

        Cache::remember('mass-reminders:'.$user->id, 300, function () use ($user) {
            MassReminder::with('schedule.church')->where('user_id', $user->id)->get()->each(fn ($r) => self::deliver($r));

            return true;
        });
    }

    /** Send this reminder if its Mass starts within the hour. */
    public static function deliver(MassReminder $r): bool
    {
        $mass = $r->schedule;
        if (! $mass || ! $mass->church || ! $mass->start_time || $mass->status !== 'Published') {
            return false;
        }

        $now = now()->timezone(config('app.timezone'));
        $day = $now->copy()->startOfDay();

        // Today's Mass, or tomorrow's when it is just after midnight.
        foreach ([$day, $day->copy()->addDay()] as $d) {
            $fits = $r->weekday === null
                ? MassTime::occursOn($mass, $d)
                : $d->dayOfWeek === $r->weekday && MassTime::occursOn($mass, $d);
            if (! $fits) {
                continue;
            }

            [$h, $m] = array_map('intval', explode(':', $mass->start_time) + [1 => 0]);
            $starts = $d->copy()->setTime($h, $m);

            if (! $now->betweenIncluded($starts->copy()->subMinutes(self::BEFORE_MINUTES), $starts)) {
                continue;
            }

            $title = __('giya.massrem.title', ['time' => $starts->format('g:i A')]);
            $body = __('giya.massrem.body', ['church' => $mass->church->name]);
            $url = route('churches.show', $mass->church).'#church-schedule';

            $made = Notification::insertOrIgnore([[
                'user_id'    => $r->user_id,
                'type'       => 'schedule',
                'title'      => $title,
                'message'    => $body,
                'url'        => $url,
                'dedupe_key' => 'mass:'.$mass->id.':'.$starts->toDateString(),
                'is_read'    => false,
                'created_at' => now(),
            ]]);

            if ($made) {
                WebPush::toUsers([$r->user_id], ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => 'mass-'.$mass->id]);

                // A dated Mass is reminded once.
                if ($r->weekday === null && ! $mass->weekdays()) {
                    $r->delete();
                }
            }

            return (bool) $made;
        }

        return false;
    }
}
