<?php

namespace App\Http\Controllers;

use App\Models\Church;
use App\Models\Feedback;
use App\Models\VisitHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Comments on a church's Comments tab, as on Facebook: write in the box,
 * post, and it shows at once. No approval first: an administrator can hide
 * one afterwards (Admin > Feedback, Flagged). The writer can delete their
 * own. A comment is tied to the pilgrim's latest visit there, if any.
 */
class ChurchCommentController extends Controller
{
    public function store(Request $request, Church $church): JsonResponse|RedirectResponse
    {
        abort_unless($church->is_active, 404);
        $data = $request->validate(['comment' => ['required', 'string', 'min:2', 'max:1000']]);
        $user = $request->user();

        $comment = Feedback::create([
            'user_id'          => $user->id,
            'church_id'        => $church->id,
            'visit_history_id' => VisitHistory::where('user_id', $user->id)->where('church_id', $church->id)->latest('visited_at')->value('id'),
            'comment'          => trim($data['comment']),
            'status'           => 'Approved',
            'created_at'       => now(),
        ]);
        $comment->setRelation('user', $user);

        if ($request->expectsJson()) {
            return response()->json([
                'html'  => view('churches.comment', ['feedback' => $comment, 'fresh' => true])->render(),
                'count' => $church->feedback()->approved()->count(),
            ]);
        }

        return redirect()->to(route('churches.show', $church).'#church-reviews')->with('success', __('giya.comments.posted'));
    }

    public function destroy(Request $request, Feedback $feedback): JsonResponse|RedirectResponse
    {
        abort_unless($feedback->user_id === $request->user()->id, 403);
        $church = $feedback->church_id;
        $feedback->delete();

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'count' => Feedback::where('church_id', $church)->approved()->count()]);
        }

        return redirect()->to(route('churches.show', $church).'#church-reviews')->with('success', __('giya.comments.deleted'));
    }
}
