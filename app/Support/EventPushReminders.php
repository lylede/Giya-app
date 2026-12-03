<?php

namespace App\Support;

use App\Models\DevoteePreference;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/**
 * Push reminders for upcoming fiestas and other dated events, to every
 * devotee who has notifications turned on for GIYA.
 *
 * Cebu time, once each:
 *   eve - 6 PM the day before
 *   day - 6 AM on the day
 * A missed run is made up the same day (the evening note until midnight,
 * the morning note until midnight of the event day).
 *
 * Events: dated one-offs and yearly festivals of type Feast Day, Novena,
 * Procession, Celebration and Other. Masses are not announced this way.
 * The profile switch for Feast day alerts is respected (Reminders::wants).
 *
 * Each reminder also lands in the bell. It has a dedupe key, and the push
 * only goes to people who did not already have that key, so it is never sent
 * twice even if the scheduler runs twice.
 */
final class EventPushReminders
{
    public const TZ = 'Asia/Manila';

    /** Event types that get a push. */
    public const TYPES = ['Feast Day', 'Novena', 'Procession', 'Celebration', 'Other'];

    private const LOCALES = ['English' => 'en', 'Cebuano' => 'ceb', 'Filipino' => 'fil'];

    /** @return int how many devotees were sent a reminder (all events together) */
    public static function deliverDue(?Carbon $now = null): int
    {
        $now = ($now ?? now())->copy()->timezone(self::TZ);

        $slots = [];
        if ($now->hour >= 18) {
            $slots[$now->copy()->addDay()->toDateString()][] = 'eve';
        }
        if ($now->hour >= 6) {
            $slots[$now->toDateString()][] = 'day';
        }

        if ($slots === []) {
            return 0;
        }

        $userIds = PushSubscription::query()->distinct()->pluck('user_id')->map(fn ($id) => (int) $id)->all();

        if ($userIds === []) {
            return 0;
        }

        Schedule::rollForwardDue();

        $events = Schedule::with('church')
            ->where('status', 'Published')
            ->whereIn('event_type', self::TYPES)
            ->where(fn ($q) => $q->where('is_recurring', false)->orWhereNull('is_recurring')
                ->orWhere('recurrence', 'like', 'Yearly%'))
            ->where(function ($q) use ($slots) {
                foreach (array_keys($slots) as $day) {
                    $q->orWhereDate('schedule_date', $day);
                }
            })
            ->get()
            // A church that is switched off is not announced; a town festival has none.
            ->filter(fn (Schedule $s) => ! $s->church || $s->church->is_active);

        if ($events->isEmpty()) {
            return 0;
        }

        $prefs = DevoteePreference::whereIn('user_id', $userIds)->get()->keyBy('user_id');
        $sent = 0;

        foreach ($events as $event) {
            foreach ($slots[$event->schedule_date->toDateString()] ?? [] as $slot) {
                $sent += self::announce($event, $slot, $userIds, $prefs);
            }
        }

        return $sent;
    }

    /** @param \Illuminate\Support\Collection<int, DevoteePreference> $prefs */
    private static function announce(Schedule $event, string $slot, array $userIds, $prefs): int
    {
        $key = "event:{$event->id}:{$event->schedule_date->toDateString()}:{$slot}";

        $wanting = array_values(array_filter($userIds, fn (int $id) => Reminders::wants($prefs->get($id), $event->event_type)));

        $has = Notification::where('dedupe_key', $key)->whereIn('user_id', $wanting)->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $targets = array_values(array_diff($wanting, $has));

        if ($targets === []) {
            return 0;
        }

        $url = $event->church ? route('churches.show', $event->church, false) : route('home', [], false);

        // One message per language, since devotees choose their own.
        $byLocale = [];
        foreach ($targets as $id) {
            $byLocale[self::LOCALES[$prefs->get($id)?->language ?? 'English'] ?? 'en'][] = $id;
        }

        $before = App::getLocale();

        try {
            foreach ($byLocale as $locale => $ids) {
                App::setLocale($locale);

                $args = [
                    'event' => $event->event_name,
                    'place' => $event->church?->name ?? $event->location ?: 'Cebu',
                    'date'  => $event->schedule_date->format('M j'),
                    'time'  => $event->start_time ? ' · '.Carbon::parse($event->start_time)->format('g:i A') : '',
                ];
                $title = __("giya.event_reminder.{$slot}_title", $args);
                $body = __("giya.event_reminder.{$slot}_body", $args);

                Notification::insertOrIgnore(array_map(fn (int $id) => [
                    'user_id' => $id, 'type' => 'schedule', 'title' => $title, 'message' => $body,
                    'url' => $url, 'dedupe_key' => $key, 'is_read' => false, 'created_at' => now(),
                ], $ids));

                WebPush::toUsers($ids, ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => "event-{$event->id}-{$slot}"]);
            }
        } finally {
            App::setLocale($before);
        }

        return count($targets);
    }
}
