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
 * has one, a note in the bell and the "You earned this stamp" window, all at
 * once. An event with a photo task then waits in the administrator's "To
 * check": Looks fine, a different number of stamps, or none (with a note
 * the pilgrim sees; redoing a task gives them back). Events finished when
 * photos had to be approved first may still be Pending.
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
        if ($event->isNovena()) {
            $n = self::nights($user, $event);

            return [
                'event'    => $event,
                'tasks'    => collect(),
                'novena'   => $n,
                'got'      => $n['got'],
                'need'     => $n['need'],
                'finished' => PassportEventCompletion::where('user_id', $user->id)->where('event_id', $event->id)->first(),
            ];
        }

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
     * A novena of Masses (Simbang Gabi): the nights the pilgrim heard Mass
     * within the event's dates, one kept Mass stamp a night, at the event's
     * church if it has one. Every night in a row: the nights of the latest
     * unbroken run (a missed night starts it again, while there are still
     * enough nights left). Otherwise any nights count.
     *
     * Returns got, need, the lit nights (date => stamp), done, broken (a run
     * was cut and started over) and out (too few nights left to finish).
     */
    public static function nights(User $user, PassportEvent $event): array
    {
        $need = $event->nightsNeeded();
        $from = $event->starts_on->copy()->startOfDay();
        $to = $event->ends_on->copy()->endOfDay();

        $all = \App\Models\CardStamp::kept()->with('church:id,name')
            ->where('user_id', $user->id)->where('source', 'mass')
            ->whereBetween('earned_at', [$from, $to])
            ->when($event->church_id, fn ($q) => $q->where('church_id', $event->church_id))
            ->orderBy('earned_at')->get()
            ->groupBy(fn ($st) => $st->earned_at->toDateString())->map->first();

        $today = today();
        $broken = false;

        if (! $event->every_night) {
            $lit = $all->take($need);
            $left = max(0, $today->diffInDays($event->ends_on, false) + 1) - ($all->has($today->toDateString()) ? 1 : 0);
            $got = $lit->count();

            return ['got' => $got, 'need' => $need, 'lit' => $lit, 'done' => $got >= $need, 'broken' => false,
                'out' => $got < $need && ($got + max(0, $left)) < $need];
        }

        // The first unbroken run long enough finishes it; otherwise the latest run.
        $runs = [];
        $run = collect();
        $prev = null;
        foreach ($all as $date => $st) {
            if ($prev && \Illuminate\Support\Carbon::parse($prev)->addDay()->toDateString() !== $date) {
                $runs[] = $run;
                $run = collect();
            }
            $run->put($date, $st);
            $prev = $date;
        }
        if ($run->isNotEmpty()) {
            $runs[] = $run;
        }

        $full = collect($runs)->first(fn ($r) => $r->count() >= $need);
        if ($full) {
            return ['got' => $need, 'need' => $need, 'lit' => $full->take($need), 'done' => true, 'broken' => false, 'out' => false];
        }

        $last = end($runs) ?: collect();
        // The run is still alive if its last night is today or last night.
        $alive = $last->isNotEmpty() && \Illuminate\Support\Carbon::parse($last->keys()->last())->gte($today->copy()->subDay());
        $lit = $alive ? $last : collect();
        $broken = count($runs) > 1 || ($last->isNotEmpty() && ! $alive);

        // Nights still ahead, tonight included unless already heard.
        $ahead = max(0, $today->diffInDays($event->ends_on, false) + 1) - ($lit->has($today->toDateString()) ? 1 : 0);
        $got = $lit->count();

        return ['got' => $got, 'need' => $need, 'lit' => $lit, 'done' => false, 'broken' => $broken,
            'out' => ($got + max(0, $ahead)) < $need];
    }

    /**
     * After a Mass stamp: finish any running novena it completes. Returns
     * the running novenas with the pilgrim's progress, for the message.
     */
    public static function massCollected(User $user)
    {
        if (! self::ready()) {
            return collect();
        }

        return PassportEvent::running()->where('kind', 'novena')->get()->map(function (PassportEvent $event) use ($user) {
            $p = self::progress($user, $event);
            if ($p['novena']['done'] && ! $p['finished']) {
                $done = PassportEventCompletion::firstOrCreate(
                    ['user_id' => $user->id, 'event_id' => $event->id],
                    ['completed_at' => now(), 'status' => 'Approved', 'reviewed_at' => now()]
                );
                if ($done->wasRecentlyCreated) {
                    self::award($user, $event);
                    $p['finished'] = $done;
                    $p['just_done'] = true;
                }
            }

            return $p;
        });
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

        // Stamps removed before: redoing a task gives them back; the
        // administrator sees it again in "To check".
        if ($p['finished']) {
            if ($p['finished']->status === 'Rejected') {
                $p['finished']->update(['status' => 'Approved', 'completed_at' => now(), 'reviewed_at' => null, 'review_note' => null, 'seen_at' => null]);
                StampLedger::setEvent($user, $event->id, (int) ($event->stamps ?? 1));
            }

            return null;
        }

        // Stamps at once. An event with a photo task waits in the
        // administrator's "To check" (reviewed_at empty), who can then
        // change or remove its stamps.
        $done = PassportEventCompletion::firstOrCreate(
            ['user_id' => $user->id, 'event_id' => $event->id],
            ['completed_at' => now(), 'status' => 'Approved', 'reviewed_at' => $event->needsReview() ? null : now()]
        );

        if (! $done->wasRecentlyCreated) {
            return null;
        }

        self::award($user, $event);

        return $done;
    }

    /** Finished events whose photos an administrator has not looked at yet. */
    public static function toCheck()
    {
        return PassportEventCompletion::whereHas('event')   // not a removed event
            ->where(fn ($q) => $q->where('status', 'Pending')
            ->orWhere(fn ($q) => $q->where('status', 'Approved')->whereNull('reviewed_at')
                ->whereHas('event.tasks', fn ($t) => $t->where('needs_photo', true))));
    }

    /** The administrator looked at the photos: nothing to change. */
    public static function looksFine(PassportEventCompletion $done, ?int $adminId = null): void
    {
        $done->status === 'Pending'
            ? self::approve($done, $adminId)
            : $done->update(['reviewed_at' => now(), 'reviewed_by' => $adminId]);
    }

    /**
     * The administrator sets how many stamps this pilgrim keeps for the event
     * (0 removes them all, with the reason the pilgrim sees).
     */
    public static function setStamps(PassportEventCompletion $done, int $count, ?string $note = null, ?int $adminId = null): void
    {
        $count = max(0, min(7, $count));
        $event = $done->event;
        $user = $done->user;

        if ($done->status === 'Pending' && $count > 0) {
            // Finished before stamps came at once: approve it with this many.
            $done->update(['status' => 'Approved', 'seen_at' => null]);
            self::award($user, $event->loadMissing('tasks'));
        }

        StampLedger::setEvent($user, $event->id, $count, $note, $adminId);
        $done->update([
            'status'      => $count === 0 ? 'Rejected' : 'Approved',
            'reviewed_at' => now(), 'reviewed_by' => $adminId,
            'review_note' => $count === 0 ? $note : null,
        ]);

        $title = $count === 0
            ? __('giya.events.rejected_title', ['event' => $event->title])
            : trans_choice('giya.events.changed_title', $count, ['event' => $event->title, 'count' => $count]);
        $body = $note ?: __('giya.events.changed_body');
        Notification::notify($done->user_id, $title, ['type' => 'system', 'message' => $body, 'url' => route('passport.event', $event)]);
        WebPush::toUsers([$done->user_id], ['title' => $title, 'body' => $body, 'url' => route('passport.event', $event), 'tag' => 'event-'.$event->id]);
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
