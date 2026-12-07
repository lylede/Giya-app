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
    public function show(): View
    {
        $user = Auth::user();

        return view('passport.mass', [
            'isWeekend' => MassTime::isWeekend(now()->timezone(config('app.timezone'))),
            'already'   => StampLedger::massThisWeekend($user->id),
            'here'      => PassportBook::churchHere($user, null, null),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lat'   => ['nullable', 'numeric', 'between:-90,90'],
            'lng'   => ['nullable', 'numeric', 'between:-180,180'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ]);

        $user = Auth::user();
        $now = now()->timezone(config('app.timezone'));

        if (! MassTime::isWeekend($now)) {
            return back()->withErrors(['mass' => __('giya.mass.not_weekend')]);
        }
        if (StampLedger::massThisWeekend($user->id)) {
            return back()->withErrors(['mass' => __('giya.mass.already')]);
        }

        $church = PassportBook::churchHere($user,
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null);

        if (! $church) {
            return back()->withErrors(['mass' => __('giya.mass.not_at_church')]);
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

        StampLedger::addMass($user, $church, $visit->id, $photo);
        StampLedger::sync($user);

        return redirect()->route('profile')->with('success', __('giya.mass.stamped', ['church' => $church->name]));
    }
}
