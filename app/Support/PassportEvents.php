<?php

namespace App\Support;

use App\Models\Church;
use App\Models\Notification;
use App\Models\PassportBadge;
use App\Models\PassportEvent;
use App\Models\PassportEventCompletion;
use App\Models\PassportEventTask;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/**
 * Passport events, set by admins: a photo scavenger hunt, a selfie with the
 * priest. Each has tasks done at a church (its own, or any church), within
 * its dates. Finishing every task gives the event's stamps, its reward if it
 * has one, a note in the bell and the "You earned this stamp" window. An
 * event with a photo task waits for an administrator first (Pending): the
 * stamps come when it is approved (approve()); a rejected one carries a note
 * and is sent again by redoing a task (Rejected, then Pending).
 *
 * Task progress is kept with the passport badges, as e<task id>, at the
 * church where it was done.
 */
class PassportEvents
{
    public static function ready(): bool
    {
        static $ready = null;

        return $ready ??= Schema::hasTable('passport_events');
    }

    /** Events running today, with each one's progress for the pilgrim. */
    public static function running(User $user)
    {
        if (! self::ready()) {
            return collect();
        }

        return PassportEvent::running()->with('church', 'tasks')->orderBy('ends_on')->get()
            ->map(fn (PassportEvent $e) => self::progress($user, $e));
    }

    /** Events the pilgrim finished, newest first. */
    public static function finished(User $user)
    {
        if (! self::ready()) {
            return collect();
        }

        return PassportEventCompletion::with('event')->approved()->where('user_id', $user->id)
            ->latest('completed_at')->get()->filter(fn ($c) => $c->event);
    }

    public static function progress(User $user, PassportEvent $event): array
    {
        $done = PassportBadge::where('user_id', $user->id)
            ->whereIn('badge', $event->tasks->map->key())
            ->get()->groupBy('badge')->map->first();

        return [
            'event'    => $event,
            'tasks'    => $event->tasks->map(fn (PassportEventTask $t) => ['task' => $t, 'done' => $done->get($t->key())]),
            'got'      => $done->count(),
            'need'     => $event->tasks->count(),
            'finished' => PassportEventCompletion::where('user_id', $user->id)->where('event_id', $event->id)->first(),
        ];
    }

    /**
     * Do one task at a church. Returns the completion when this finished
     * the event just now.
     */
    public static function collect(User $user, PassportEventTask $task, Church $church, ?string $photo): ?PassportEventCompletion
    {
        PassportBadge::updateOrCreate(
            ['user_id' => $user->id, 'church_id' => $church->id, 'badge' => $task->key()],
            ['photo_url' => $photo, 'completed_at' => now()]
        );

        $event = $task->event()->with('tasks')->first();
        $p = self::progress($user, $event);

        if ($p['got'] < $p['need']) {
            return null;
        }

        // Rejected before: redoing a task sends it to the administrator again.
        if ($p['finished']) {
            if ($p['finished']->status === 'Rejected') {
                $p['finished']->update(['status' => 'Pending', 'completed_at' => now(), 'reviewed_at' => null, 'review_note' => null]);
            }

            return null;
        }

        $done = PassportEventCompletion::firstOrCreate(
            ['user_id' => $user->id, 'event_id' => $event->id],
            ['completed_at' => now(), 'status' => $event->needsReview() ? 'Pending' : 'Approved']
        );

        if (! $done->wasRecentlyCreated) {
            return null;
        }

        if ($done->status === 'Pending') {
            // Not "earned" yet: no stamp window until it is approved.
            $done->update(['seen_at' => now()]);

            return $done;
        }

        self::award($user, $event);

        return $done;
    }

    /** An administrator approves a finished event: its stamps and reward now. */
    public static function approve(PassportEventCompletion $done, ?int $adminId = null): void
    {
        if ($done->status === 'Approved') {
            return;
        }

        $done->update(['status' => 'Approved', 'reviewed_at' => now(), 'reviewed_by' => $adminId, 'review_note' => null, 'seen_at' => null]);
        self::award($done->user, $done->event()->with('tasks')->first());
    }

    /** An administrator turns a finished event down, with a note for the pilgrim. */
    public static function reject(PassportEventCompletion $done, string $note, ?int $adminId = null): void
    {
        $done->update(['status' => 'Rejected', 'reviewed_at' => now(), 'reviewed_by' => $adminId, 'review_note' => $note]);

        $event = $done->event;
        $title = __('giya.events.rejected_title', ['event' => $event->title]);
        Notification::notify($done->user_id, $title, ['type' => 'system', 'message' => $note, 'url' => route('passport.event', $event)]);
        WebPush::toUsers([$done->user_id], ['title' => $title, 'body' => $note, 'url' => route('passport.event', $event), 'tag' => 'event-'.$event->id]);
    }

    /** The stamps, the reward and the notes for a finished, approved event. */
    private static function award(User $user, PassportEvent $event): void
    {
        if ($event->reward_type) {
            StampCard::give($user, $event->reward_type, $event->rewardValue(), ['event_id' => $event->id]);
        }

        // As many stamps on the 7-stamp card as the administrator set for this event.
        StampLedger::addEvent($user, $event->id);
        StampCard::grant($user);

        $title = __('giya.events.note_title', ['event' => $event->title]);
        $body = $event->rewardLabel()
            ? __('giya.events.note_reward', ['reward' => $event->rewardLabel()])
            : __('giya.events.note_body');

        Notification::notify($user->id, $title, ['type' => 'system', 'message' => $body, 'url' => route('passport.event', $event)]);
        WebPush::toUsers([$user->id], ['title' => $title, 'body' => $body, 'url' => route('passport.event', $event), 'tag' => 'event-'.$event->id]);
    }

    /** Tell every pilgrim a new event has started (Admin, when they ask). */
    public static function announce(PassportEvent $event): int
    {
        $ids = User::where('role', '!=', 'admin')->where('status', 'Active')->pluck('id');
        $rows = $ids->map(fn ($id) => [
            'user_id'    => $id,
            'type'       => 'system',
            'title'      => __('giya.events.new_title', ['event' => $event->title]),
            'message'    => __('giya.events.new_body', ['date' => $event->ends_on->translatedFormat('M j')]),
            'url'        => route('passport.event', $event),
            'dedupe_key' => 'passport-event:'.$event->id,
            'is_read'    => false,
            'created_at' => now(),
        ])->all();

        foreach (array_chunk($rows, 500) as $chunk) {
            Notification::insertOrIgnore($chunk);
        }

        return count($rows);
    }
}
