<?php

namespace App\Http\Controllers;

use App\Models\MassCheckIn;
use App\Models\VisitHistory;
use App\Support\MassTime;
use App\Support\PassportBook;
use App\Support\PhotoShrink;
use App\Support\StampLedger;
use App\Support\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Mass check-in, in two steps, one stamp a day on the 7-stamp card:
 *
 *   1. Check in at the church with a photo, from 10 minutes before a Mass
 *      starts until 15 minutes after (MassTime::checkInNow). A church whose
 *      Mass times are not entered yet: any time, collected an hour later.
 *   2. Collect the stamp at the church once the Mass has ended, for an hour
 *      (MassTime::COLLECT_FOR). The bell, and the phone (giya:mass-reminders),
 *      say when.
 *
 * With "be at the church" off (Admin > Faith Quests, for a demo) neither
 * the place nor the times are checked: check in and collect at once.
 * An admin can remove a fake stamp (Admin > Faith Quests > Mass photos).
 */
class MassCheckInController extends Controller
{
    public function show(Request $request): View
    {
        $user = Auth::user();
        // From a church's Schedule tab: that church.
        $church = $request->integer('church') ? \App\Models\Church::active()->find($request->integer('church')) : null;
        $open = MassCheckIn::open($user->id);

        return view('passport.mass', [
            'already' => StampLedger::massToday($user->id),
            'open'    => $open,
            'state'   => $open?->state(),
            'church'  => $open?->church ?? $church,
            'next'    => $church && ! $open ? collect(MassTime::upcoming($church->loadMissing('schedules'), 2))
                ->first(fn ($m) => $m['starts']->copy()->addMinutes(MassTime::CHECKIN_LATE)->gte(now())) : null,
            'here'    => $church
                ? (PassportBook::isThere($user, $church, null, null) ? $church : null)
                : PassportBook::churchHere($user, null, null),
        ]);
    }

    /** "Remind me" on a Mass: an hour before, weekly for a weekly Mass. */
    public function remind(Request $request, \App\Models\Schedule $schedule): \Illuminate\Http\JsonResponse
    {
        abort_unless(strcasecmp((string) $schedule->event_type, 'Mass') === 0, 404);
        $data = $request->validate(['weekday' => ['nullable', 'integer', 'between:0,6']]);

        $on = \App\Support\MassReminders::toggle(Auth::user(), $schedule,
            $schedule->weekdays() ? (int) ($data['weekday'] ?? 0) : null);

        return response()->json(['on' => $on, 'message' => $on ? __('giya.massrem.on') : __('giya.massrem.off')]);
    }

