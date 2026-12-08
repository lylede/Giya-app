<?php

namespace App\Http\Controllers;

use App\Models\ChurchHighlight;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use App\Models\QuestCompletion;
use App\Support\PhotoShrink;
use App\Support\PassportBook;
use App\Support\PilgrimPassport;
use App\Support\Uploads;
use App\Support\VisitQuests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Visit quests at a stop of a pilgrimage (panel revision).
 *
 *   index    the stop's quests, and Mark visited once one is done
 *   show     one quest: the station prayer, a candle, the highlight, a photo
 *   complete tick a quest (a photo is saved with it)
 *   mark     mark the stop visited, then the stamp
 *   stamp    the passport stamp, and any badge just earned
 */
class QuestController extends Controller
{
    private function stopOf(Itinerary $itinerary, int $stop): ItineraryStop
    {
        Gate::authorize('update', $itinerary);

        return ItineraryStop::with(['church.highlights', 'itinerary.itineraryType'])
            ->where('itinerary_id', $itinerary->id)->findOrFail($stop);
    }

    public function index(Itinerary $itinerary, int $stop): View
    {
        $stop = $this->stopOf($itinerary, $stop);
        $quests = VisitQuests::forStop($stop, (int) Auth::id());
        $stops = $itinerary->stops()->orderBy('stop_order')->orderBy('id')->get(['id']);

        return view('plan.quests', [
            'itinerary' => $itinerary,
            'stop'      => $stop,
            'church'    => $stop->church,
            'quests'    => $quests,
            'done'      => collect($quests)->where('done', true)->count(),
            'canMark'   => VisitQuests::canMark($stop, (int) Auth::id()),
            'position'  => $stops->search(fn ($s) => $s->id === $stop->id) + 1,
            'total'     => $stops->count(),
            'stations'  => VisitQuests::stations($stop),
        ]);
    }

    public function show(Itinerary $itinerary, int $stop, string $quest): View
    {
        $stop = $this->stopOf($itinerary, $stop);
        abort_unless(\App\Support\QuestSetup::isShown($quest, $stop->church), 404);

        $highlight = $stop->church->highlights->first();
        abort_if($quest === 'highlight' && ! $highlight, 404);

        $keys = collect(VisitQuests::forStop($stop, (int) Auth::id()));

        return view('plan.quest', [
            'itinerary' => $itinerary,
            'stop'      => $stop,
            'church'    => $stop->church,
            'quest'     => $quest,
            'number'    => $keys->search(fn ($q) => $q['key'] === $quest) + 1,
            'count'     => $keys->count(),
            'done'      => (bool) ($keys->firstWhere('key', $quest)['done'] ?? false),
            'stations'  => VisitQuests::stations($stop),
            'highlight' => $highlight,
            'others'    => $stop->church->highlights->slice(1)->values(),
            'extra'     => \App\Support\QuestSetup::extra($quest, $stop->church),
            'forStamps' => in_array($quest, \App\Support\QuestSetup::stampKeys($stop->church), true),
        ]);
    }

    public function complete(Request $request, Itinerary $itinerary, int $stop, string $quest): RedirectResponse
    {
        $stop = $this->stopOf($itinerary, $stop);
        abort_unless(\App\Support\QuestSetup::isShown($quest, $stop->church), 404);
        $needsPhoto = \App\Support\QuestSetup::needsPhoto($quest, $stop->church);

        $data = $request->validate([
            'lat'   => ['nullable', 'numeric', 'between:-90,90'],
            'lng'   => ['nullable', 'numeric', 'between:-180,180'],
            'acc'   => ['nullable', 'numeric', 'min:0'],
            'note'  => ['nullable', 'string', 'max:200'],
            'photo' => [$needsPhoto ? 'required' : 'prohibited', 'image', 'mimes:jpg,jpeg,png,webp', 'max:12288'],
        ]);

        /* Be at the church (unless an admin turned this off): the phone's
           position comes with the form, or a check-in there today. */
        $acc = isset($data['acc']) ? (float) $data['acc'] : null;
        if (! PassportBook::isThere(Auth::user(), $stop->church,
                isset($data['lat']) ? (float) $data['lat'] : null, isset($data['lng']) ? (float) $data['lng'] : null, $acc)) {
            return back()->withInput()->withErrors(['place' => $acc !== null && $acc > \App\Support\Presence::MAX_ACCURACY_M
                ? __('giya.quest.too_rough', ['m' => (int) round($acc)])
                : __('giya.quest.not_there', ['church' => $stop->church->name])]);
        }

        $highlightId = null;
        if ($quest === 'highlight') {
            $highlightId = ChurchHighlight::where('church_id', $stop->church_id)->orderBy('sort_order')->orderBy('id')->value('id');
            abort_unless($highlightId, 404);
        }

        $photo = null;
        if ($needsPhoto) {
            try {
                $photo = $this->savePhoto(PhotoShrink::forUpload($request->file('photo')), $stop);
            } catch (\RuntimeException $e) {
                // Storage refused it or could not be reached (logged in Uploads):
                // a message on the quest, not an error page.
                report($e);

                return back()->withInput()->withErrors(['photo' => __('giya.quest.photo_failed')]);
            }
        }

        QuestCompletion::updateOrCreate(
            ['user_id' => Auth::id(), 'itinerary_stop_id' => $stop->id, 'quest' => $quest],
            [
                'church_id'    => $stop->church_id,
                'highlight_id' => $highlightId,
                'photo_url'    => $photo,
                'note'         => $quest === 'candle' ? ($data['note'] ?? null) : null,
                'completed_at' => now(),
            ]
        );

        // The same quest is a badge on that church's passport page.
        $stamped = PassportBook::collect(Auth::user(), $stop->church, $quest, $photo,
            $quest === 'candle' ? ($data['note'] ?? null) : null);
        // A finished trip's last quest can earn its two card stamps.
        \App\Support\StampLedger::sync(Auth::user());

        return redirect()->route('plan.quests', ['itinerary' => $itinerary->id, 'stop' => $stop->id])
            ->with('success', __('giya.quest.done_toast'));
    }

