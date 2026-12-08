<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\Church;
use App\Models\ChurchFollow;
use App\Models\DevoteePreference;
use App\Models\Favorite;
use App\Models\Feedback;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\Transaction;
use App\Models\User;

/**
 * Turning things that happen into notifications.
 *
 * Until this existed the bell had no producer at all: Notification::notify()
 * was called from exactly one place in the codebase, the seeder, so every
 * notification a devotee had ever seen was demo data. An admin could add a
 * feast day and nobody was told, because nothing connected the two.
 *
 * Called explicitly from the controllers rather than hung off model events.
 * A Schedule is created by the seeder and by the CSV import as well as by the
 * admin form, and an observer cannot tell those apart - importing a hundred
 * schedules would have posted a hundred notifications to every devotee who
 * had favourited the church. The controller knows it is a person pressing
 * Save; the model does not.
 */
class Notifier
{
    /**
     * Fields a devotee would act on. A typo fixed in the notes is not worth
     * telling anyone about; a date moved is.
     */
    private const WORTH_TELLING = [
        'event_name', 'event_type', 'schedule_date',
        'start_time', 'end_time', 'is_whole_day', 'location', 'recurrence', 'status',
    ];

    /**
     * Inserted in batches rather than one row at a time. A church with eight
     * hundred favourites is eight hundred INSERTs otherwise, inside the
     * request that is trying to save the form.
     */
    private const CHUNK = 500;

    /**
     * A schedule was added or changed by an admin.
     *
     * @param  array<string, mixed>  $changed  Schedule::getChanges() on an
     *         edit; an empty array when the row is new.
     * @return int  how many devotees were told
     */
    public static function schedulePosted(Schedule $schedule, array $changed = []): int
    {
        // A draft is not an announcement. It is a half-written one.
        if ($schedule->status !== 'Published') {
            return 0;
        }

        // Nobody wants to hear about a feast day that has already passed -
        // which happens whenever an admin corrects last year's entry.
        if ($schedule->schedule_date && $schedule->schedule_date->isBefore(today())) {
            return 0;
        }

        $isNew = $changed === [];

        if (! $isNew && ! array_intersect(array_keys($changed), self::WORTH_TELLING)) {
            return 0;
        }

        $church = $schedule->church ?: Church::find($schedule->church_id);

        if (! $church) {
            return 0;
        }

        $when = $schedule->day_label;
        $body = trim("{$schedule->event_type} at {$church->name}".($when ? " \u{b7} {$when}" : ''));

        /* Posted (or moved) within a week of the event: this notification IS
           the one-week reminder, so it carries the reminder's key and
           Reminders will not add a second one. Only for a new event or a
           moved date - an "Updated: new time" must still get through. */
        $dateMoved = array_key_exists('schedule_date', $changed);
        $key = ($isNew || $dateMoved) && Reminders::isDue($schedule) ? Reminders::key($schedule) : null;

        return self::fanOut(
            self::wantingThis(self::devoteesFollowing($church->id), $schedule->event_type),
            [
                'type'       => 'schedule',
                'title'      => $schedule->event_name,
                'message'    => $isNew ? $body : "Updated: {$body}",
                'url'        => route('churches.show', $church),
                'dedupe_key' => $key,
            ]
        );
    }

    /**
     * A comment on a church was published.
     *
     * Only on the way into Approved, and only when it was something else
     * before - re-saving an approved comment must not tell its author twice.
     */
    public static function feedbackApproved(Feedback $feedback, array $changed = []): bool
    {
        if ($feedback->status !== 'Approved' || ! array_key_exists('status', $changed)) {
            return false;
        }

        if (! $feedback->user_id) {
            return false;
        }

        $church = $feedback->church ?: Church::find($feedback->church_id);

        self::notifyOne($feedback->user_id, 'Your comment was published', [
            'type'    => 'feedback',
            'message' => $church
                ? "It is now visible on {$church->name}."
                : 'It is now visible to other devotees.',
            'url'     => $church ? route('churches.show', $church) : null,
        ]);

        return true;
    }

