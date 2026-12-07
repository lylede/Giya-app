<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Church;
use App\Models\ChurchStamp;
use App\Models\PassportEvent;
use App\Models\PassportEventCompletion;
use App\Models\PassportQuest;
use App\Models\StampReward;
use App\Support\PassportEvents;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Admin > Passport: what pilgrims collect in their Pilgrim Passport.
 *
 *   events  time-limited events (a photo scavenger hunt, a selfie with the
 *           priest) with their tasks, dates, place and reward
 *   quests  quests on every church's page at once
 *
 * A single church's own badges stay in Destinations > Passport tab.
 */
class PassportAdminController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('view'), ['quests', 'mass'], true) ? $request->query('view') : 'events';

        return view('admin.passport', [
            'tab'      => $tab,
            'events'   => PassportEvent::with('church', 'tasks')->withCount('completions as finished_count')
                ->orderByDesc('starts_on')->orderByDesc('id')->get(),
            'quests'   => PassportQuest::orderBy('sort_order')->orderBy('id')->get(),
            // Sunday Mass check-ins with their photo, newest first.
            // Filter by church and by whether someone has looked at the photo.
            'masses'   => $tab === 'mass' && \App\Support\StampLedger::ready()
                ? \App\Models\CardStamp::with('user:id,name,email', 'church:id,name', 'schedule')->where('source', 'mass')
                    ->when($request->integer('church'), fn ($q, $id) => $q->where('church_id', $id))
                    ->when($request->query('show', 'waiting') === 'waiting', fn ($q) => $q->whereNull('reviewed_at')->whereNull('revoked_at'))
                    ->when($request->query('show') === 'removed', fn ($q) => $q->whereNotNull('revoked_at'))
                    ->latest('earned_at')->paginate(24)->withQueryString()
                : null,
            'massWaiting' => \App\Support\StampLedger::ready()
                ? \App\Models\CardStamp::where('source', 'mass')->whereNull('reviewed_at')->whereNull('revoked_at')->count() : 0,
            'churches' => Church::active()->orderBy('name')->get(['id', 'name', 'municipality', 'location']),
            'summary'  => [
                'stamps'  => ChurchStamp::count(),
                'running' => PassportEvent::running()->count(),
                'done'    => PassportEventCompletion::count(),
            ],
        ]);
    }

    /* ── Events ─────────────────────────────────────────────────────────── */

    private function eventRules(): array
    {
        return [
            'title'               => ['required', 'string', 'max:120'],
            'description'         => ['nullable', 'string', 'max:1500'],
            'starts_on'           => ['required', 'date'],
            'ends_on'             => ['required', 'date', 'after_or_equal:starts_on'],
            'church_id'           => ['nullable', 'integer', 'exists:churches,id'],
            'reward_type'         => ['nullable', 'in:'.implode(',', StampReward::TYPES)],
            'reward_value'        => ['nullable', 'integer', 'min:0', 'max:90'],
            'stamps'              => ['required', 'integer', 'min:1', 'max:7'],
            'is_active'           => ['nullable', 'boolean'],
            'announce'            => ['nullable', 'boolean'],
            'tasks'               => ['required', 'array', 'min:1', 'max:12'],
            'tasks.*.id'          => ['nullable', 'integer'],
            'tasks.*.title'       => ['required', 'string', 'max:120'],
            'tasks.*.description' => ['nullable', 'string', 'max:500'],
            'tasks.*.needs_photo' => ['nullable', 'boolean'],
        ];
    }

    private function eventMessages(): array
    {
        return [
            'tasks.required'         => 'Add at least one task.',
            'tasks.*.title.required' => 'Every task needs a name.',
            'ends_on.after_or_equal' => 'The event cannot end before it starts.',
        ];
    }

    public function storeEvent(Request $request): RedirectResponse
    {
        $data = $request->validate($this->eventRules(), $this->eventMessages());
        $event = DB::transaction(fn () => $this->saveEvent(new PassportEvent, $data, $request));

        $told = $request->boolean('announce') && $event->isRunning() ? PassportEvents::announce($event) : 0;

        return redirect()->route('admin.passport')->with('success',
            'Created "'.$event->title.'".'.($told ? ' '.$told.' pilgrims were told in the bell.' : ''));
    }

    public function updateEvent(Request $request, PassportEvent $event): RedirectResponse
    {
        $data = $request->validate($this->eventRules(), $this->eventMessages());
        DB::transaction(fn () => $this->saveEvent($event, $data, $request));

        $told = $request->boolean('announce') && $event->isRunning() ? PassportEvents::announce($event) : 0;

        return redirect()->route('admin.passport')->with('success',
            'Saved "'.$event->title.'".'.($told ? ' '.$told.' pilgrims were told in the bell.' : ''));
    }

    public function destroyEvent(PassportEvent $event): RedirectResponse
    {
        $title = $event->title;
        \App\Models\PassportBadge::whereIn('badge', $event->tasks->map->key())->delete();
        $event->delete();

        return redirect()->route('admin.passport')->with('success', 'Deleted "'.$title.'". Rewards already given stay.');
    }

    private function saveEvent(PassportEvent $event, array $data, Request $request): PassportEvent
    {
        $event->fill([
            'title'        => $data['title'],
            'description'  => $data['description'] ?? null,
            'starts_on'    => $data['starts_on'],
            'ends_on'      => $data['ends_on'],
            'church_id'    => $data['church_id'] ?? null,
            'reward_type'  => $data['reward_type'] ?? null,
            'reward_value' => (int) ($data['reward_value'] ?? 0),
            'is_active'    => $request->boolean('is_active'),
            'stamps'       => (int) $data['stamps'],
        ])->save();

        // Tasks kept by id, so pilgrims' progress on them stays.
        $keep = [];
        foreach (array_values($data['tasks']) as $i => $t) {
            $task = ! empty($t['id']) ? $event->tasks()->find($t['id']) : null;
            $task ??= $event->tasks()->make();
            $task->fill([
                'title'       => $t['title'],
                'description' => $t['description'] ?? null,
                'needs_photo' => filter_var($t['needs_photo'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'sort_order'  => $i,
            ])->save();
            $keep[] = $task->id;
        }

        $gone = $event->tasks()->whereNotIn('id', $keep)->get();
        \App\Models\PassportBadge::whereIn('badge', $gone->map->key())->delete();
        $event->tasks()->whereNotIn('id', $keep)->delete();

        return $event;
    }

    /* ── Mass photos ────────────────────────────────────────────────────── */

    /** The photo is fine: it leaves the waiting list. */
    public function reviewMass(\App\Models\CardStamp $stamp): RedirectResponse
    {
        abort_unless($stamp->source === 'mass', 404);
        $stamp->update(['reviewed_at' => now()]);

        return back()->with('success', 'Marked as fine.');
    }

    /** Remove a Mass stamp whose photo is not proof of Mass. The pilgrim is told why. */
    public function revokeMass(Request $request, \App\Models\CardStamp $stamp): RedirectResponse
    {
        abort_unless($stamp->source === 'mass', 404);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        \App\Support\StampLedger::revoke($stamp, $data['reason']);

        return back()
            ->with('success', 'Removed the Mass stamp of '.($stamp->user->name ?? 'a pilgrim').'. They were told why.');
    }

    /* ── Quests for every church ────────────────────────────────────────── */

    private function questRules(): array
    {
        return [
            'title'       => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'needs_photo' => ['nullable', 'boolean'],
            'is_required' => ['nullable', 'boolean'],
            'is_active'   => ['nullable', 'boolean'],
            'sort_order'  => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    public function storeQuest(Request $request): RedirectResponse
    {
        $quest = $this->fillQuest(new PassportQuest, $request->validate($this->questRules()), $request);

        return redirect()->route('admin.passport', ['view' => 'quests'])->with('success', 'Added "'.$quest->title.'" to every church.');
    }

    public function updateQuest(Request $request, PassportQuest $quest): RedirectResponse
    {
        $this->fillQuest($quest, $request->validate($this->questRules()), $request);

        return redirect()->route('admin.passport', ['view' => 'quests'])->with('success', 'Saved "'.$quest->title.'".');
    }

    public function destroyQuest(PassportQuest $quest): RedirectResponse
    {
        \App\Models\PassportBadge::where('badge', $quest->key())->delete();
        $quest->delete();

        return redirect()->route('admin.passport', ['view' => 'quests'])->with('success', 'Removed "'.$quest->title.'". Stamps already given stay.');
    }

    private function fillQuest(PassportQuest $quest, array $data, Request $request): PassportQuest
    {
        $quest->fill([
            'title'       => $data['title'],
            'description' => $data['description'] ?? null,
            'needs_photo' => $request->boolean('needs_photo'),
            'is_required' => $request->boolean('is_required'),
            'is_active'   => $request->boolean('is_active'),
            'sort_order'  => (int) ($data['sort_order'] ?? $quest->sort_order ?? 0),
        ])->save();

        return $quest;
    }
}
