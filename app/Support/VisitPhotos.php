<?php

namespace App\Support;

use App\Models\Notification;
use App\Models\PassportBadge;
use App\Models\QuestCompletion;

/**
 * Photos pilgrims take on their visits (the photo quest, photo tasks of
 * Faith Quest events, and the admin's photo quests). They show in My stamps,
 * on trip stories and their share pages.
 *
 * A pilgrim removes their own; an administrator removes one that should not
 * be shown, with a reason the pilgrim sees. The quest stays done: only the
 * photo goes, from every place it shows, and from storage.
 */
class VisitPhotos
{
    public static function remove(PassportBadge $photo, ?string $reason = null, ?int $adminId = null): void
    {
        $url = $photo->photo_url;
        if (! $url) {
            return;
        }

        $photo->update(['photo_url' => null]);
        // The same photo kept on the trip's quest record.
        QuestCompletion::where('user_id', $photo->user_id)->where('church_id', $photo->church_id)
            ->where('quest', $photo->badge)->where('photo_url', $url)->update(['photo_url' => null]);

        try {
            Uploads::delete($url);
        } catch (\Throwable $e) {
            report($e);
        }

        if ($adminId) {
            Notification::notify($photo->user_id, __('giya.photos.removed_title'), [
                'type'    => 'system',
                'message' => __('giya.photos.removed_body', ['church' => $photo->church?->name ?? 'GIYA', 'reason' => $reason ?: '-']),
                'url'     => route('profile.stamps').'#ppPhotos',
            ]);
        }
    }

    /** What a photo was for: "Take a photo", an event task, an admin quest. */
    public static function label(PassportBadge $photo): string
    {
        if (preg_match('/^e(\d+)$/', $photo->badge, $m)) {
            $task = \App\Models\PassportEventTask::with('event')->find((int) $m[1]);

            return $task ? ($task->event?->title.': '.$task->title) : __('giya.ledger.src_event');
        }

        return QuestSetup::name($photo->badge);
    }
}