    /**
     * A subscription was paid for.
     *
     * Called from Transaction::settle(), which is the one place a
     * transaction's status is decided - both the Maya webhook and the return
     * from checkout go through it, so a devotee who pays and closes the tab
     * is told the same as one who waits for the redirect.
     *
     * Note what this cannot do: say anything about the subscription ENDING.
     * Premium is not stored, it is worked out on every read from a paid
     * transaction and its plan's duration - so at the moment it lapses, no
     * code runs anywhere. Nothing notices, because there is nothing to
     * notice it with. An expiry warning needs something that looks at the
     * clock, which means a scheduled command; this is the purchase only.
     */
    public static function subscriptionPaid(Transaction $transaction): bool
    {
        if ($transaction->status !== 'Paid') {
            return false;
        }

        $plan = $transaction->subscriptionPlan;
        $days = $plan?->duration_days ?? 0;

        $until = $transaction->processed_at
            ? $transaction->processed_at->copy()->addDays($days)
            : null;

        self::notifyOne($transaction->user_id, 'Premium is active', [
            'type'    => 'system',
            'message' => $until
                ? "{$transaction->plan}, until {$until->format('M j, Y')}."
                : $transaction->plan,
            'url'     => route('profile'),
        ]);

        return true;
    }

    /**
     * Who has said they care about this church.
     *
     * Favourites, reused. They are presented as saved places rather than as a
     * subscription, and the two are not quite the same thing - but a devotee
     * who saved a church is the closest the schema has to one who wants to
     * hear about it, and asking them to opt in separately would mean a list
     * nobody had joined yet.
     *
     * @return array<int>
     */
    private static function devoteesFollowing(int $churchId): array
    {
        // "Notify me" on the church page, with saved churches on by default.
        return ChurchFollow::followersOf($churchId);
    }

    /**
     * Drop devotees who switched this kind of event off in their profile
     * (Feast Day Alerts, Mass Schedule Reminders).
     *
     * @param  array<int>  $userIds
     * @return array<int>
     */
    private static function wantingThis(array $userIds, ?string $eventType): array
    {
        $column = match (strtolower((string) $eventType)) {
            'feast day' => 'notify_feast_day',
            'mass'      => 'notify_mass_schedule',
            default     => null,
        };

        if ($column === null || $userIds === []) {
            return $userIds;
        }

        $off = DevoteePreference::whereIn('user_id', $userIds)->where($column, false)->pluck('user_id')->all();

        return array_values(array_diff($userIds, $off));
    }

    /**
     * An admin posted an announcement: one notification in every active
     * account's bell. Suspended and inactive accounts are skipped.
     *
     * @return int  how many people were told
     */
    public static function announcement(Announcement $announcement): int
    {
        $everyone = User::where('status', 'Active')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return self::fanOut($everyone, [
            'type'       => 'system',
            'title'      => $announcement->title,
            'message'    => $announcement->message,
            'url'        => null,
            // One per person per announcement, even if the form is sent twice.
            'dedupe_key' => 'announcement:'.$announcement->id,
        ]);
    }

    /**
     * A new account: three notes waiting in the bell, so the first thing a
     * pilgrim finds there is where to start rather than "nothing yet".
     *
     * Written when the account is made. Safe to call twice: each note has a
     * key, so nobody gets a second copy.
     *
     * @return int  how many notes were written
     */
    public static function welcome(User $user): int
    {
        $first = $user->firstName();
        $now = now();

        // Newest first in the bell, so the welcome sits on top.
        $notes = [
            ['welcome', 'system', "Welcome to GIYA, {$first}!",
                'Find churches, shrines and basilicas across Cebu on the map. Tap here to start.', route('map')],
            ['welcome-ai', 'general', 'Ask Giya AI anything',
                'Mass times, church history, or a route for the day. Try "Plan a 5-hour church trip in South Cebu".', route('chatbot')],
            ['welcome-plan', 'itinerary', 'Plan your Visita Iglesia',
                'Pick seven churches and GIYA puts them in order. Follow a church to be told when its schedule changes.', route('plan.visita')],
        ];

        $rows = [];
        foreach ($notes as $i => [$key, $type, $title, $message, $url]) {
            $rows[] = [
                'user_id'    => $user->id,
                'type'       => $type,
                'title'      => $title,
                'message'    => $message,
                'url'        => $url,
                'is_read'    => false,
                'dedupe_key' => $key,
                'created_at' => $now->copy()->subSeconds($i),
            ];
        }

        return Notification::insertOrIgnore($rows);
    }

