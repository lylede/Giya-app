<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Support\PassportBook;
use App\Support\PhotoShrink;
use App\Support\Uploads;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * A church's page in the Pilgrim Passport (App\Support\PassportBook).
 *
 *   page     the church's badges, what is collected, and its stamp
 *   badge    one badge's small quest
 *   collect  do it at the church; the last required badge gives the stamp
 */
class PassportController extends Controller
{
    public function page(Church $church): View
    {
        abort_unless($church->is_active, 404);
        $page = PassportBook::page(Auth::user(), $church);

        // The stamp is shown here, so the "You earned this stamp" window need not.
        if ($page['stamp'] && ! $page['stamp']->seen_at) {
            $page['stamp']->update(['seen_at' => now()]);
        }

        return view('passport.page', $page + [
            'justStamped' => (bool) session('just_stamped'),
        ]);
    }

    public function badge(Church $church, string $badge): View
    {
        abort_unless($church->is_active, 404);
        $item = PassportBook::find($church, $badge);
        abort_unless($item, 404);

        $page = PassportBook::page(Auth::user(), $church);

        return view('passport.badge', [
            'church'    => $church,
            'badge'     => $item,
            'done'      => $page['badges']->firstWhere('key', $badge)['done'] ?? null,
            'highlight' => $badge === 'highlight' ? $church->highlights()->first() : null,
            'others'    => $badge === 'highlight' ? $church->highlights()->get()->slice(1)->values() : collect(),
            'checkedIn' => PassportBook::isThere(Auth::user(), $church, null, null),
        ]);
    }

    public function collect(Request $request, Church $church, string $badge): RedirectResponse
    {
        abort_unless($church->is_active, 404);
        $item = PassportBook::find($church, $badge);
        abort_unless($item, 404);

        $data = $request->validate([
            'lat'   => ['nullable', 'numeric', 'between:-90,90'],
            'lng'   => ['nullable', 'numeric', 'between:-180,180'],
            'note'  => ['nullable', 'string', 'max:200'],
            'photo' => [$item['photo'] ? 'required' : 'prohibited', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ]);

        $user = Auth::user();

        if (! PassportBook::isThere($user, $church,
            isset($data['lat']) ? (float) $data['lat'] : null,
            isset($data['lng']) ? (float) $data['lng'] : null)) {
            return back()->withInput()->withErrors(['place' => __('giya.book.not_there', ['church' => $church->name])]);
        }

        $photo = null;
        if ($item['photo']) {
            try {
                $photo = $this->savePhoto(PhotoShrink::forUpload($request->file('photo')), $church);
            } catch (\RuntimeException $e) {
                report($e);

                return back()->withInput()->withErrors(['photo' => __('giya.quest.photo_failed')]);
            }
        }

        $stamp = PassportBook::collect($user, $church, $badge, $photo, $badge === 'candle' ? ($data['note'] ?? null) : null);
        \App\Support\StampLedger::sync($user);

        return redirect()->route('passport.page', $church)
            ->with('just_stamped', (bool) $stamp)
            ->with('success', $stamp ? __('giya.book.stamped_toast') : __('giya.book.badge_toast', ['badge' => $item['title']]));
    }

    /** Supabase online, the laptop's own folder offline (as visit photos). */
    private function savePhoto($file, Church $church): string
    {
        Uploads::ensureStorable();
        $base = 'passport-'.Auth::id().'-'.$church->id;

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
