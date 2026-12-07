<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\TripStory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin > Feedback > Trip stories. A pilgrim's story is shared at once (on
 * the trip's share page and the churches' pages); here an administrator
 * reads them, fixes a typo or unsuitable line, removes one with a reason
 * the pilgrim sees, or puts a removed one back.
 */
class TripStoryController extends Controller
{
    public function index(Request $request): View
    {
        // Pending only holds stories from before they were shared at once.
        $pending = TripStory::where('status', 'Pending')->exists();
        $status = in_array($request->query('status'), ['Pending', 'Approved', 'Rejected'], true) ? $request->query('status') : ($pending ? 'Pending' : 'Approved');

        return view('admin.stories', [
            'status'  => $status,
            'stories' => TripStory::with('user:id,name,email', 'itinerary.stops.church')
                ->where('status', $status)->latest('updated_at')->paginate(10)->withQueryString(),
            'counts'  => TripStory::selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function update(Request $request, TripStory $story): RedirectResponse
    {
        // Edit: fix the title or text, the story stays shared.
        if ($request->has('body')) {
            $data = $request->validate([
                'title' => ['required', 'string', 'max:120'],
                'body'  => ['required', 'string', 'min:10', 'max:4000'],
            ]);
            $story->update($data);
            Notification::notify($story->user_id, __('giya.story.note_edited'), [
                'type' => 'system', 'message' => $story->title, 'url' => route('plan.story', $story->itinerary_id),
            ]);

            return back()->with('success', 'Saved your changes to "'.$story->title.'".');
        }

        $data = $request->validate([
            'status' => ['required', 'in:Approved,Rejected'],
            'reason' => ['nullable', 'string', 'max:200', 'required_if:status,Rejected'],
        ], ['reason.required_if' => 'Write why, the pilgrim sees it.']);
        $story->update(['status' => $data['status']]);

        Notification::notify($story->user_id, $data['status'] === 'Approved'
            ? __('giya.story.note_approved')
            : __('giya.story.note_rejected'), [
            'type'    => 'system',
            'message' => $data['status'] === 'Approved' ? $story->title : $story->title.': '.$data['reason'],
            'url'     => route('plan.story', $story->itinerary_id),
        ]);

        return back()->with('success', ($data['status'] === 'Approved' ? 'Shared' : 'Removed').' "'.$story->title.'".');
    }
}