    public function mark(Itinerary $itinerary, int $stop): RedirectResponse
    {
        $stop = $this->stopOf($itinerary, $stop);
        $back = redirect()->route('plan.quests', ['itinerary' => $itinerary->id, 'stop' => $stop->id]);

        if ($itinerary->schedule_date && $itinerary->schedule_date->gt(today())) {
            return $back->with('error', __('giya.quest.not_yet'));
        }

        if (! VisitQuests::canMark($stop, (int) Auth::id())) {
            return $back->with('error', __('giya.quest.need_one'));
        }

        $new = [];
        if (! $stop->is_visited) {
            $before = PilgrimPassport::earnedKeys(Auth::user());
            $allDone = ItineraryController::recordVisit($stop);
            $new = array_values(array_diff(PilgrimPassport::earnedKeys(Auth::user()->fresh()), $before));

            if ($allDone) {
                ItineraryController::remindToRate($itinerary->fresh());
            }
        }

        return redirect()->route('plan.quests.stamp', ['itinerary' => $itinerary->id, 'stop' => $stop->id])
            ->with('new_badges', $new);
    }

    public function stamp(Itinerary $itinerary, int $stop): View|RedirectResponse
    {
        $stop = $this->stopOf($itinerary, $stop);

        if (! $stop->is_visited) {
            return redirect()->route('plan.quests', ['itinerary' => $itinerary->id, 'stop' => $stop->id]);
        }

        $stops = $itinerary->stops()->with('church')->orderBy('stop_order')->orderBy('id')->get();
        $badges = collect(PilgrimPassport::badges(Auth::user()));
        $newKeys = (array) session('new_badges', []);

        return view('plan.stamp', [
            'itinerary' => $itinerary,
            'stop'      => $stop,
            'church'    => $stop->church,
            'position'  => $stops->search(fn ($s) => $s->id === $stop->id) + 1,
            'total'     => $stops->count(),
            'next'      => $stops->first(fn ($s) => ! $s->is_visited),
            'quests'    => count(VisitQuests::doneKeys($stop, (int) Auth::id())),
            'questsOf'  => count(VisitQuests::forStop($stop, (int) Auth::id())),
            'visited'   => $stops->where('is_visited', true)->count(),
            // The last church: the trip's 2 card stamps, or why the trip has none.
            // The "You earned a stamp!" window still pops up on the trip's map.
            'trip'      => $last = ! $stops->first(fn ($s) => ! $s->is_visited) ? \App\Support\StampLedger::tripStatus($itinerary) : null,
            'tripStamps' => $last ? \App\Models\CardStamp::kept()->where('source', 'trip')->where('source_id', $itinerary->id)->get() : collect(),
            'newBadges' => $badges->whereIn('key', $newKeys)->values(),
            'nextBadge' => $badges->where('earned', false)->sortByDesc(fn ($b) => $b['have'] / max(1, $b['goal']))->first(),
        ]);
    }

    /** Supabase online, the laptop's own folder offline (as church photos). */
    private function savePhoto($file, ItineraryStop $stop): string
    {
        Uploads::ensureStorable();
        $base = 'visit-'.Auth::id().'-'.$stop->id;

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
