<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Itinerary;
use App\Models\ItineraryStop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Changing the stops of a saved trip, also in the middle of it.
 *
 * A pilgrim halfway through a Visita Iglesia who decides on another church
 * used to be stuck: a saved trip could not be changed, only ended. Now the
 * stops not yet visited can be added to, removed, swapped and put in a new
 * order. Visited stops are never touched, so the history stays true.
 *
 * Premium only (free accounts see the Upgrade offer). Editing a trip never
 * uses a free itinerary: it is the same trip.
 *
 * Order: visited stops first, in the order they were, then the stops still
 * to come. The current stop is always the first one not yet visited, which
 * is how the trip page and the map already read a trip.
 */
class ItineraryStopController extends Controller
{
    /** The same ceiling as saving a new trip. */
    public const MAX_STOPS = 20;

    /** Add a church as the next stop or at the end. */
    public function add(Request $request, Itinerary $itinerary): JsonResponse
    {
        if ($refused = $this->refuse($itinerary)) {
            return $refused;
        }

        $data = $request->validate([
            'church_id' => ['required', 'integer'],
            'position'  => ['required', 'in:next,end'],
        ]);

        $church = Church::active()->find($data['church_id']);
        if (! $church) {
            return $this->no(__('giya.plan.edit_not_found'));
        }

        return $this->change($itinerary, function ($stops) use ($itinerary, $church, $data) {
            if ($stops->contains('church_id', $church->id)) {
                return __('giya.plan.edit_already');
            }
            if ($stops->count() >= self::MAX_STOPS) {
                return __('giya.plan.edit_full', ['max' => self::MAX_STOPS]);
            }

            $stop = ItineraryStop::create([
                'itinerary_id' => $itinerary->id,
                'church_id'    => $church->id,
                'stop_order'   => 0,
                'is_visited'   => false,
            ]);

            $todo = $stops->where('is_visited', false)->pluck('id')->values();

            return $data['position'] === 'next' ? $todo->prepend($stop->id) : $todo->push($stop->id);
        });
    }

    /** Remove a stop not yet visited. It leaves the trip, as if never planned. */
    public function remove(Itinerary $itinerary, ItineraryStop $stop): JsonResponse
    {
        if ($refused = $this->refuse($itinerary, $stop)) {
            return $refused;
        }

        return $this->change($itinerary, function ($stops) use ($stop) {
            if ($stops->count() <= 1) {
                return __('giya.plan.edit_last');
            }

            $stop->delete();

            return $stops->where('is_visited', false)->where('id', '!=', $stop->id)->pluck('id')->values();
        });
    }

    /** Put another church in place of a stop not yet visited. */
    public function swap(Request $request, Itinerary $itinerary, ItineraryStop $stop): JsonResponse
    {
        if ($refused = $this->refuse($itinerary, $stop)) {
            return $refused;
        }

        $data = $request->validate(['church_id' => ['required', 'integer']]);
        $church = Church::active()->find($data['church_id']);
        if (! $church) {
            return $this->no(__('giya.plan.edit_not_found'));
        }

        return $this->change($itinerary, function ($stops) use ($stop, $church) {
            if ($stops->contains('church_id', $church->id)) {
                return __('giya.plan.edit_already');
            }

            $stop->update(['church_id' => $church->id]);

            return $stops->where('is_visited', false)->pluck('id')->values();
        });
    }

    /** A new order for the stops not yet visited. */
    public function reorder(Request $request, Itinerary $itinerary): JsonResponse
    {
        // Open to every account, like Nearest first: it changes the order, not the stops.
        if ($refused = $this->refuse($itinerary, null, premium: false)) {
            return $refused;
        }

        $data = $request->validate([
            'stops'   => ['required', 'array', 'max:'.self::MAX_STOPS],
            'stops.*' => ['required', 'integer'],
        ]);

        return $this->change($itinerary, function ($stops) use ($data) {
            $todo = $stops->where('is_visited', false)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $given = collect($data['stops'])->map(fn ($id) => (int) $id)->values();

            // Exactly the stops still to come, each once: nothing added or lost on the way.
            if ($given->sort()->values()->all() !== $todo) {
                return __('giya.plan.edit_stale');
            }

            return $given;
        });
    }

