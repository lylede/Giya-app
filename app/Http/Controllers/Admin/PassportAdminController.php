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
 *   mass    Sunday Mass check-in photos
 *   stamps  every card stamp: give stamps by hand, remove one, with a reason
 *
 * Each event has a pilgrims page: everyone taking part, their progress and
 * photos, and approve or reject for those waiting.
 *
 * A single church's own badges stay in Destinations > Passport tab.
 */
class PassportAdminController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('view'), ['quests', 'mass', 'stamps', 'photos', 'trips'], true) ? $request->query('view') : 'events';
        $ledger = \App\Support\StampLedger::ready();

        return view('admin.passport', [
            'tab'      => $tab,
            // Current (running, upcoming, off), Finished, Removed, or All.
            'eventsShow' => $show = in_array($request->query('events'), ['finished', 'removed', 'all'], true) ? $request->query('events') : 'current',
            'eventCounts' => [
                'current'  => PassportEvent::whereDate('ends_on', '>=', today()->toDateString())->count(),
                'finished' => PassportEvent::whereDate('ends_on', '<', today()->toDateString())->count(),
                'removed'  => PassportEvent::onlyTrashed()->count(),
                'all'      => PassportEvent::withTrashed()->count(),
            ],
            'events'   => PassportEvent::with('church', 'tasks', 'remover:id,name')
                ->when($show === 'current', fn ($q) => $q->whereDate('ends_on', '>=', today()->toDateString()))
                ->when($show === 'finished', fn ($q) => $q->whereDate('ends_on', '<', today()->toDateString()))
                ->when($show === 'removed', fn ($q) => $q->onlyTrashed())
                ->when($show === 'all', fn ($q) => $q->withTrashed())
                ->withCount(['completions as finished_count' => fn ($q) => $q->where('status', 'Approved'),
                    'completions as waiting_count' => fn ($q) => $q->where(fn ($w) => $w->where('status', 'Pending')
                        ->orWhere(fn ($w) => $w->where('status', 'Approved')->whereNull('reviewed_at')))])
                ->orderByDesc('starts_on')->orderByDesc('id')->get(),
            'quests'   => PassportQuest::orderBy('sort_order')->orderBy('id')->get(),
            // Sunday Mass check-ins with their photo, newest first.
            // Filter by church and by whether someone has looked at the photo.
            'masses'   => $tab === 'mass' && \App\Support\StampLedger::ready()
                ? \App\Models\CardStamp::with('user:id,name,email', 'church:id,name', 'schedule')->where('source', 'mass')
                    ->when($request->integer('church'), fn ($q, $id) => $q->where('church_id', $id))
                    ->when($request->query('show', 'waiting') === 'waiting', fn ($q) => $q->whereNull('reviewed_at')->whereNull('revoked_at'))
                    ->when($request->query('show') === 'record', fn ($q) => $q->whereRaw('1 = 0'))
                    ->when($request->query('show') === 'removed', fn ($q) => $q->whereNotNull('revoked_at'))
                    ->latest('earned_at')->paginate(24)->withQueryString()
                : null,
            // The record: a summary for a period, and every check-in.
            'massRange' => $massRange = array_key_exists((string) $request->query('range'), \App\Support\MassRecord::RANGES) ? (string) $request->query('range') : '30',
            'massSummary' => $tab === 'mass' && \App\Support\StampLedger::ready()
                ? \App\Support\MassRecord::summary($massRange, $request->integer('church') ?: null) : null,
            'massCheckins' => $tab === 'mass' && $request->query('show') === 'record' && \Illuminate\Support\Facades\Schema::hasTable('mass_checkins')
                ? \App\Support\MassRecord::checkins($massRange, $request->integer('church') ?: null)->with('stamp')->paginate(30)->withQueryString()
                : null,
            'massWaiting' => \App\Support\StampLedger::ready()
                ? \App\Models\CardStamp::where('source', 'mass')->whereNull('reviewed_at')->whereNull('revoked_at')->count() : 0,
            // Every card stamp, newest first, for the Stamps tab; filter by pilgrim.
            'stamps'   => $tab === 'stamps' && $ledger
                ? \App\Models\CardStamp::with('user:id,name,email')
                    ->when(trim((string) $request->query('q')), fn ($q, $term) => $q->whereHas('user', fn ($u) => $u
                        ->where('email', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')))
                    ->when($request->query('source'), fn ($q, $src) => $q->where('source', $src))
                    ->latest('earned_at')->latest('id')->paginate(30)->withQueryString()
                : null,
            'eventsWaiting' => PassportEvents::toCheck()->count(),
            // Finished itineraries and Visita Iglesia, with the stamps each gave.
            'trips'    => $tab === 'trips' ? $this->finishedTrips($request) : null,
            // Visit photos, newest first: search by pilgrim, filter by church.
            'photos'   => $tab === 'photos'
                ? \App\Models\PassportBadge::with(['church:id,name', 'user:id,name,email'])->whereNotNull('photo_url')
                    ->when(trim((string) $request->query('q')), fn ($q, $term) => $q->whereHas('user', fn ($u) => $u
                        ->where('email', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%')))
                    ->when((int) $request->query('church'), fn ($q, $id) => $q->where('church_id', $id))
                    ->latest('completed_at')->latest('id')->paginate(24)->withQueryString()
                : null,
            'churches' => Church::active()->orderBy('name')->get(['id', 'name', 'municipality', 'location']),
            'summary'  => [
                'stamps'  => $ledger ? \App\Models\CardStamp::kept()->count() : 0,
                'waiting' => PassportEvents::toCheck()->count()
                    + ($ledger ? \App\Models\CardStamp::where('source', 'mass')->whereNull('reviewed_at')->whereNull('revoked_at')->count() : 0),
                'running' => PassportEvent::running()->count(),
                'done'    => PassportEventCompletion::where('status', 'Approved')->count(),
            ],
        ]);
    }

    /* ── Events ─────────────────────────────────────────────────────────── */

    private function eventRules(): array
    {
        return [
            'title'               => ['required', 'string', 'max:120'],
            'kind'                => ['nullable', 'in:event,feast,novena'],
            'nights'              => ['nullable', 'integer', 'min:2', 'max:31', 'required_if:kind,novena'],
            'every_night'         => ['nullable', 'boolean'],
            'municipality'        => ['nullable', 'string', 'max:120', 'required_if:kind,feast'],
            'description'         => ['nullable', 'string', 'max:1500'],
            'starts_on'           => ['required', 'date'],
            'ends_on'             => ['required', 'date', 'after_or_equal:starts_on'],
            'church_id'           => ['nullable', 'integer', 'exists:churches,id'],
            'reward_type'         => ['nullable', 'in:'.implode(',', StampReward::TYPES)],
            'reward_value'        => ['nullable', 'integer', 'min:0', 'max:90'],
            'stamps'              => ['required', 'integer', 'min:1', 'max:7'],
            'is_active'           => ['nullable', 'boolean'],
            'announce'            => ['nullable', 'boolean'],
            'tasks'               => ['required_unless:kind,novena', 'array', 'min:1', 'max:12'],
            'tasks.*.id'          => ['nullable', 'integer'],
            'tasks.*.title'       => ['required', 'string', 'max:120'],
            'tasks.*.description' => ['nullable', 'string', 'max:500'],
            'tasks.*.needs_photo' => ['nullable', 'boolean'],
            'tasks.*.icon'        => ['nullable', 'string', 'in:'.implode(',', \App\Support\QuestArt::keys())],
        ];
    }

    private function eventMessages(): array
    {
        return [
            'tasks.required_unless'  => 'Add at least one task.',
            'nights.required_if'     => 'Say how many nights of Mass finish the novena.',
            'tasks.*.title.required' => 'Every task needs a name.',
            'ends_on.after_or_equal' => 'The event cannot end before it starts.',
            'municipality.required_if' => 'Choose the town whose feast day this is.',
        ];
    }

    public function storeEvent(Request $request): RedirectResponse
    {
        $data = $request->validate($this->eventRules(), $this->eventMessages());
        $this->checkNights($data);
        $event = DB::transaction(fn () => $this->saveEvent(new PassportEvent, $data, $request));

        $told = $request->boolean('announce') && $event->isRunning() ? PassportEvents::announce($event) : 0;

        return redirect()->route('admin.passport')->with('success',
            'Created "'.$event->title.'".'.($told ? ' '.$told.' pilgrims were told in the bell.' : ''));
    }

    public function updateEvent(Request $request, PassportEvent $event): RedirectResponse
    {
        $data = $request->validate($this->eventRules(), $this->eventMessages());
        $this->checkNights($data);
        DB::transaction(fn () => $this->saveEvent($event, $data, $request));

        $told = $request->boolean('announce') && $event->isRunning() ? PassportEvents::announce($event) : 0;

        return redirect()->route('admin.passport')->with('success',
            'Saved "'.$event->title.'".'.($told ? ' '.$told.' pilgrims were told in the bell.' : ''));
    }

    /**
     * Remove an event: pilgrims no longer see it, but it stays on record
     * (Removed) with its tasks, pilgrims, photos and stamps, and can be
     * restored. Nothing pilgrims earned is taken back.
     */
    public function destroyEvent(Request $request, PassportEvent $event): RedirectResponse
    {
        $event->forceFill(['deleted_by' => $request->user()->id])->save();
        $event->delete();

        return redirect()->route('admin.passport', ['events' => 'removed'])->with('success',
            'Removed "'.$event->title.'". Pilgrims no longer see it. It stays here under Removed, with its pilgrims and stamps, and can be restored.');
    }

    /**
     * Only an administrator's choice, and only for a removed event: erase it
     * with its tasks and pilgrims' progress. Nothing is ever erased on its
     * own. Stamps and rewards already earned stay.
     */
    public function forceDestroyEvent(PassportEvent $event): RedirectResponse
    {
        abort_unless($event->trashed(), 404);
        $title = $event->title;
        \App\Models\PassportBadge::whereIn('badge', $event->tasks->map->key())->delete();
        $event->forceDelete();

        return redirect()->route('admin.passport', ['events' => 'removed'])->with('success', 'Deleted "'.$title.'" for good. Stamps and rewards already earned stay.');
    }

    public function restoreEvent(PassportEvent $event): RedirectResponse
    {
        $event->restore();
        $event->forceFill(['deleted_by' => null])->save();

        return redirect()->route('admin.passport', ['events' => $event->phase()])->with('success', 'Restored "'.$event->title.'".');
    }

    /** A novena cannot need more nights than its dates hold. */
    private function checkNights(array $data): void
    {
        if (($data['kind'] ?? null) !== 'novena') {
            return;
        }
        $days = \Illuminate\Support\Carbon::parse($data['starts_on'])->diffInDays(\Illuminate\Support\Carbon::parse($data['ends_on'])) + 1;
        if ((int) $data['nights'] > $days) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'nights' => 'The dates hold only '.(int) $days.' '.\Illuminate\Support\Str::plural('night', (int) $days).'. Make the dates longer or ask for fewer nights.',
            ]);
        }
    }

    private function saveEvent(PassportEvent $event, array $data, Request $request): PassportEvent
    {
        $kind = in_array($data['kind'] ?? 'event', ['feast', 'novena'], true) ? $data['kind'] : 'event';
        $event->fill([
            'title'        => $data['title'],
            'kind'         => $kind,
            'nights'       => $kind === 'novena' ? (int) $data['nights'] : null,
            'every_night'  => $kind === 'novena' ? $request->boolean('every_night') : true,
            'municipality' => ($data['kind'] ?? 'event') === 'feast' ? trim((string) ($data['municipality'] ?? '')) ?: null : null,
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
        // A novena has no tasks: its nights of Mass are the tasks.
        $keep = [];
        foreach ($kind === 'novena' ? [] : array_values($data['tasks'] ?? []) as $i => $t) {
            $task = ! empty($t['id']) ? $event->tasks()->find($t['id']) : null;
            $task ??= $event->tasks()->make();
            $task->fill([
                'title'       => $t['title'],
                'description' => $t['description'] ?? null,
                'needs_photo' => filter_var($t['needs_photo'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'icon'        => ($t['icon'] ?? null) ?: null,
                'sort_order'  => $i,
            ])->save();
            $keep[] = $task->id;
        }

        $gone = $event->tasks()->whereNotIn('id', $keep)->get();
        \App\Models\PassportBadge::whereIn('badge', $gone->map->key())->delete();
        $event->tasks()->whereNotIn('id', $keep)->delete();

        return $event;
    }

    /* ── Built-in visit quests ───────────────────────────────────────────── */

    /**
     * Pray, Light a candle, Find the highlight, Take a photo: show or hide,
     * rename, and whether each counts for the trip's 2 stamps. A name left
     * blank uses the built-in, translated one.
     */
    /** The Mass check-in record as a spreadsheet (CSV), for a period and church. */
    public function massRecordCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $range = array_key_exists((string) $request->query('range'), \App\Support\MassRecord::RANGES) ? (string) $request->query('range') : '30';
        $rows = \App\Support\MassRecord::checkins($range, $request->integer('church') ?: null)->with('stamp')->get();
        $tz = config('app.timezone');

        return response()->streamDownload(function () use ($rows, $tz) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Pilgrim', 'Email', 'Church', 'Mass starts', 'Mass ends', 'Checked in', 'Collected', 'Status']);
            foreach ($rows as $c) {
                fputcsv($out, [
                    $c->user->name ?? 'Deleted user', $c->user->email ?? '', $c->church->name ?? '',
                    $c->starts_at->timezone($tz)->format('Y-m-d H:i'), $c->ends_at->timezone($tz)->format('Y-m-d H:i'),
                    $c->checked_in_at->timezone($tz)->format('Y-m-d H:i'), $c->collected_at?->timezone($tz)->format('Y-m-d H:i') ?? '',
                    \App\Support\MassRecord::status($c, $c->stamp)[0],
                ]);
            }
            fclose($out);
        }, 'giya-mass-checkins-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** "Be at the church" on or off (off for a demo away from the churches). */
    public function updatePlace(Request $request): RedirectResponse
    {
        $on = $request->boolean('on');
        \App\Support\Presence::set($on);

        return redirect()->route('admin.passport', ['view' => 'quests'])->with('success', $on
            ? 'Pilgrims must be at the church again for visit quests, Mass check-in and church badges.'
            : 'Location check is off. Visit quests, Mass check-in and church badges work from anywhere.');
    }

    public function updateBuiltIn(Request $request, string $key): RedirectResponse
    {
        abort_unless(in_array($key, \App\Support\QuestSetup::BUILT_IN, true), 404);
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:80'],
            'sub'   => ['nullable', 'string', 'max:160'],
        ]);
        $on = $request->boolean('on');

        // Pilgrims need at least one quest to mark a church visited.
        $others = collect(\App\Support\QuestSetup::builtIn())->except($key)->where('on', true)->count()
            + \App\Support\QuestSetup::extras()->count();
        if (! $on && $others === 0) {
            return back()->withErrors(['on' => 'Keep at least one quest shown: pilgrims need one to mark a church visited.']);
        }

        \App\Support\QuestSetup::saveBuiltIn($key, [
            'on'     => $on,
            'stamps' => $on && $request->boolean('stamps'),
            'title'  => trim((string) ($data['title'] ?? '')) ?: null,
            'sub'    => trim((string) ($data['sub'] ?? '')) ?: null,
        ]);

        return redirect()->route('admin.passport', ['view' => 'quests'])->with('success', 'Saved "'.\App\Support\QuestSetup::name($key).'".');
    }

    /* ── An event's pilgrims ────────────────────────────────────────────── */

    /**
     * Everyone taking part in one event: tasks done (with photos), and where
     * they stand. Those waiting are approved (their stamps now) or rejected
     * with a note they see.
     */
    public function participants(Request $request, PassportEvent $event): View
    {
        $event->load('tasks', 'church');
        $keys = $event->tasks->map->key();
        $badges = \App\Models\PassportBadge::with('church:id,name')->whereIn('badge', $keys)->get()->groupBy('user_id');
        $done = PassportEventCompletion::where('event_id', $event->id)->get()->keyBy('user_id');
        // A novena: everyone who heard Mass within its dates (at its church, if set).
        $massGoers = $event->isNovena()
            ? \App\Models\CardStamp::kept()->where('source', 'mass')
                ->whereBetween('earned_at', [$event->starts_on->copy()->startOfDay(), $event->ends_on->copy()->endOfDay()])
                ->when($event->church_id, fn ($q) => $q->where('church_id', $event->church_id))
                ->distinct()->pluck('user_id')
            : collect();
        $users = \App\Models\User::whereIn('id', $badges->keys()->merge($done->keys())->merge($massGoers)->unique())->get(['id', 'name', 'email'])->keyBy('id');

        $toCheck = $done->filter(fn ($c) => $c->status === 'Pending' || ($c->status === 'Approved' && ! $c->reviewed_at && $event->needsReview()));
        $show = in_array($request->query('show'), ['waiting', 'all'], true) ? $request->query('show') : ($toCheck->isNotEmpty() ? 'waiting' : 'all');

        $rows = $users->map(function ($u) use ($badges, $done, $event) {
            $mine = $badges->get($u->id, collect())->keyBy('badge');
            $c = $done->get($u->id);
            $novena = $event->isNovena() ? PassportEvents::nights($u, $event) : null;

            return [
                'user'   => $u,
                'tasks'  => $event->tasks->map(fn ($t) => ['task' => $t, 'done' => $mine->get($t->key())]),
                'novena' => $novena,
                'got'    => $novena ? $novena['got'] : $mine->count(),
                'need'   => $novena ? $novena['need'] : $event->tasks->count(),
                'done'   => $c,
                // To check: stamps given, photos not looked at yet.
                'state'  => ! $c ? 'In progress'
                    : ($c->status === 'Approved' && ! $c->reviewed_at && $event->needsReview() ? 'To check' : $c->status),
                'last'   => $c?->completed_at ?? ($novena ? $novena['lit']->max('earned_at') : $mine->max('completed_at')),
            ];
        })
            ->when($show === 'waiting', fn ($r) => $r->whereIn('state', ['Pending', 'To check']))
            ->sortBy([fn ($a, $b) => (in_array($a['state'], ['Pending', 'To check'], true) ? 0 : 1) <=> (in_array($b['state'], ['Pending', 'To check'], true) ? 0 : 1),
                fn ($a, $b) => ($b['last']?->timestamp ?? 0) <=> ($a['last']?->timestamp ?? 0)])
            ->values();

        return view('admin.passport-pilgrims', [
            'event'   => $event,
            'rows'    => $rows,
            'show'    => $show,
            'counts'  => [
                'taking'   => $users->count(),
                'waiting'  => $toCheck->count(),
                'approved' => $done->where('status', 'Approved')->count(),
                'rejected' => $done->where('status', 'Rejected')->count(),
            ],
        ]);
    }

    /** Looked at the photos: nothing to change (or approve one still Pending). */
    public function approveCompletion(PassportEventCompletion $completion): RedirectResponse
    {
        PassportEvents::looksFine($completion, auth()->id());

        return back()->with('success', 'Marked as checked: '.($completion->user->name ?? 'the pilgrim').' keeps the stamps.');
    }

    /** Remove this pilgrim's stamps for the event, with a note they see. */
    public function rejectCompletion(Request $request, PassportEventCompletion $completion): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:300']], ['note.required' => 'Write why, so the pilgrim knows what to redo.']);
        PassportEvents::setStamps($completion, 0, $data['note'], auth()->id());

        return back()->with('success', 'Stamps removed. '.($completion->user->name ?? 'The pilgrim').' was told why.');
    }

    /** Change how many stamps this pilgrim keeps for the event. */
    public function changeCompletion(Request $request, PassportEventCompletion $completion): RedirectResponse
    {
        $data = $request->validate([
            'stamps' => ['required', 'integer', 'min:0', 'max:7'],
            'note'   => ['nullable', 'string', 'max:300', 'required_if:stamps,0'],
        ], ['note.required_if' => 'Write why, so the pilgrim knows what to redo.']);
        PassportEvents::setStamps($completion, (int) $data['stamps'], $data['note'] ?? null, auth()->id());

        return back()->with('success', ($completion->user->name ?? 'The pilgrim').' now has '.$data['stamps'].' '.\Illuminate\Support\Str::plural('stamp', (int) $data['stamps']).' for this event.');
    }

    /* ── Finished trips ──────────────────────────────────────────────────── */

    /**
     * Every finished itinerary or Visita Iglesia, newest first: who, the
     * churches, when, and the card stamps it gave (or why none).
     */
    private function finishedTrips(Request $request)
    {
        $page = \App\Models\Itinerary::withTrashed()->with(['user:id,name,email', 'itineraryType', 'stops.church:id,name'])
            ->where('status', 'Completed')
            ->when(trim((string) $request->query('q')), fn ($q, $term) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$term.'%')
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', '%'.$term.'%')->orWhere('name', 'like', '%'.$term.'%'))))
            ->when($request->query('type') === 'visita', fn ($q) => $q->whereHas('itineraryType', fn ($t) => $t->where('name', 'Visita Iglesia')))
            ->when($request->query('type') === 'custom', fn ($q) => $q->whereDoesntHave('itineraryType', fn ($t) => $t->where('name', 'Visita Iglesia')))
            ->latest('updated_at')->paginate(20)->withQueryString();

        $stamps = \App\Support\StampLedger::ready()
            ? \App\Models\CardStamp::where('source', 'trip')->whereIn('source_id', $page->pluck('id'))->get()->groupBy('source_id')
            : collect();

        $page->getCollection()->transform(function ($trip) use ($stamps) {
            $mine = $stamps->get($trip->id, collect());
            $trip->setAttribute('stamps_kept', $mine->whereNull('revoked_at')->values());
            $trip->setAttribute('stamps_removed', $mine->whereNotNull('revoked_at')->values());
            $trip->setAttribute('ledger', $mine->isEmpty() ? \App\Support\StampLedger::tripStatus($trip) : null);

            return $trip;
        });

        return $page;
    }

    /** Remove a finished trip's stamps, with the reason the pilgrim sees. */
    public function removeTripStamps(Request $request, int $trip): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => 'Write why, the pilgrim sees it.']);
        $kept = \App\Models\CardStamp::kept()->where('source', 'trip')->where('source_id', $trip)->get();
        foreach ($kept as $i => $stamp) {
            // One bell note for the pair.
            $i === 0
                ? \App\Support\StampLedger::revoke($stamp, $data['reason'], auth()->id())
                : $stamp->update(['revoked_at' => now(), 'revoked_reason' => $data['reason'], 'reviewed_at' => now(), 'changed_by' => auth()->id()]);
        }

        return back()->with('success', 'Removed '.$kept->count().' trip '.\Illuminate\Support\Str::plural('stamp', $kept->count()).'. The pilgrim was told why.');
    }

    /**
     * Set how many stamps a finished trip gives: past the weekly limit, or to
     * fix a fault. The pilgrim gets a note.
     */
    public function setTripStamps(Request $request, int $trip): RedirectResponse
    {
        $data = $request->validate([
            'stamps' => ['required', 'integer', 'min:0', 'max:7'],
            'reason' => ['nullable', 'string', 'max:200', 'required_if:stamps,0'],
        ], ['reason.required_if' => 'Write why, the pilgrim sees it.']);

        $itinerary = \App\Models\Itinerary::withTrashed()->with('user')->findOrFail($trip);
        abort_unless($itinerary->status === 'Completed', 422, 'Only a finished trip gives stamps.');
        $before = \App\Models\CardStamp::kept()->where('source', 'trip')->where('source_id', $trip)->count();
        $n = (int) $data['stamps'];

        \App\Support\StampLedger::setTrip($itinerary, $n, $data['reason'] ?? null, auth()->id());

        if ($n !== $before && $itinerary->user) {
            \App\Models\Notification::notify($itinerary->user_id, trans_choice('giya.ledger.trip_set_title', $n, ['trip' => $itinerary->name, 'count' => $n]), [
                'type'    => 'system',
                'message' => $data['reason'] ?? __('giya.ledger.trip_set_body'),
                'url'     => route('profile.stamps').'#stampHistory',
            ]);
        }

        return back()->with('success', '"'.$itinerary->name.'" now gives '.$n.' '.\Illuminate\Support\Str::plural('stamp', $n).'.');
    }

    /** Give a finished trip's removed stamps back. */
    public function restoreTripStamps(int $trip): RedirectResponse
    {
        $removed = \App\Models\CardStamp::where('source', 'trip')->where('source_id', $trip)->whereNotNull('revoked_at')->get();
        foreach ($removed as $stamp) {
            $stamp->update(['revoked_at' => null, 'revoked_reason' => null, 'changed_by' => auth()->id()]);
        }
        if ($first = $removed->first()) {
            \App\Support\StampCard::grant($first->user);
        }

        return back()->with('success', 'Gave back '.$removed->count().' trip '.\Illuminate\Support\Str::plural('stamp', $removed->count()).'.');
    }

    /* ── Visit photos ────────────────────────────────────────────────────── */

    /** Remove a visit photo that should not be shown; the pilgrim is told why. */
    public function removePhoto(Request $request, \App\Models\PassportBadge $photo): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']], ['reason.required' => 'Write why, the pilgrim sees it.']);
        abort_unless($photo->photo_url, 404);
        \App\Support\VisitPhotos::remove($photo, $data['reason'], auth()->id());

        return back()->with('success', 'Photo removed. '.($photo->user->name ?? 'The pilgrim').' was told why.');
    }

    /* ── Stamps by hand ─────────────────────────────────────────────────── */

    public function giveStamps(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'exists:devotees,email'],
            'count' => ['required', 'integer', 'min:1', 'max:7'],
            'note'  => ['required', 'string', 'max:300'],
        ], ['email.exists' => 'No pilgrim has that email.', 'note.required' => 'Write why, the pilgrim sees it.']);

        $user = \App\Models\User::where('email', $data['email'])->firstOrFail();
        $n = \App\Support\StampLedger::addByAdmin($user, (int) $data['count'], $data['note'], auth()->id());

        return redirect()->route('admin.passport', ['view' => 'stamps', 'q' => $user->email])
            ->with('success', 'Gave '.$n.' '.\Illuminate\Support\Str::plural('stamp', $n).' to '.$user->name.'.');
    }

    /** Remove any card stamp (trip, event, Mass or one given by hand), with the reason the pilgrim sees. */
    public function removeStamp(Request $request, \App\Models\CardStamp $stamp): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        abort_if($stamp->revoked_at, 422);
        \App\Support\StampLedger::revoke($stamp, $data['reason'], auth()->id());

        return back()->with('success', 'Stamp removed. The pilgrim was told why.');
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

        \App\Support\StampLedger::revoke($stamp, $data['reason'], auth()->id());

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
            'icon'        => ['nullable', 'string', 'in:'.implode(',', \App\Support\QuestArt::keys())],
            'is_required' => ['nullable', 'boolean'],
            'is_active'   => ['nullable', 'boolean'],
            'sort_order'  => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    public function storeQuest(Request $request): RedirectResponse
    {
        $quest = $this->fillQuest(new PassportQuest, $request->validate($this->questRules()), $request);

        return redirect()->route('admin.passport', ['view' => 'quests'])->with('success', 'Added "'.$quest->title.'". Pilgrims see it at every church on their trips.');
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
            'icon'        => $data['icon'] ?? null,
            'is_required' => $request->boolean('is_required'),
            'is_active'   => $request->boolean('is_active'),
            'sort_order'  => (int) ($data['sort_order'] ?? $quest->sort_order ?? 0),
        ])->save();

        return $quest;
    }
}
