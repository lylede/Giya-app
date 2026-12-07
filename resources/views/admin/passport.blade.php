@extends('layouts.admin')
@section('title', 'Passport')
@section('page-title', 'Pilgrim Passport')
@section('page-subtitle', 'Events and quests pilgrims collect stamps for')

@section('content')

<nav class="sm-tabs" aria-label="Passport views">
    <a href="{{ route('admin.passport') }}" @class(['sm-tab', 'is-on' => $tab === 'events'])><i class="bi bi-giya-candle"></i> Events</a>
    <a href="{{ route('admin.passport', ['view' => 'quests']) }}" @class(['sm-tab', 'is-on' => $tab === 'quests'])><i class="bi bi-giya-spires"></i> Quests for every church</a>
    <a href="{{ route('admin.passport', ['view' => 'mass']) }}" @class(['sm-tab', 'is-on' => $tab === 'mass'])><i class="bi bi-camera-fill"></i> Mass photos @if ($massWaiting)<b class="sm-tab-count">{{ $massWaiting }}</b>@endif</a>
</nav>

<div class="stat-row">
    <x-stat-tile icon="giya-spires" label="Church stamps given" :value="$summary['stamps']" tone="primary" />
    <x-stat-tile icon="giya-candle" label="Events running" :value="$summary['running']" tone="gold" />
    <x-stat-tile icon="giya-tally" label="Events finished by pilgrims" :value="$summary['done']" tone="green" />
</div>