    /**
     * Puts the stops still to come in travel order from where the devotee is
     * (or the last visited stop): "nearest" hops to the closest stop each
     * time; "farthest" goes to the farthest stop first, then hops back by
     * nearest. Open to every account: it changes the order, not the stops.
     */
    public function arrange(Request $request, Itinerary $itinerary): JsonResponse
    {
        Gate::authorize('update', $itinerary);
        if ($itinerary->status === 'Completed') {
            return $this->no(__('giya.plan.edit_finished'));
        }

        $data = $request->validate([
            'mode' => ['required', 'in:nearest,farthest'],
            'lat'  => ['nullable', 'numeric', 'between:-90,90'],
            'lng'  => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        return $this->change($itinerary, function ($stops) use ($data) {
            $stops->load('church');
            $coords = fn ($s) => ($s->church && $s->church->latitude && $s->church->longitude)
                ? [(float) $s->church->latitude, (float) $s->church->longitude] : null;

            $todo = $stops->where('is_visited', false)->values();
            $placed = $todo->filter(fn ($s) => $coords($s) !== null)->values();
            $unplaced = $todo->filter(fn ($s) => $coords($s) === null)->pluck('id');

            $origin = (isset($data['lat'], $data['lng'])) ? [(float) $data['lat'], (float) $data['lng']] : null;
            if (! $origin) {
                $last = $stops->where('is_visited', true)->last();
                $origin = $last ? $coords($last) : null;
            }
            if (! $origin && $placed->isNotEmpty()) {
                $origin = $coords($placed->first());
            }

            $order = self::travelOrder(
                $placed->mapWithKeys(fn ($s) => [$s->id => $coords($s)])->all(),
                $origin,
                $data['mode'],
            );

            return collect($order)->concat($unplaced)->values();
        });
    }

    /**
     * @param  array<int, array{0: float, 1: float}>  $points  stop id => [lat, lng]
     * @return array<int, int> stop ids in travel order
     */
    public static function travelOrder(array $points, ?array $origin, string $mode): array
    {
        if (! $points) {
            return [];
        }
        $origin ??= reset($points);
        $order = [];

        if ($mode === 'farthest') {
            $far = null;
            $best = -1;
            foreach ($points as $id => $p) {
                $d = self::km($origin, $p);
                if ($d > $best) { $best = $d; $far = $id; }
            }
            $order[] = $far;
            $origin = $points[$far];
            unset($points[$far]);
        }

        while ($points) {
            $near = null;
            $best = INF;
            foreach ($points as $id => $p) {
                $d = self::km($origin, $p);
                if ($d < $best) { $best = $d; $near = $id; }
            }
            $order[] = $near;
            $origin = $points[$near];
            unset($points[$near]);
        }

        return $order;
    }

    private static function km(array $a, array $b): float
    {
        $r = 6371;
        $dLat = deg2rad($b[0] - $a[0]);
        $dLng = deg2rad($b[1] - $a[1]);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($h)));
    }

    /**
     * Owner only, Premium only (except reordering), and a finished trip stays as it was. A
     * visited stop cannot be removed or swapped.
     */
    private function refuse(Itinerary $itinerary, ?ItineraryStop $stop = null, bool $premium = true): ?JsonResponse
    {
        Gate::authorize('update', $itinerary);

        if ($stop && (int) $stop->itinerary_id !== (int) $itinerary->id) {
            abort(404);
        }

        /** @var \App\Models\User $user */
        $user = Auth::user();
        if ($premium && ! $user->is_premium && ! $user->isAdmin()) {
            return response()->json([
                'ok'          => false,
                'reason'      => 'premium',
                'message'     => __('giya.plan.edit_premium_body'),
                'upgrade_url' => route('upgrade'),
            ], 403);
        }

        if ($itinerary->status === 'Completed') {
            return $this->no(__('giya.plan.edit_finished'));
        }

        if ($stop && $stop->is_visited) {
            return $this->no(__('giya.plan.edit_visited'));
        }

        return null;
    }

    /**
     * Runs one change with the trip's stops locked, then numbers them again:
     * visited first, then the stops still to come in the order the change
     * returned. The change returns a message instead to refuse.
     */
    private function change(Itinerary $itinerary, \Closure $edit): JsonResponse
    {
        $result = DB::transaction(function () use ($itinerary, $edit) {
            $stops = ItineraryStop::where('itinerary_id', $itinerary->id)
                ->orderBy('stop_order')->orderBy('id')->lockForUpdate()->get();

            $todo = $edit($stops);
            if (is_string($todo)) {
                return $todo;
            }

            $visited = $stops->where('is_visited', true)->pluck('id');
            $order = 1;
            foreach ($visited->concat($todo) as $id) {
                ItineraryStop::whereKey($id)->update(['stop_order' => $order++]);
            }

            $itinerary->update(['updated_at' => now()]);

            return null;
        });

        if (is_string($result)) {
            return $this->no($result);
        }

        // Removing the last stop still to come finishes the trip.
        $stops = $itinerary->stops()->with('church')->orderBy('stop_order')->get();
        $finished = $stops->isNotEmpty() && $stops->every->is_visited;
        if ($finished) {
            $itinerary->update(['status' => 'Completed', 'updated_at' => now()]);
            ItineraryController::remindToRate($itinerary);
        }

        return response()->json([
            'ok'       => true,
            'finished' => $finished,
            'stops'    => $stops->map(fn (ItineraryStop $s) => [
                'id'       => $s->id,
                'church'   => $s->church_id,
                'name'     => $s->church_name,
                'location' => $s->church?->location ?? 'Cebu',
                'visited'  => (bool) $s->is_visited,
                'order'    => (int) $s->stop_order,
                'lat'      => $s->church?->latitude !== null ? (float) $s->church->latitude : null,
                'lng'      => $s->church?->longitude !== null ? (float) $s->church->longitude : null,
                'image'    => $s->church?->imagePath(),
            ])->values(),
        ]);
    }

    private function no(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], 422);
    }
}
