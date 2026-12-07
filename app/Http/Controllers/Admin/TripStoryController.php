<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\TripStory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin > Feedback > Trip stories: approve a pilgrim's story so it shows on
 * the trip's share page and the churches' pages, or turn it down.
 */
class TripStoryController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['Pending', 'Approved', 'Rejected'], true) ? $request->query('status') : 'Pending';

        return view('admin.stories', [
            'status'  => $status,
            'stories' => TripStory::with('user:id,name,email', 'itinerary.stops.church')
                ->where('status', $status)->latest('updated_at')->paginate(10)->withQueryString(),
            'counts'  => TripStory::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function update(Request $request, TripStory $story): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:Approved,Rejected']]);
        $story->update(['status' => $data['status']]);

        Notification::notify($story->user_id, $data['status'] === 'Approved'
            ? __('giya.story.note_approved')
            : __('giya.story.note_rejected'), [
            'type'    => 'system',
            'message' => $story->title,
            'url'     => route('plan.story', $story->itinerary_id),
        ]);

        return back()->with('success', ($data['status'] === 'Approved' ? 'Approved' : 'Turned down').' "'.$story->title.'".');
    }
}
