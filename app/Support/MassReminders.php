<?php

namespace App\Support;

use App\Models\DevoteePreference;
use App\Models\Notification;
use App\Models\User;
use App\Models\VisitHistory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The Saturday evening Mass reminder: "Mass tomorrow at your parish". Sent
 * once per weekend to pilgrims with Mass schedule reminders on who have not
 * been to Mass yet that weekend. It names their parish (My Parish), or the
 * church they visit most, and its next Mass.
 *
 * Sent by the scheduler on Saturday at 5 PM, and also when a pilgrim opens
 * GIYA on a Saturday afternoon or evening, in case the scheduler is off.
 */
class MassReminders
{
    public const FROM_HOUR = 15;

    public static function dueNow(?Carbon $now = null): bool
    {
        $now = ($now ?? now())->copy()->timezone(config('app.timezone'));

        return $now->isSaturday() && $now->hour >= self::FROM_HOUR;
    }

    /** For everyone, from the scheduler. */
    public static function deliverAll(): int
    {
        if (! self::dueNow()) {
            return 0;
        }

        $sent = 0;
        User::where('role', '!=', 'admin')->where('status', 'Active')->chunkById(200, function ($users) use (&$sent) {
            foreach ($users as $u) {
                $sent += (int) self::deliverFor($u);
            }
        });

        return $sent;
    }

    /** From a page load: at most once an hour per pilgrim. */
    public static function deliverIfDue(User $user): void
    {
        if (! self::dueNow() || $user->role === 'admin') {
            return;
        }

        Cache::remember('mass-reminder-check:'.$user->id, 3600, function () use ($user) {
            self::deliverFor($user);

            return true;
        });
    }

    public static function deliverFor(User $user): bool
    {
        $prefs = DevoteePreference::where('user_id', $user->id)->first();
        if ($prefs && ! $prefs->notify_mass_schedule) {
            return false;
        }

        $weekend = StampCard::weekOf(now());
        if (in_array($weekend, StampCard::weeks($user->id), true)) {
            return false;   // already at Mass this weekend
        }

        $church = self::parishFor($user, $prefs);
        $next = $church?->nextMass();

        $title = __('giya.parish.remind_title');
        $body = match (true) {
            $church && $next => __('giya.parish.remind_body', ['church' => $church->name, 'when' => $next['at']->timezone(config('app.timezone'))->translatedFormat('l g:i A')]),
            (bool) $church   => __('giya.parish.remind_parish', ['church' => $church->name]),
            default          => __('giya.parish.remind_any'),
        };
        $url = $church ? route('churches.show', $church) : route('map');

        $made = Notification::insertOrIgnore([[
            'user_id'    => $user->id,
            'type'       => 'schedule',
            'title'      => $title,
            'message'    => $body,
            'url'        => $url,
            'dedupe_key' => 'mass-reminder:'.$weekend,
            'is_read'    => false,
            'created_at' => now(),
        ]]);

        if ($made) {
            WebPush::toUsers([$user->id], ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => 'mass-'.$weekend]);
        }

        return (bool) $made;
    }

    /** My Parish, else the church they visit most. */
    public static function parishFor(User $user, ?DevoteePreference $prefs = null): ?\App\Models\Church
    {
        $prefs ??= DevoteePreference::where('user_id', $user->id)->first();
        if ($prefs?->home_church_id && $prefs->homeChurch) {
            return $prefs->homeChurch->load('schedules');
        }

        $id = VisitHistory::where('user_id', $user->id)->selectRaw('church_id, COUNT(*) as n')
            ->groupBy('church_id')->orderByDesc('n')->value('church_id');

        return $id ? \App\Models\Church::with('schedules')->find($id) : null;
    }
}
