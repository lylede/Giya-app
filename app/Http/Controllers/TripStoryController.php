<?php

namespace App\Http\Controllers;

use App\Models\Itinerary;
use App\Models\PassportBadge;
use App\Models\TripStory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * A pilgrim's story of a finished trip: a title and a few paragraphs, with
 * the trip's quest photos beside it. Public (on the trip's share page and
 * the churches' pages) once an admin approves it, which also counts toward
 * the story badges.
 */
class TripStoryController extends Controller
{
    private function trip(Itinerary $itinerary): Itinerary
    {
        abort_unless($itinerary->user_id === Auth::id(), 403);
        abort_unless($itinerary->status === 'Completed', 404);

        return $itinerary->load('stops.church');
    }

    public function edit(Itinerary $itinerary): View
    {
        $trip = $this->trip($itinerary);

        return view('plan.story', [
            'itinerary' => $trip,
            'story'     => TripStory::where('user_id', Auth::id())->where('itinerary_id', $trip->id)->first(),
            'photos'    => self::photos($trip),
        ]);
    }

    public function save(Request $request, Itinerary $itinerary): RedirectResponse
    {
        $trip = $this->trip($itinerary);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body'  => ['required', 'string', 'min:10', 'max:4000'],
        ], ['body.min' => __('giya.story.too_short')]);

        // Shared at once (and counts for the story badges); an administrator
        // can edit or remove it afterwards in Feedback > Trip stories.
        TripStory::updateOrCreate(
            ['user_id' => Auth::id(), 'itinerary_id' => $trip->id],
            $data + ['status' => 'Approved']
        );

        // From the end-of-trip sheet: back to the trip, with the sheet open on its thank-you.
        if ($request->input('from') === 'sheet') {
            return redirect()->route('plan.show', $trip)->with('story_sent', true);
        }

        return redirect()->route('plan.story', $trip)->with('success', __('giya.story.sent_badge'));
    }

    /** The photos taken on the trip's quests, at its churches. */
    public static function photos(Itinerary $trip)
    {
        return PassportBadge::with('church')->where('user_id', $trip->user_id)
            ->whereIn('church_id', $trip->stops->pluck('church_id'))
            ->whereNotNull('photo_url')->orderBy('completed_at')->limit(12)->get();
    }
}
