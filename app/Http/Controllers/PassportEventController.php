<?php

namespace App\Http\Controllers;

use App\Models\PassportEvent;
use App\Models\PassportEventTask;
use App\Support\PassportBook;
use App\Support\PassportEvents;
use App\Support\PhotoShrink;
use App\Support\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * A passport event for pilgrims (App\Support\PassportEvents): its tasks,
 * each done at a church, and the event stamp when they are all done.
 */
class PassportEventController extends Controller
{
    public function show(PassportEvent $event): View
    {
        abort_unless($event->is_active, 404);
        $event->load('church', 'tasks');
        $p = PassportEvents::progress(Auth::user(), $event);

        // The stamp is shown here, so the "You earned this stamp" window need not.
        if ($p['finished'] && $p['finished']->isApproved() && ! $p['finished']->seen_at) {
            $p['finished']->update(['seen_at' => now()]);
        }

        return view('passport.event', $p + ['justDone' => (bool) session('event_done')]);
    }

    public function task(PassportEvent $event, PassportEventTask $task): View
    {
        abort_unless($event->is_active && $task->event_id === $event->id, 404);
        $user = Auth::user();

        return view('passport.event-task', [
            'event'     => $event->load('church'),
            'task'      => $task,
            'done'      => PassportEvents::progress($user, $event)['tasks']->first(fn ($t) => $t['task']->id === $task->id)['done'] ?? null,
            'running'   => $event->isRunning(),
            'checkedIn' => $event->church
                ? PassportBook::isThere($user, $event->church, null, null)
                : (bool) PassportBook::churchHere($user, null, null),
        ]);
    }

    public function collect(Request $request, PassportEvent $event, PassportEventTask $task): RedirectResponse
    {
        abort_unless($event->is_active && $task->event_id === $event->id, 404);

        if (! $event->isRunning()) {
            return back()->withErrors(['place' => __('giya.events.not_running')]);
        }

        $data = $request->validate([
            'lat'   => ['nullable', 'numeric', 'between:-90,90'],
            'lng'   => ['nullable', 'numeric', 'between:-180,180'],
            'photo' => [$task->needs_photo ? 'required' : 'prohibited', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ]);

        $user = Auth::user();
        $lat = isset($data['lat']) ? (float) $data['lat'] : null;
        $lng = isset($data['lng']) ? (float) $data['lng'] : null;

        $church = $event->church
            ? (PassportBook::isThere($user, $event->church, $lat, $lng) ? $event->church : null)
            : PassportBook::churchHere($user, $lat, $lng);

        if (! $church) {
            return back()->withErrors(['place' => $event->church
                ? __('giya.book.not_there', ['church' => $event->church->name])
                : __('giya.events.not_at_church')]);
        }

        $photo = null;
        if ($task->needs_photo) {
            try {
                $photo = $this->savePhoto(PhotoShrink::forUpload($request->file('photo')), $event);
            } catch (\RuntimeException $e) {
                report($e);

                return back()->withErrors(['photo' => __('giya.quest.photo_failed')]);
            }
        }

        $done = PassportEvents::collect($user, $task, $church, $photo);

        return redirect()->route('passport.event', $event)
            ->with('event_done', (bool) $done && $done->isApproved())
            ->with('success', ! $done ? __('giya.book.badge_toast', ['badge' => $task->title])
                : ($done->isApproved() ? __('giya.events.done_toast') : __('giya.events.sent_review')));
    }

    private function savePhoto($file, PassportEvent $event): string
    {
        Uploads::ensureStorable();
        $base = 'event-'.$event->id.'-'.Auth::id();

        if (Uploads::cloud()) {
            return Uploads::put($file, 'visits/'.Uploads::freshName($base, $file));
        }

        $dir = public_path('images/visits');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $name = Uploads::freshName($base, $file);
        $file->move($dir, $name);

        return '/images/visits/'.$name;
    }
}