    /** Step 1: check in at the start of Mass, with a photo. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lat'   => ['nullable', 'numeric', 'between:-90,90'],
            'lng'   => ['nullable', 'numeric', 'between:-180,180'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'church_id' => ['nullable', 'integer'],
        ]);

        $user = Auth::user();

        if (StampLedger::massToday($user->id)) {
            return back()->withErrors(['mass' => __('giya.mass.already')]);
        }
        if (MassCheckIn::open($user->id)) {
            return redirect()->route('mass.show');
        }

        $lat = isset($data['lat']) ? (float) $data['lat'] : null;
        $lng = isset($data['lng']) ? (float) $data['lng'] : null;
        $chosen = ! empty($data['church_id']) ? \App\Models\Church::active()->find($data['church_id']) : null;

        // The church from the Schedule tab, if the pilgrim is there; else the one they are at.
        $church = $chosen
            ? (PassportBook::isThere($user, $chosen, $lat, $lng) ? $chosen : null)
            : PassportBook::churchHere($user, $lat, $lng);

        if (! $church) {
            return back()->withErrors(['mass' => $chosen
                ? __('giya.book.not_there', ['church' => $chosen->name])
                : __('giya.mass.not_at_church')]);
        }

        $trusted = ! \App\Support\Presence::required();   // a demo: no times either
        $at = $this->takenAt($request);                     // sent later from a slow church signal: when it was done
        $mass = $trusted
            ? ['schedule' => null, 'starts' => $at, 'ends' => $at]
            : MassTime::checkInNow($church->loadMissing('schedules'), $at);
        if (! $mass) {
            return back()->withErrors(['mass' => __('giya.mass.not_checkin_time', [
                'church' => $church->name, 'before' => MassTime::CHECKIN_EARLY, 'after' => MassTime::CHECKIN_LATE,
            ])]);
        }

        try {
            Uploads::ensureStorable();
            $file = PhotoShrink::forUpload($request->file('photo'));
            $name = Uploads::freshName('mass-'.$user->id, $file);
            if (Uploads::cloud()) {
                $photo = Uploads::put($file, 'visits/'.$name);
            } else {
                $dir = public_path('images/visits');
                if (! is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $file->move($dir, $name);
                $photo = '/images/visits/'.$name;
            }
        } catch (\RuntimeException $e) {
            report($e);

            return back()->withErrors(['photo' => __('giya.quest.photo_failed')]);
        }

        // The Mass is a visit to the church too.
        $visit = VisitHistory::where('user_id', $user->id)->where('church_id', $church->id)
            ->where('visited_at', '>=', now()->startOfDay())->first()
            ?? VisitHistory::create([
                'user_id' => $user->id, 'church_id' => $church->id, 'visited_at' => now(),
                'completion_status' => 'Completed', 'notes' => 'Checked in at Mass.',
                'created_at' => now(), 'updated_at' => now(),
            ]);

        $checkIn = MassCheckIn::create([
            'user_id' => $user->id, 'church_id' => $church->id, 'schedule_id' => $mass['schedule']?->id,
            'visit_history_id' => $visit->id, 'photo_url' => $photo,
            'starts_at' => $mass['starts'], 'ends_at' => $mass['ends'], 'checked_in_at' => $at,
        ]);

        if ($checkIn->state() === 'waiting') {
            \App\Models\Notification::notify($user->id, __('giya.mass.wait_note_title'), [
                'type' => 'system', 'url' => route('mass.show'), 'dedupe_key' => 'mass-in:'.$checkIn->id,
                'message' => __('giya.mass.wait_note', ['church' => $church->name, 'time' => $checkIn->ends_at->timezone(config('app.timezone'))->format('g:i A')]),
            ]);
        }

        return redirect()->route('mass.show')->with('success', __('giya.mass.checked_in', ['church' => $church->name]));
    }

    /** Step 2: after Mass, at the church, collect the stamp. */
    public function collect(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'acc' => ['nullable', 'numeric', 'min:0'],
        ]);
        $user = Auth::user();
        $at = $this->takenAt($request);
        $checkIn = MassCheckIn::open($user->id)
            // Collected at the church on time, but sent later on slow signal.
            ?? MassCheckIn::where('user_id', $user->id)->whereNull('collected_at')->where('checked_in_at', '>=', now()->startOfDay())
                ->latest('checked_in_at')->get()->first(fn ($c) => $c->state($at) === 'collect');

        if (! $checkIn) {
            return redirect()->route('mass.show')->withErrors(['mass' => __('giya.mass.nothing_to_collect')]);
        }
        if ($checkIn->state($at) === 'waiting') {
            return back()->withErrors(['mass' => __('giya.mass.not_over', ['time' => $checkIn->ends_at->timezone(config('app.timezone'))->format('g:i A')])]);
        }
        if (! PassportBook::isThere($user, $checkIn->church, isset($data['lat']) ? (float) $data['lat'] : null,
                isset($data['lng']) ? (float) $data['lng'] : null, isset($data['acc']) ? (float) $data['acc'] : null)) {
            return back()->withErrors(['mass' => __('giya.mass.collect_there', ['church' => $checkIn->church->name])]);
        }

        $stamp = StampLedger::addMass($user, $checkIn->church, (int) $checkIn->visit_history_id, $checkIn->photo_url, $checkIn->schedule_id);
        $checkIn->update(['collected_at' => now(), 'card_stamp_id' => $stamp->id]);
        StampLedger::sync($user);

        // Simbang Gabi and other novenas of Masses: tonight's lantern, or the novena finished.
        $message = __('giya.mass.stamped', ['church' => $checkIn->church->name]);
        foreach (\App\Support\PassportEvents::massCollected($user) as $p) {
            if (! empty($p['just_done'])) {
                $message .= ' '.__('giya.novena.finished_now', ['event' => $p['event']->title]);
            } elseif (! $p['finished'] && $p['novena']['lit']->has(now()->toDateString())) {
                $message .= ' '.__('giya.novena.night_of', ['night' => $p['got'], 'need' => $p['need'], 'event' => $p['event']->title]);
            }
        }

        return redirect()->route('profile')->with('success', $message);
    }

    /**
     * When the pilgrim pressed the button. A form kept on the phone through a
     * slow church signal (giya-upload.js) arrives later with taken_at; it
     * counts for up to two hours back, never in the future.
     */
    private function takenAt(Request $request): \Illuminate\Support\Carbon
    {
        $now = now();
        try {
            $at = $request->filled('taken_at') ? \Illuminate\Support\Carbon::parse((string) $request->input('taken_at')) : null;
        } catch (\Throwable) {
            $at = null;
        }

        return $at && $at->lte($now) && $at->gte($now->copy()->subHours(2)) ? $at->timezone(config('app.timezone')) : $now;
    }
}