    /**
     * @param  array<int>  $userIds
     * @param  array<string, mixed>  $row
     */
    private static function fanOut(array $userIds, array $row): int
    {
        if ($userIds === []) {
            return 0;
        }

        $now = now();
        $row += ['dedupe_key' => null];

        // The phone's notification bar gets the same note, but not a second
        // time for someone the key says already has it.
        $toPhone = $row['dedupe_key'] === null ? $userIds : array_values(array_diff(
            $userIds,
            Notification::where('dedupe_key', $row['dedupe_key'])->whereIn('user_id', $userIds)
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all()
        ));

        foreach (array_chunk($userIds, self::CHUNK) as $chunk) {
            $rows = array_map(fn (int $id) => $row + [
                'user_id'    => $id,
                'is_read'    => false,
                'created_at' => $now,
            ], $chunk);

            // With a key, someone who already has it is skipped, not an error.
            $row['dedupe_key'] === null
                ? Notification::insert($rows)
                : Notification::insertOrIgnore($rows);
        }

        WebPush::toUsers($toPhone, [
            'title' => (string) $row['title'],
            'body'  => $row['message'] ?? null,
            'url'   => $row['url'] ?? null,
            'tag'   => $row['type'] ?? null,
        ]);

        return count($userIds);
    }

    /** One devotee's bell note, also sent to their phone. */
    /** A stamp card was filled and its reward given. */
    public static function stampReward(\App\Models\StampReward $reward): void
    {
        self::notifyOne($reward->user_id, __('giya.stamps.note_title', ['n' => $reward->card_number]), [
            'type'       => 'system',
            'message'    => __('giya.stamps.note_body', ['reward' => $reward->label()]),
            'url'        => $reward->type === 'certificate' ? route('rewards.certificate', $reward) : route('profile.stamps').'#myRewards',
            'dedupe_key' => 'stamp-card:'.$reward->user_id.':'.$reward->card_number,
        ]);
    }

    /**
     * Mass has ended for pilgrims who checked in: collect the stamp now,
     * at the church (MassCheckInController::collect). Once per check-in.
     */
    public static function massCollect(): int
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('mass_checkins')) {
            return 0;
        }
        $sent = 0;
        \App\Models\MassCheckIn::with('church')->whereNull('collected_at')->whereNull('reminded_at')
            ->where('ends_at', '<=', now())
            ->where('ends_at', '>=', now()->subMinutes(\App\Support\MassTime::COLLECT_FOR))
            ->each(function ($c) use (&$sent) {
                $until = $c->ends_at->copy()->addMinutes(\App\Support\MassTime::COLLECT_FOR)->timezone(config('app.timezone'));
                self::notifyOne($c->user_id, __('giya.mass.ready_push_title'), [
                    'type' => 'system', 'url' => route('mass.show'), 'dedupe_key' => 'mass-ready:'.$c->id,
                    'message' => __('giya.mass.ready_push', ['church' => $c->church?->name, 'time' => $until->format('g:i A')]),
                ]);
                $c->update(['reminded_at' => now()]);
                $sent++;
            });

        return $sent;
    }

    private static function notifyOne(int $userId, string $title, array $options): void
    {
        Notification::notify($userId, $title, $options);

        WebPush::toUsers([$userId], [
            'title' => $title,
            'body'  => $options['message'] ?? null,
            'url'   => $options['url'] ?? null,
            'tag'   => $options['type'] ?? null,
        ]);
    }
}
