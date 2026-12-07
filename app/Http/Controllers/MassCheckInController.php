<?php

namespace App\Http\Controllers;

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
 * Sunday Mass check-in: one stamp a weekend on the 7-stamp card.
 *
 * On a Saturday or Sunday, at a church (the phone's location, or a check-in
 * there today), during one of its Mass times (or any time at a church whose
 * times are not entered yet), with a photo as proof. The stamp lands at
 * once; an admin can remove a fake one (Admin > Passport > Mass photos).
 */
class MassCheckInController extends Controller
{
    public function show(Request $request): View
    {
        $user = Auth::user();
        // From a church's Schedule tab: that church.
        $church = $request->integer('church') ? \App\Models\Church::active()->find($request->integer('church')) : null;

        return view('passport.mass', [
            'isWeekend' => MassTime::isWeekend(now()->timezone(config('app.timezone'))),
            'already'   => StampLedger::massThisWeekend($user->id),
            'church'    => $church,
            'here'      => $church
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

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lat'   => ['nullable', 'numeric', 'between:-90,90'],
            'lng'   => ['nullable', 'numeric', 'between:-180,180'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
            'church_id' => ['nullable', 'integer'],
        ]);

        $user = Auth::user();
        $now = now()->timezone(config('app.timezone'));

        if (! MassTime::isWeekend($now)) {
            return back()->withErrors(['mass' => __('giya.mass.not_weekend')]);
        }
        if (StampLedger::massThisWeekend($user->id)) {
            return back()->withErrors(['mass' => __('giya.mass.already')]);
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
        if (! MassTime::countsAsSundayMass($church->id, now())) {
            return back()->withErrors(['mass' => __('giya.mass.not_mass_time', ['church' => $church->name])]);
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

        // Which Mass it was, for the admin's list.
        $mass = collect(MassTime::upcoming($church->loadMissing('schedules'), 1))->first(fn ($m) => MassTime::isOpen($m));
        StampLedger::addMass($user, $church, $visit->id, $photo, $mass['schedule']->id ?? null);
        StampLedger::sync($user);

        return redirect()->route('profile')->with('success', __('giya.mass.stamped', ['church' => $church->name]));
    }
}
