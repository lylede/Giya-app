<?php

namespace App\Support;

use App\Models\DevoteePreference;
use App\Models\Itinerary;
use App\Models\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * Push reminders for a trip planned for a later date.
 *
 * An itinerary stores a date, not a time, so the reminders go out at fixed
 * hours in Cebu time:
 *
 *   eve   - 6 PM the day before
 *   dawn  - 5 AM on the day (about an hour before the day starts)
 *   day   - 6 AM on the day: time to tap Start Pilgrimage
 *
 * A reminder never starts the trip; the devotee taps Start Pilgrimage.
 * Each one has a dedupe key (and the notifications table a unique index on
 * user + key), so it is sent once even if the scheduler runs twice or two
 * copies of the app are running. A missed run is made up the same day: the
 * evening note still goes out at 9 PM, the 6 AM note at noon. The 5 AM note
 * is only for 5:00-5:59, since "starts in an hour" is wrong after that.
 */
final class TripReminders
{
    public const TZ = 'Asia/Manila';

    private const LOCALES = ['English' => 'en', 'Cebuano' => 'ceb', 'Filipino' => 'fil'];

    /** @return int how many reminders were sent */
    public static function deliverDue(?Carbon $now = null): int
    {
        $now = ($now ?? now())->copy()->timezone(self::TZ);
        $today = $now->toDateString();
        $tomorrow = $now->copy()->addDay()->toDateString();

        $slots = [];
        if ($now->hour >= 18) {
            $slots[$tomorrow][] = 'eve';
        }
        if ($now->hour === 5) {
            $slots[$today][] = 'dawn';
        }
        if ($now->hour >= 6) {
            $slots[$today][] = 'day';
        }

        if ($slots === []) {
            return 0;
        }

        $sent = 0;

        Itinerary::query()
            ->where('status', 'Upcoming')
            // whereDate: a date can be stored as "2026-12-17 00:00:00", which a plain
            // match on "2026-12-17" misses (same lesson as Reminders).
            ->where(function ($q) use ($slots) {
                foreach (array_keys($slots) as $day) {
                    $q->orWhereDate('schedule_date', $day);
                }
            })
            ->get()
            ->each(function (Itinerary $trip) use ($slots, &$sent) {
                $prefs = DevoteePreference::where('user_id', $trip->user_id)->first();

                if ($prefs && ! $prefs->notify_itinerary) {
                    return;
                }

                $date = $trip->schedule_date->toDateString();

                foreach ($slots[$date] ?? [] as $slot) {
                    $sent += self::send($trip, $slot, $prefs);
                }
            });

        return $sent;
    }

    private static function send(Itinerary $trip, string $slot, ?DevoteePreference $prefs): int
    {
        $before = App::getLocale();
        App::setLocale(self::LOCALES[$prefs->language ?? 'English'] ?? 'en');

        try {
            $args = ['name' => $trip->name, 'date' => $trip->schedule_date->format('M j, Y')];
            $title = __("giya.trip_reminder.{$slot}_title", $args);
            $body = __("giya.trip_reminder.{$slot}_body", $args);
        } finally {
            App::setLocale($before);
        }

        $url = route('plan.show', $trip, false);

        $added = Notification::insertOrIgnore([[
            'user_id'    => $trip->user_id,
            'type'       => 'itinerary',
            'title'      => $title,
            'message'    => $body,
            'url'        => $url,
            'dedupe_key' => "trip:{$trip->id}:{$trip->schedule_date->toDateString()}:{$slot}",
            'is_read'    => false,
            'created_at' => now(),
        ]]);

        // Only the copy that won the insert sends the push.
        if ($added) {
            WebPush::toUsers([$trip->user_id], [
                'title' => $title, 'body' => $body, 'url' => $url, 'tag' => "trip-{$trip->id}-{$slot}",
            ]);
        }

        return (int) $added;
    }
}