@if ($tab === 'mass')
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Sunday Mass photos</h2>
                <p class="pl-sub">Each one gave a stamp at once. Mark it fine, or if the photo is not proof of Mass (a screenshot, a selfie at home), remove the stamp: the pilgrim is told your reason in the bell.</p>
            </div>
            <form method="GET" action="{{ route('admin.passport') }}" class="mp-filter">
                <input type="hidden" name="view" value="mass">
                <select name="show" class="giya-input is-compact" aria-label="Which photos" onchange="this.form.submit()">
                    @foreach (['waiting' => 'Waiting to be looked at', 'all' => 'All', 'removed' => 'Removed'] as $k => $l)
                        <option value="{{ $k }}" @selected(request('show', 'waiting') === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                {{-- Type to search for a church; empty shows every church. --}}
                @php $picked = $churches->firstWhere('id', request()->integer('church')); @endphp
                <input type="hidden" name="church" id="mpChurch" value="{{ $picked?->id }}">
                <input id="mpChurchName" class="giya-input is-compact" list="evChurches" autocomplete="off" aria-label="Church"
                       placeholder="Every church. Type to search"
                       value="{{ $picked ? $picked->name.' ('.\App\Services\RoutePlanner::townName((string) ($picked->municipality ?: $picked->location)).')' : '' }}">
            </form>
        </div>
        @if (! $masses || $masses->isEmpty())
            <x-empty-state icon="camera-fill" title="Nothing to look at" desc="Mass check-ins appear here when pilgrims check in at a Saturday or Sunday Mass with a photo." />
        @else
            <ul class="mp-grid">
                @foreach ($masses as $m)
                    <li @class(['mp-card', 'is-removed' => $m->revoked_at])>
                        <a href="{{ $m->photo() }}" target="_blank" rel="noopener"><img src="{{ $m->photo() }}" alt="Mass photo from {{ $m->user->name ?? 'a pilgrim' }}" loading="lazy"></a>
                        <div class="mp-body">
                            <b>{{ $m->user->name ?? 'Deleted user' }}</b>
                            <span>{{ $m->church->name ?? 'A church' }}</span>
                            <small>
                                Checked in {{ $m->earned_at?->timezone(config('app.timezone'))->format('D, M j, g:i A') }}
                                @if ($m->schedule?->start_time) · for the {{ \Illuminate\Support\Carbon::parse($m->schedule->start_time)->format('g:i A') }} Mass @endif
                            </small>
                            @if ($m->revoked_at)
                                <small class="mp-removed">Removed: {{ $m->revoked_reason }}</small>
                            @else
                                @if ($m->reviewed_at)
                                    <small class="mp-ok">Looked at {{ $m->reviewed_at->format('M j') }}</small>
                                @else
                                    <form method="POST" action="{{ route('admin.passport.mass.review', $m) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="btn btn-primary btn-sm mp-fine"><i class="bi bi-check-lg"></i> Looks fine</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.passport.mass.revoke', $m) }}" class="mp-form">
                                    @csrf @method('PATCH')
                                    <input name="reason" class="giya-input is-compact" maxlength="200" required placeholder="Why it is not proof" aria-label="Reason">
                                    <button type="submit" class="btn btn-outline btn-sm">Remove stamp</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3"><x-pagination :paginator="$masses" /></div>
        @endif
    </div>
@elseif ($tab === 'events')
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Events</h2>
                <p class="pl-sub">A photo scavenger hunt, a selfie with the priest: tasks done at a church within the dates. Finishing every task gives the event stamp, a note in the bell, and the reward if you set one.</p>
            </div>
            <div class="pe-new">
                <button type="button" class="btn btn-outline" data-preset="hunt"><i class="bi bi-camera-fill"></i> Scavenger hunt</button>
                <button type="button" class="btn btn-outline" data-preset="selfie"><i class="bi bi-giya-pilgrim"></i> Selfie with the priest</button>
                <button type="button" class="btn btn-primary" data-preset="blank"><i class="bi bi-plus-lg"></i> New event</button>
            </div>
        </div>

        @if ($events->isEmpty())
            <x-empty-state icon="giya-candle" title="No events yet" desc="Start with a scavenger hunt or a selfie with the priest above." />
        @else
            <div class="adm-scroller">
                <div>
                    <table class="giya-table">
                        <thead>
                            <tr><th>Event</th><th>Where</th><th>Dates</th><th>Tasks</th><th>Stamps</th><th>Reward</th><th>Finished</th><th>Status</th><th class="pl-actions-head">Actions</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($events as $e)
                                @php
                                    $status = ! $e->is_active ? ['Off', 'badge-brown']
                                        : ($e->isRunning() ? ['Running', 'badge-green']
                                        : ($e->starts_on->isFuture() ? ['Upcoming', 'badge-gold'] : ['Ended', 'badge-brown']));
                                    $payload = [
                                        'id' => $e->id, 'title' => $e->title, 'description' => $e->description,
                                        'starts_on' => $e->starts_on->toDateString(), 'ends_on' => $e->ends_on->toDateString(),
                                        'church_id' => $e->church_id, 'reward_type' => $e->reward_type, 'reward_value' => $e->reward_value,
                                        'is_active' => $e->is_active, 'stamps' => $e->stamps, 'url' => route('admin.passport.events.update', $e),
                                        'tasks' => $e->tasks->map(fn ($t) => ['id' => $t->id, 'title' => $t->title, 'description' => $t->description, 'needs_photo' => $t->needs_photo])->values(),
                                    ];
                                @endphp
                                <tr @class(['is-muted' => ! $e->is_active])>
                                    <td><div class="cell-strong">{{ $e->title }}</div>@if ($e->description)<div class="cell-small cell-muted">{{ \Illuminate\Support\Str::limit($e->description, 70) }}</div>@endif</td>
                                    <td class="cell-muted">{{ $e->church->name ?? 'Any church' }}</td>
                                    <td class="cell-small">{{ $e->starts_on->format('M j') }} to {{ $e->ends_on->format('M j, Y') }}</td>
                                    <td class="cell-small">{{ $e->tasks->count() }}</td>
                                    <td class="cell-small">{{ $e->stamps }}</td>
                                    <td class="cell-small">{{ $e->rewardLabel() ?? 'Stamps only' }}</td>
                                    <td class="cell-small">{{ $e->finished_count }}</td>
                                    <td><span class="badge {{ $status[1] }}">{{ $status[0] }}</span></td>
                                    <td>
                                        <div class="d-flex gap-1 justify-content-end">
                                            <button type="button" class="icon-btn" title="Edit" aria-label="Edit {{ $e->title }}" data-event="{{ json_encode($payload) }}">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <form method="POST" action="{{ route('admin.passport.events.destroy', $e) }}"
                                                  data-confirm-title="Delete {{ $e->title }}?"
                                                  data-confirm="Pilgrims' progress on it goes too. Rewards already given stay."
                                                  data-confirm-ok="Delete event">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="icon-btn is-danger" title="Delete"><i class="bi bi-trash3"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@else
    <div class="card adm-panel">
        <div class="pl-head">
            <div>
                <h2 class="dm-panel-title">Quests for every church</h2>
                <p class="pl-sub">These appear on every church's passport page, after the standard four (Say a prayer, Light a candle, Find the highlight, Take a photo). A required one must be done before any church's stamp. A single church's own badges are in Destinations, Passport tab.</p>
            </div>
            <button type="button" class="btn btn-primary" data-quest="null"><i class="bi bi-plus-lg"></i> Add quest</button>
        </div>

        @if ($quests->isEmpty())
            <x-empty-state icon="giya-spires" title="No quests for every church yet" desc="For example: Greet the parish priest, or Read the church's history plaque." />
        @else
            <div class="adm-scroller">
                <div>
                    <table class="giya-table">
                        <thead><tr><th>Quest</th><th>Proof</th><th>For the stamp</th><th>Shown</th><th class="pl-actions-head">Actions</th></tr></thead>
                        <tbody>
                            @foreach ($quests as $q)
                                @php
                                    $payload = ['id' => $q->id, 'title' => $q->title, 'description' => $q->description, 'needs_photo' => $q->needs_photo,
                                        'is_required' => $q->is_required, 'is_active' => $q->is_active, 'sort_order' => $q->sort_order,
                                        'url' => route('admin.passport.quests.update', $q)];
                                @endphp
                                <tr @class(['is-muted' => ! $q->is_active])>
                                    <td><div class="cell-strong">{{ $q->title }}</div>@if ($q->description)<div class="cell-small cell-muted">{{ $q->description }}</div>@endif</td>
                                    <td class="cell-small">{{ $q->needs_photo ? 'A photo' : 'A tap at the church' }}</td>
                                    <td><span @class(['badge', 'badge-green' => $q->is_required, 'badge-brown' => ! $q->is_required])>{{ $q->is_required ? 'Required' : 'Optional' }}</span></td>
                                    <td class="cell-small">{{ $q->is_active ? 'Yes' : 'Hidden' }}</td>
                                    <td>
                                        <div class="d-flex gap-1 justify-content-end">
                                            <button type="button" class="icon-btn" title="Edit" aria-label="Edit {{ $q->title }}" data-quest="{{ json_encode($payload) }}"><i class="bi bi-pencil-square"></i></button>
                                            <form method="POST" action="{{ route('admin.passport.quests.destroy', $q) }}"
                                                  data-confirm-title="Remove {{ $q->title }}?" data-confirm="It leaves every church's page. Stamps already given stay." data-confirm-ok="Remove">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="icon-btn is-danger" title="Remove"><i class="bi bi-trash3"></i></button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endif

{{-- Add or edit an event. --}}
<div class="modal" id="eventModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog is-wide">
        <div class="modal-content dm-form-modal">
            <div class="modal-title"><i class="bi bi-giya-candle"></i> <span id="evTitle">New event</span></div>
            <form method="POST" id="evForm" action="{{ route('admin.passport.events.store') }}" data-store="{{ route('admin.passport.events.store') }}">
                @csrf
                <input type="hidden" name="_method" id="evMethod" value="POST">
                <div class="dm-row">
                    <div class="field is-full">
                        <label class="dm-label" for="evName">Name</label>
                        <input id="evName" name="title" class="giya-input" maxlength="120" required placeholder="Sinulog photo scavenger hunt">
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field is-full">
                        <label class="dm-label" for="evDesc">What pilgrims do</label>
                        <textarea id="evDesc" name="description" class="giya-input" rows="2" maxlength="1500"></textarea>
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field">
                        <label class="dm-label" for="evStart">Starts</label>
                        <input id="evStart" type="date" name="starts_on" class="giya-input" required>
                    </div>
                    <div class="field">
                        <label class="dm-label" for="evEnd">Ends</label>
                        <input id="evEnd" type="date" name="ends_on" class="giya-input" required>
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field">
                        <label class="dm-label" for="evStamps">Stamps earned</label>
                        <input id="evStamps" type="number" name="stamps" class="giya-input" min="1" max="7" value="1" required>
                        <small class="dm-hint">On the 7-stamp card, for finishing every task.</small>
                    </div>
                    <div class="field">
                        {{-- Type to search: too many churches for a dropdown. The
                             town is in each name, as two parishes can share one. --}}
                        <label class="dm-label" for="evChurchName">Where</label>
                        <input id="evChurchName" class="giya-input" list="evChurches" autocomplete="off"
                               placeholder="Any church. Type to search for one">
                        <input type="hidden" name="church_id" id="evChurch">
                        <datalist id="evChurches">
                            @foreach ($churches as $c)
                                <option value="{{ $c->name }} ({{ \App\Services\RoutePlanner::townName((string) ($c->municipality ?: $c->location)) }})" data-id="{{ $c->id }}"></option>
                            @endforeach
                        </datalist>
                        <small class="dm-hint" id="evChurchHint">Leave empty for any church.</small>
                    </div>
                </div>
                <div class="dm-row">
                    <div class="field is-full">
                        <label class="dm-label" for="evReward">Extra reward (optional)</label>
                        <div class="pe-reward">
                            <select id="evReward" name="reward_type" class="giya-input">
                                <option value="">The stamp only</option>
                                <option value="itinerary">Extra free itineraries</option>
                                <option value="discount">Percent off Premium</option>
                                <option value="premium_week">1 week of Premium</option>
                                <option value="premium_month">1 month of Premium</option>
                            </select>
                            <input id="evRewardValue" type="number" name="reward_value" class="giya-input" min="0" max="90" value="3" aria-label="How many, or what percent">
                        </div>
                    </div>
                </div>

                <fieldset class="pe-tasks">
                    <legend class="dm-label">Tasks</legend>
                    <ol id="evTasks"></ol>
                    <button type="button" class="btn btn-outline btn-sm" id="evAddTask"><i class="bi bi-plus-lg"></i> Add task</button>
                </fieldset>

                <label class="pl-check"><input type="checkbox" name="is_active" id="evActive" value="1" checked> Show it to pilgrims</label>
                <label class="pl-check"><input type="checkbox" name="announce" id="evAnnounce" value="1"> Tell every pilgrim in the bell (if it is running)</label>
                @if ($errors->any())<p class="field-error">{{ $errors->first() }}</p>@endif

                <div class="modal-actions">
                    <button type="button" class="btn btn-outline is-grow" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary is-grow">Save event</button>
                </div>
            </form>
        </div>
    </div>
</div>

<template id="evTaskRow">
    <li class="pe-task">
        <input type="hidden" data-f="id">
        <input class="giya-input" data-f="title" maxlength="120" required placeholder="What to find or do">
        <input class="giya-input" data-f="description" maxlength="500" placeholder="A hint (optional)">
        <label class="pe-task-photo"><input type="checkbox" data-f="needs_photo" value="1" checked> Photo</label>
        <button type="button" class="icon-btn is-danger" data-remove-task aria-label="Remove task"><i class="bi bi-trash3"></i></button>
    </li>
</template>

{{-- Add or edit a quest for every church. --}}
<div class="modal" id="questModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content dm-form-modal">
            <div class="modal-title"><i class="bi bi-giya-spires"></i> <span id="qTitle">Add quest</span></div>
            <form method="POST" id="qForm" action="{{ route('admin.passport.quests.store') }}" data-store="{{ route('admin.passport.quests.store') }}">
                @csrf
                <input type="hidden" name="_method" id="qMethod" value="POST">
                <div class="field">
                    <label class="dm-label" for="qName">Quest</label>
                    <input id="qName" name="title" class="giya-input" maxlength="120" required placeholder="Greet the parish priest">
                </div>
                <div class="field">
                    <label class="dm-label" for="qDesc">What the pilgrim does</label>
                    <textarea id="qDesc" name="description" class="giya-input" rows="2" maxlength="1000"></textarea>
                </div>
                <div class="dm-bg-checks">
                    <label><input type="checkbox" name="needs_photo" value="1" id="qPhoto"> Needs a photo as proof</label>
                    <label><input type="checkbox" name="is_required" value="1" id="qRequired"> Required for every church's stamp</label>
                    <label><input type="checkbox" name="is_active" value="1" id="qActive" checked> Show it</label>
                </div>
                <div class="field dm-hl-order">
                    <label class="dm-label" for="qOrder">Order</label>
                    <input id="qOrder" type="number" name="sort_order" class="giya-input" min="0" max="999" value="0">
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-outline is-grow" data-modal-close>Cancel</button>
                    <button type="submit" class="btn btn-primary is-grow">Save quest</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const el = (id) => document.getElementById(id);
    const today = new Date().toISOString().slice(0, 10);
    const inDays = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);

    /* ── Events ── */
    const ev = el('evForm');
    const list = el('evTasks');
    const row = el('evTaskRow');

    function addTask(t) {
        const li = row.content.firstElementChild.cloneNode(true);
        const i = list.children.length;
        li.querySelectorAll('[data-f]').forEach(function (f) {
            f.name = 'tasks[' + i + '][' + f.dataset.f + ']';
            if (f.type === 'checkbox') f.checked = t ? !!t.needs_photo : true;
            else f.value = t && t[f.dataset.f] != null ? t[f.dataset.f] : '';
        });
        list.appendChild(li);
    }

    function renumber() {
        Array.from(list.children).forEach(function (li, i) {
            li.querySelectorAll('[data-f]').forEach(function (f) { f.name = 'tasks[' + i + '][' + f.dataset.f + ']'; });
        });
    }

    const PRESETS = {
        hunt: { title: 'Photo scavenger hunt', description: 'Find each of these around the church and take a photo of it.',
            tasks: [{ title: 'The church bell', needs_photo: true }, { title: 'The oldest image or statue', needs_photo: true }, { title: 'The holy water font', needs_photo: true }] },
        selfie: { title: 'Selfie with the priest', description: 'After Mass, greet the priest and take a selfie together.',
            tasks: [{ title: 'Selfie with the priest', description: 'Ask kindly after Mass.', needs_photo: true }] },
        blank: { title: '', description: '', tasks: [{ title: '', needs_photo: true }] },
    };

    function openEvent(e, preset) {
        const p = e || PRESETS[preset || 'blank'];
        ev.action = e ? e.url : ev.dataset.store;
        el('evMethod').value = e ? 'PUT' : 'POST';
        el('evTitle').textContent = e ? 'Edit ' + e.title : 'New event';
        el('evName').value = p.title || '';
        el('evDesc').value = p.description || '';
        el('evStart').value = e ? e.starts_on : today;
        el('evEnd').value = e ? e.ends_on : inDays(14);
        el('evChurch').value = e && e.church_id ? e.church_id : '';
        el('evChurchName').value = e && e.church_id ? (CHURCH_NAME[e.church_id] || '') : '';
        syncChurch();
        el('evReward').value = e && e.reward_type ? e.reward_type : '';
        el('evRewardValue').value = e ? e.reward_value : 3;
        el('evActive').checked = e ? !!e.is_active : true;
        el('evStamps').value = e ? (e.stamps || 1) : 1;
        el('evAnnounce').checked = !e;
        list.innerHTML = '';
        (p.tasks || []).forEach(addTask);
        syncReward();
        GiyaUI.Modal.open('eventModal');
        setTimeout(() => el('evName').focus(), 60);
    }

    /* Mass photos: pick a church by typing; empty shows every church. */
    if (el('mpChurchName')) {
        el('mpChurchName').addEventListener('change', function () {
            const typed = this.value.trim().toLowerCase();
            const id = typed === '' ? '' : (CHURCH_ID_ALL[typed] || null);
            if (id === null) return;   // not a church in the list yet
            el('mpChurch').value = id;
            this.form.submit();
        });
    }

    /* Where: the typed name must be one of the churches, or empty for any. */
    const CHURCH_ID = {}, CHURCH_NAME = {};
    const CHURCH_ID_ALL = CHURCH_ID;
    document.querySelectorAll('#evChurches option').forEach(function (o) {
        CHURCH_ID[o.value.toLowerCase()] = o.dataset.id;
        CHURCH_NAME[o.dataset.id] = o.value;
    });
    // While typing, only the id follows; the warning waits until they leave the box.
    function syncChurch(e) {
        const box = el('evChurchName');
        const typed = box.value.trim();
        const id = CHURCH_ID[typed.toLowerCase()] || '';
        el('evChurch').value = id;
        const bad = typed !== '' && !id && !(e && e.type === 'input');
        box.setCustomValidity(bad ? 'Choose a church from the list, or leave it empty for any church.' : '');
        el('evChurchHint').textContent = bad ? 'Choose a church from the list, or leave it empty for any church.'
            : (id ? 'Only at this church.' : 'Leave empty for any church.');
        el('evChurchHint').classList.toggle('is-error', bad);
    }
    if (el('evChurchName')) {
        el('evChurchName').addEventListener('input', syncChurch);
        el('evChurchName').addEventListener('change', syncChurch);
        el('evChurchName').addEventListener('blur', syncChurch);
        el('evForm').addEventListener('submit', function (e) {
            syncChurch();
            if (!el('evChurchName').checkValidity()) { e.preventDefault(); el('evChurchName').reportValidity(); }
        });
    }

    function syncReward() {
        const t = el('evReward').value;
        el('evRewardValue').hidden = !(t === 'itinerary' || t === 'discount');
        el('evRewardValue').min = t === 'discount' ? 5 : 1;
        if (t === 'discount' && +el('evRewardValue').value < 5) el('evRewardValue').value = 20;
    }

    if (ev) {
        el('evReward').addEventListener('change', syncReward);
        el('evAddTask').addEventListener('click', () => addTask(null));
        list.addEventListener('click', function (e) {
            const b = e.target.closest('[data-remove-task]');
            if (!b || list.children.length < 2) return;
            b.closest('li').remove();
            renumber();
        });
    }

    /* ── Quests for every church ── */
    const q = el('qForm');
    function openQuest(x) {
        q.action = x ? x.url : q.dataset.store;
        el('qMethod').value = x ? 'PUT' : 'POST';
        el('qTitle').textContent = x ? 'Edit ' + x.title : 'Add quest';
        el('qName').value = x ? x.title : '';
        el('qDesc').value = x ? (x.description || '') : '';
        el('qPhoto').checked = x ? !!x.needs_photo : false;
        el('qRequired').checked = x ? !!x.is_required : false;
        el('qActive').checked = x ? !!x.is_active : true;
        el('qOrder').value = x ? x.sort_order : 0;
        GiyaUI.Modal.open('questModal');
    }

    document.addEventListener('click', function (e) {
        const p = e.target.closest('[data-preset]');
        if (p) { openEvent(null, p.dataset.preset); return; }
        const b = e.target.closest('[data-event]');
        if (b) { openEvent(JSON.parse(b.dataset.event)); return; }
        const qq = e.target.closest('[data-quest]');
        if (qq) openQuest(JSON.parse(qq.dataset.quest));
    });
})();
</script>
@endpush
