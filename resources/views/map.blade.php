@extends('layouts.app')

@section('title', __('giya.nav.map'))

{{-- Scopes the phone layout (full-screen map, bottom sheet) to this page. --}}
@section('body-attr') data-page="map" @endsection

@push('head')
    <link rel="stylesheet" href="{{ asset('assets/css/leaflet.css') }}?v={{ filemtime(public_path('assets/css/leaflet.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/MarkerCluster.css') }}?v={{ filemtime(public_path('assets/css/MarkerCluster.css')) }}">
@endpush

@section('content')
@php
    /* Built here rather than inside @json(...): Blade matches a directive's
       brackets textually, and a multi-line array literal defeats that parser -
       the same trap the home page carries a note about.

       giya-leaflet.js is a plain script and cannot reach the translator, so
       the phrases it puts on screen are handed to it already translated. */
    $mapLabels = [
        'seeDetails' => __('giya.church.see_details'),
        'directions' => __('giya.church.directions'),
        'addToRoute' => __('giya.church.add_to_route'),
        'youAreHere' => __('giya.map.you_are_here'),
        'finding'    => __('giya.map.finding'),
        'noGeo'      => __('giya.map.no_geo'),
        'denied'     => __('giya.map.denied'),
        'noFix'      => __('giya.map.no_fix'),

        // Written by the engine when a Directions request comes back.
        'kmToRoads'  => __('giya.plan.km_roads_min_to', ['km' => ':km', 'name' => ':name', 'min' => ':min']),
    ];

    /* Whether the trip's details start open. ?plan= arrives that way, and so
       does a route handed over from a planner; so does a save the server sent
       back, wherever it was made from - the errors belong to that bar, and
       hiding it would hide them. Otherwise the bar is on the page but closed,
       and Plan Route opens it. */
    $openPlan = $planning || $errors->any();

    /* The phrases the page's own script writes, already translated. It counts
       things, so two of them are plural forms and go through trans_choice. */
    $mapStrings = [
        'results'        => trans_choice('giya.church.results', 2, ['count' => ':count']),
        'near_unlocated' => trans_choice('giya.map.near_unlocated', 2, ['count' => ':count']),
        'near_unsorted'  => __('giya.map.near_unsorted'),
        'none_within'    => __('giya.map.none_within', ['km' => ':km']),
        'within'         => trans_choice('giya.map.within', 2, ['count' => ':count', 'km' => ':km']),
        'select_route'   => __('giya.map.select_route', ['church' => ':church']),
        // Plural: "1 churches selected" is the kind of thing a panel notices.
        'selected'       => trans_choice('giya.map.selected', 2, ['count' => ':count']),
        'selected_one'   => trans_choice('giya.map.selected', 1, ['count' => ':count']),
        'selected_short' => __('giya.map.selected_short', ['count' => ':count']),
        'tray_show'      => __('giya.map.tray_show', ['count' => ':count']),
        'following'      => __('giya.map.following'),
        'add_another'    => __('giya.map.add_another'),
        'no_match'       => __('giya.map.no_match'),
        'town_focus'     => __('giya.map.town_focus', ['town' => ':town']),
        'major_only'     => __('giya.map.major_only'),
        'show_all'       => __('giya.map.show_all', ['count' => ':count']),
        'no_pin'         => __('giya.map.no_pin'),
        'see_details'    => __('giya.church.see_details'),
        'directions'     => __('giya.church.directions'),
        'add_to_route'   => __('giya.church.add_to_route'),
        'in_route'       => __('giya.map.in_route'),
        'close'          => __('giya.map.card_close'),
        'exit_full'      => __('giya.common.exit_full'),
        'fullscreen'     => __('giya.map.fullscreen'),
        'signin_title'   => __('giya.map.signin_title'),
        'signin_body'    => __('giya.map.signin_body', ['what' => ':what']),
        'sign_in'        => __('giya.nav.sign_in'),
        'not_now'        => __('giya.common.not_now'),
        'this_church'    => __('giya.map.this_church'),
        'act_directions' => __('giya.map.act_directions', ['church' => ':church']),
        'act_add'        => __('giya.map.act_add', ['church' => ':church']),
        'act_details'    => __('giya.map.act_details', ['church' => ':church']),
        'act_plan'       => __('giya.map.act_plan'),
        'pick_first'     => __('giya.map.pick_first'),
    ];

    /* Written when Plan Route opens the trip's details in place - so only sent
       when there is a closed bar to open. A guest has none, and a bar that is
       already open never opens again; in both cases these would put wording on
       the page that nothing can ever show, including a Custom heading on a
       Visita Iglesia trip. */
    // The name the trip details pop-up suggests, from the first church's town.
    if ($canPlan) {
        $mapStrings += [
            'default_name'       => __('giya.plan.default_name', ['town' => ':town']),
            'default_name_plain' => __('giya.plan.default_name_plain'),
        ];
    }

    if ($canPlan && ! $openPlan) {
        $mapStrings += [
            'custom_title'     => __('giya.plan.custom_title'),
            'plan_lead'        => __('giya.map.plan_lead'),
            'start_pilgrimage' => __('giya.plan.start'),
            'limit_title'      => __('giya.plan.limit_title'),
        ];
    }

    /* Typing "open" or "mass" filters, so the two toggle chips could go. The
       words are listed for all three languages at once rather than for the
       current one: a devotee reading Cebuano may still type "open", and one
       reading English may type "misa", and neither should come up empty. */
    $searchKeywords = [
        'open'   => ['open', 'now', 'abli', 'bukas', 'ablihan'],
        'masses' => ['mass', 'masses', 'misa', 'schedule', 'iskedyul'],
    ];

    /* The route a rejected save is carrying back. Built here rather than
       inside @json(...), because Blade matches that directive's brackets
       textually and a call with its own brackets defeats the parser - the
       same trap the home page carries a note about. */
    $rejectedStops = (string) old('stop_ids', '');

@endphp
<div style="max-width:1280px;margin:0 auto;padding:24px 20px 48px">

    <header class="mx-head">
        {{-- Only when picking churches for a Visita Iglesia route: it takes
             the chosen churches back to that planner (the link's ?stops= is
             kept up to date below). Without it a devotee who adjusted their
             churches here had no way back. Not a general back button. --}}
        @if ($openPlan && $isVisita)
            <x-back-link id="planBack" :href="route('plan.visita')" :label="__('giya.plan.back_visita')" />
        @endif
        <span class="eyebrow" id="mapEyebrow" @if ($openPlan) hidden @endif>{{ __('giya.map.eyebrow') }}</span>
        <h1 id="mapTitle">
            @if (! $openPlan) {{ __('giya.map.title') }}
            @elseif ($isVisita) {{ __('giya.plan.visita_title') }}
            @else {{ __('giya.plan.custom_title') }}
            @endif
        </h1>
        <p id="mapLead">{{ $openPlan ? __('giya.map.plan_lead') : __('giya.map.lead') }}</p>
    </header>

    @if ($canPlan)
        {{-- The trip's details, asked last. Churches go in the tray like a
             cart; Start pilgrimage opens this to name the trip and save it.
             Asking for a name before there is anything to name was the wrong
             order, and on a phone the form filled the whole sheet. Opens by
             itself only when a save came back with an error to show. --}}
        <div class="plan-modal" id="planModal" @unless ($errors->any()) hidden @endunless
             role="dialog" aria-modal="true" aria-labelledby="planModalTitle">
        <div class="plan-modal-box">
        <h2 class="plan-modal-title" id="planModalTitle">{{ __('giya.plan.name_trip') }}</h2>
        <p class="plan-modal-sub" id="planModalSub"></p>
        <form method="POST" action="{{ route('plan.store') }}" id="planForm" class="plan-modal-form">
            @csrf
            <input type="hidden" name="type" value="{{ $planType }}">
            <div id="planStops"></div>

            @if ($errors->any())
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-circle-fill"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            @endif

            <label class="plan-field">
                <span class="form-label-sm">{{ __('giya.plan.itinerary_name') }}</span>
                <input type="text" name="name" class="giya-input" required maxlength="200"
                       value="{{ old('name') }}" placeholder="{{ __('giya.plan.name_ph') }}">
            </label>

            <label class="plan-field">
                <span class="form-label-sm">{{ __('giya.plan.date') }}</span>
                <input type="date" name="scheduled_date" class="giya-input"
                       value="{{ old('scheduled_date') }}" min="{{ now()->toDateString() }}">
            </label>

            <label class="plan-field">
                <span class="form-label-sm">{{ __('giya.plan.notes') }}</span>
                <input type="text" name="notes" class="giya-input" maxlength="2000"
                       value="{{ old('notes') }}" placeholder="{{ __('giya.plan.notes_ph') }}">
            </label>
            <div class="plan-modal-actions">
                <button type="button" class="btn btn-ghost" data-plan-cancel>{{ __('giya.common.cancel') }}</button>
                <button type="button" class="btn btn-primary" id="planSave"
                        @if ($atLimit) disabled title="{{ __('giya.plan.limit_title') }}" @endif>
                    <i class="bi bi-giya-on-route"></i> {{ __('giya.plan.save_start') }}
                </button>
            </div>
            @if ($atLimit)
                <p class="plan-modal-limit">{{ __('giya.plan.limit_title') }}</p>
            @endif
        </form>
        </div>
        </div>
    @endif

    <div id="mapNote" class="map-note" style="display:none">
        <span id="mapNoteText"></span>
        <button type="button" class="map-note-close" aria-label="{{ __('giya.common.dismiss') }}">&times;</button>
    </div>

    <div class="map-grid">

        <aside class="map-sidebar card" id="mapSheet">

            {{-- Phones only: the grip of the bottom sheet. Drag it, or tap it
                 to step between peek, half and full. --}}
            <button type="button" class="mx-grab" id="sheetGrab" aria-label="{{ __('giya.map.sheet_toggle') }}">
                <span></span>
            </button>

            {{-- Phones only: the church that was tapped, in place of the list. --}}
            <section class="mx-card" id="churchCard" hidden aria-live="polite"></section>

            <div class="mx-controls">
                <h2 class="mx-title">{{ __('giya.map.explore') }}</h2>

                <label class="mx-search-field">
                    <i class="bi bi-search"></i>
                    <input type="search" id="mapSearch" placeholder="{{ __('giya.map.search_ph') }}"
                           aria-label="{{ __('giya.nav.search_label') }}">
                </label>

<div class="mx-chips" role="group" aria-label="{{ __('giya.map.filters') }}">
                    {{-- Major first: the map opens on the main church of each
                         town (and the shrines, basilica and cathedral) so it is
                         not crowded with every parish. Near comes second and
                         shows every church close by. Major is only offered
                         when some church carries the flag - an empty filter
                         teaches the devotee that the app is broken. --}}
                    @if ($hasMajors)
                        <button type="button" class="cat-chip" data-cat="Major">{{ __('giya.map.cat_major') }}</button>
                    @endif

                    <button type="button" class="cat-chip" data-cat="Near">{{ __('giya.church.near') }}</button>

                    {{-- Chapel and Heritage do not get a chip. The list comes
                         from MapController::CHIPS_HIDDEN so the reason lives in
                         one place rather than being repeated here. --}}
                    @foreach ($categories as $category)
                        {{-- data-cat stays the raw category, because the script
                             matches it against church.category. Only the label
                             is translated, and only "All" has one - the rest
                             are the church's own category name. Parish is folded
                             into Church because the app stores it as the same
                             destination type and we do not want a duplicate broad
                             filter. --}}
                        <button type="button" class="cat-chip" data-cat="{{ $category }}">{{ $category === 'All' ? __('giya.map.cat_all') : ($category === 'Church' ? __('giya.church.churches') : $category) }}</button>
                    @endforeach
                </div>
            </div>

            <div class="mx-list-head" id="listHeading">
                <span id="listCount">{{ __('giya.church.results', ['count' => count($markers)]) }}</span>
                {{-- The tray, tucked away to the right: tap or swipe left to bring it back. --}}
                <button type="button" id="trayTab" class="mx-tray-tab" hidden aria-controls="routeBox">
                    <i class="bi bi-giya-on-route"></i><b id="trayTabN">0</b><i class="bi bi-chevron-left"></i>
                </button>
            </div>
            {{-- The list is drawn by the script once the markers exist, so
                 until then it holds rows the size of the real ones. They
                 are replaced wholesale by the first render, which is why
                 nothing has to clear them. --}}
            <div id="churchList" class="mx-list">
                @for ($i = 0; $i < 4; $i++)
                    <div class="gs-row" aria-hidden="true">
                        <span class="gs gs-thumb"></span>
                        <span class="gs-row-body">
                            <span class="gs gs-line is-title" style="width:{{ [78, 64, 82, 70][$i] }}%"></span>
                            <span class="gs gs-line" style="width:{{ [46, 54, 40, 50][$i] }}%"></span>
                        </span>
                    </div>
                @endfor
            </div>

            {{-- Selection tray: rises from the bottom once churches are picked --}}
            <section id="routeBox" class="mx-tray" hidden aria-label="{{ __('giya.map.selected_aria') }}">
                <div class="mx-tray-head">
                    <span id="traySummary">{{ __('giya.map.selected_none') }}</span>
                    <span class="mx-tray-short"><i class="bi bi-giya-spires" aria-hidden="true"></i><b id="trayShort"></b></span>
                    <span id="routeDistance" class="mx-tray-distance"></span>
                </div>

                <ol id="routeStops" class="mx-tray-list"></ol>
                <p id="routeMode" class="route-mode"></p>

                <div class="mx-tray-actions">
                    {{-- Planning mode saves from here; browsing mode carries
                         the selection over to the planner, as it always did.
                         One button, because the tray only ever has one thing
                         worth doing with what is in it. --}}
                    <button type="button" id="btnDirections" class="btn btn-primary mx-plan"
                            @if ($openPlan && $atLimit) disabled title="{{ __('giya.plan.limit_title') }}" @endif>
                        {{-- Like checking out a cart: the trip's name is asked next. --}}
                        <i class="bi bi-giya-on-route"></i> {{ __('giya.plan.start') }}
                    </button>
                    <button type="button" id="btnClearRoute" class="btn btn-ghost btn-sm" aria-label="{{ __('giya.common.clear') }}">
                        <i class="bi bi-x-lg mx-clear-x" aria-hidden="true"></i><span class="mx-clear-text">{{ __('giya.common.clear') }}</span>
                    </button>
                </div>
            </section>
        </aside>

        <div class="giya-map-shell">
            <div class="giya-map-canvas" id="giyaMap"></div>

            {{-- Removed by the engine when Leaflet says the tiles are on
                 screen, so what the devotee sees while waiting is GIYA's
                 pin turning rather than a grey checkerboard. --}}
            <x-map-loading />

            <div class="map-tools">
                <button type="button" class="map-tool" id="btnFullscreen"
                        title="{{ __('giya.map.fullscreen') }}" aria-label="{{ __('giya.map.fullscreen') }}">
                    <i class="bi bi-arrows-fullscreen"></i>
                </button>

                <button type="button" class="map-tool" id="btnFitRoute" hidden
                        title="{{ __('giya.map.fit_route') }}" aria-label="{{ __('giya.map.fit_route') }}">
                    <i class="bi bi-giya-route"></i>
                </button>

                <button type="button" class="map-tool" id="btnLocate"
                        title="{{ __('giya.map.locate') }}" aria-label="{{ __('giya.map.locate') }}">
                    <i class="bi bi-geo-alt-fill"></i>
                </button>

                <div class="map-tool-pair">
                    <button type="button" class="map-tool" id="btnZoomIn"
                            title="{{ __('giya.map.zoom_in') }}" aria-label="{{ __('giya.map.zoom_in') }}">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                    <button type="button" class="map-tool" id="btnZoomOut"
                            title="{{ __('giya.map.zoom_out') }}" aria-label="{{ __('giya.map.zoom_out') }}">
                        <i class="bi bi-dash-lg"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@auth
    {{-- "You're at ...: marked as visited", with Undo (giya-arrive.js). --}}
    <div class="visit-toast" id="visitToast" hidden role="status" aria-live="polite">
        <span class="arrive-icon"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
        <div class="arrive-body">
            <strong>{{ __('giya.visit.marked') }}</strong>
            <span id="visitToastName"></span>
        </div>
        <button type="button" class="arrive-undo" id="visitToastUndo">{{ __('giya.visit.undo') }}</button>
    </div>
@endauth

{{-- The guided tour, once per account, after the map has loaded. --}}
{{-- The church list is a slide bar on a phone and a column on a computer. --}}
<x-tour name="map" wait-for=".giya-map-shell.is-map-ready" :steps="[
    ['.mx-search-field', 'search'],
    ['.mx-chips', 'chips', true],
    ['.giya-map-shell .giya-cluster, .giya-map-shell .giya-pin-wrap:not(:has(.giya-me))', 'pins'],
    ['#sheetGrab', 'sheet', true, '(max-width: 768px)'],
    ['#churchList', 'list', false, '(min-width: 769px)'],
    ['#churchList .mx-row-body', 'row'],
    ['#churchList [data-add]', 'add', true],
    ['#routeBox', 'tray'],
    ['#btnLocate', 'locate', true],
]" />
@endsection

@push('scripts')
<script src="{{ asset('assets/js/leaflet.js') }}?v={{ filemtime(public_path('assets/js/leaflet.js')) }}"></script>
<script src="{{ asset('assets/js/leaflet.markercluster.js') }}?v={{ filemtime(public_path('assets/js/leaflet.markercluster.js')) }}"></script>
<script src="{{ asset('assets/js/giya-leaflet.js') }}?v={{ filemtime(public_path('assets/js/giya-leaflet.js')) }}"></script>
@auth
<script src="{{ asset('assets/js/giya-arrive.js') }}?v={{ filemtime(public_path('assets/js/giya-arrive.js')) }}"></script>
@endauth
<script>
(function () {
    const churches = @json($markers);

    // Check in at any church the devotee stands at for a minute (signed in only).
    if (window.GiyaArrive) {
        window.GiyaArrive.init({
            churches: churches,
            visitedToday: @json($visitedToday),
            url: @json(route('visits.arrive')),
            csrf: document.querySelector('meta[name="csrf-token"]')?.content || ''
        });
    }

    /* Everyone may browse the map. Opening a church's own page - schedules,
       reviews, visit history - needs an account, so the list marks those links
       and explains before sending anyone to a login form. */
    const GUEST = @json(! auth()->check());

    /* The map doubles as the custom itinerary planner: the details bar above
       it is a real form, and once it is open the tray's button saves rather
       than handing the selection to another screen.

       At the free limit there is nothing to save, so the button says so
       instead of posting something the controller would only refuse. */
    const AT_LIMIT = @json($atLimit);

    /* Every phrase this script writes into the page, already translated.
       Placeholders are :name style, the same as Laravel's, so the strings in
       lang/ read the same whether PHP or JavaScript substitutes them. */
    const T = @json($mapStrings);

    function trans(key, values) {
        let out = T[key] || '';
        for (const k in (values || {})) out = out.split(':' + k).join(values[k]);
        return out;
    }

    /*
       Everything a guest cannot do yet goes through here, so the wording and
       the behaviour are the same wherever they hit it - the list, a marker
       popup, or the Plan Route button.

       `next` is where they are sent when they choose Sign in, and it is always
       the page they were trying to reach rather than /login. Those pages are
       behind auth, so the middleware records them as the intended page and
       returns the devotee there after signing in - which for Plan Route means
       arriving in the planner with the churches they had already picked.
    */
    function askToSignIn(what, next) {
        GiyaConfirm.ask({
            title:   trans('signin_title'),
            message: trans('signin_body', { what: what }),
            ok:      trans('sign_in'),
            cancel:  trans('not_now'),
            tone:    'primary',
            icon:    'person-plus-fill',
        }).then(function (ok) {
            if (ok && next) window.location.href = next;
        });

        return false;
    }

    /* Used for text as well as attributes: every church field below came
       from an admin form or an import file, and this page is public. */
    function escapeAttr(value) {
        return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/"/g, '&quot;')
                            .replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function churchName(id) {
        const match = churches.filter(function (c) { return c.id === id; })[0];
        return match ? match.name : trans('this_church');
    }

    function churchUrl(id) {
        const match = churches.filter(function (c) { return c.id === id; })[0];
        return match ? match.details : null;
    }

    /* A rotating reminder. It advances each time the devotee dismisses it, so
       it stays worth reading instead of becoming wallpaper, and it remembers
       where it left off between visits. */
    const REMINDERS = @json(array_values(__('giya.reminders')));

    let reminderIndex = Number(localStorage.getItem('giya_reminder') || 0) % REMINDERS.length;

    function showReminder() {
        showNote(REMINDERS[reminderIndex], 'info');
    }

    function nextReminder() {
        reminderIndex = (reminderIndex + 1) % REMINDERS.length;
        localStorage.setItem('giya_reminder', reminderIndex);
    }
    const note     = document.getElementById('mapNote');
    const listBox  = document.getElementById('churchList');
    const routeBox = document.getElementById('routeBox');

    /* Opens on Major - one main church per town - so 170-odd parishes do
       not bury the map. Without any major church, Near as before. */
    const HAS_MAJORS = @json($hasMajors);
    let category = HAS_MAJORS ? 'Major' : 'Near';

    /* ?church=<id> (View Map on a church's page) opens on that church's
       town instead of the whole of Cebu. Any chip or search goes back to
       the normal map. */
    const focusId = Number(new URLSearchParams(window.location.search).get('church')) || null;
    const focusChurch = focusId ? churches.filter(function (c) { return c.id === focusId; })[0] : null;
    let focusTown = focusChurch ? (focusChurch.town || null) : null;

    function leaveTownFocus() {
        if (!focusTown) return;
        focusTown = null;
        map.keepView(false);
        showNote('', 'clear');
    }
    // A search from the home page arrives as ?q= - start from it.
    let query = new URLSearchParams(window.location.search).get('q') || '';
    query = query.trim().toLowerCase();
    let distances = {};
    let nearbyIds = [];

    /* Near is a radius, not a count. Ten kilometres gives a slightly wider
       local area in Metro Cebu while still keeping the map focused and not
       city-wide. */
    const NEAR_KM = 10;

    /** Great-circle distance in kilometres. */
    function haversineKm(lat1, lng1, lat2, lng2) {
        const R = 6371;
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLng = (lng2 - lng1) * Math.PI / 180;
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }
    let hasLocation = false;

    function showNote(message, kind) {
        if (!message || kind === 'clear') { note.style.display = 'none'; return; }
        document.getElementById('mapNoteText').textContent = message;
        note.className = 'map-note' + (kind === 'error' ? ' is-error' : '');
        note.style.display = 'flex';
    }

    note.querySelector('.map-note-close').addEventListener('click', function () {
        note.style.display = 'none';
        nextReminder();
    });

    /* Directions and Add to route come from the marker popups, which the map
       engine builds. It asks this before either one runs. */
    if (GUEST) {
        GiyaLeaflet.requireAccess(function (action, id) {
            return askToSignIn(
                trans(action === 'directions' ? 'act_directions' : 'act_add',
                      { church: churchName(id) }),
                churchUrl(id)
            );
        });
    }

    /* Phones get the Google Maps shape: the map fills the screen, search and
       filters float on it, and the churches live in a bottom sheet. */
    const phone = window.matchMedia('(max-width: 768px)');

    /* The sheet grows and shrinks with the tray (the "cart"). onRoute can
       fire before the sheet is set up - a route handed over in the URL -
       hence the flag. */
    var sheetReady = false;
    function refitSheet() {
        if (sheetReady && phone.matches) setSheet(sheetState);
    }

    const map = GiyaLeaflet.browse({
        element: 'giyaMap',
        sheet: function () { return phone.matches; },
        churches: churches,

        labels: @json($mapLabels),

        /* A refused location is only an error if it left the devotee with
           nothing. Near falls back to the whole list, so when the prompt is
           denied - or the browser never asks, which is what happens over
           plain http from a phone - we say what is missing instead of
           throwing a red banner at a screenful of churches. */
        onStatus: function (message, kind) {
            if (kind === 'error' && category === 'Near') {
                hasLocation = false;
                distances = {};
                nearbyIds = [];
                renderList();
                showNote(trans('near_unsorted'), 'info');
                return;
            }
            showNote(message, kind);
        },
        onFallback: function () {
            // Offline tiles are a deployment concern, not something a devotee
            // can act on. The map works either way, so say nothing.
        },
onLocated: function (me) {
            // Location is allowed now, so start watching for church check-ins.
            if (window.GiyaArrive) window.GiyaArrive.start();

            /* Distance to EVERY church, not just the handful the map returns
               as "nearest". Near is a radius, so it needs them all - otherwise
               a church 200 m away is excluded because it fell outside an
               arbitrary top-eight. */
            distances = {};
            hasLocation = true;

            churches.forEach(function (c) {
                if (c.lat == null || c.lng == null) return;   // listed, but not on the map
                distances[c.id] = haversineKm(me.lat, me.lng, c.lat, c.lng);
            });

            nearbyIds = churches
                .filter(function (c) { return distances[c.id] <= NEAR_KM; })
                .map(function (c) { return c.id; });

            renderList();

            // The count only describes Near; on Major it would mislabel the list.
            if (category === 'Near') showNote(nearbyIds.length
                ? trans('within', { count: nearbyIds.length, km: NEAR_KM })
                : trans('none_within', { km: NEAR_KM }), 'info');
        },
        onSelect: function (id) {
            if (phone.matches) { showCard(id, false); return; }

            const row = listBox.querySelector('article[data-church="' + id + '"]');
            if (!row) return;

            /* Mark the church in the list, but never move the page. On a
               phone the list sits under the map, so scrolling to it carried
               the devotee away from the popup they had just opened. Only a
               list that scrolls on its own (beside the map on a computer)
               is scrolled, inside itself. */
            listBox.querySelectorAll('.mx-row.is-focus').forEach(function (r) { r.classList.remove('is-focus'); });
            row.classList.add('is-focus');

            if (listBox.scrollHeight > listBox.clientHeight + 4) {
                listBox.scrollTo({
                    top: listBox.scrollTop + row.getBoundingClientRect().top - listBox.getBoundingClientRect().top
                         - (listBox.clientHeight - row.offsetHeight) / 2,
                    behavior: 'smooth'
                });
            }
        },
        onRoute: function (stops, totalKm, meta) {
            const wrap = document.getElementById('routeStops');
            const note = document.getElementById('routeMode');
            document.getElementById('btnClearRoute').style.display = stops.length ? '' : 'none';
            // Adding a church leaves the map alone, so this is how to see the whole trip.
            document.getElementById('btnFitRoute').hidden = stops.length < 2;

            // Redraw the list BEFORE returning, or the last tick stays filled
            // even though nothing is selected any more.
            if (!stops.length) {
                routeBox.hidden = true;
                if (window.GiyaTrayTuck) window.GiyaTrayTuck.count(0);
                rememberRoute([]);
                renderList();
                refitSheet();
                return;
            }

            routeBox.hidden = false;
            setTimeout(refitSheet, 0);   // after the tray has its new rows

            /* The way back keeps the route. A devotee who drops a church here
               and then returns to the planner they came from should find the
               six they have, not the seven they arrived with. */
            rememberRoute(stops);

            document.getElementById('traySummary').textContent =
                trans(stops.length === 1 ? 'selected_one' : 'selected', { count: stops.length });
            document.getElementById('routeDistance').textContent =
                stops.length < 2 ? '' : totalKm.toFixed(1) + ' km';
            // Phones: a church and the count ("4"), so the distance and Start fit on one line.
            document.getElementById('trayShort').textContent = stops.length;
            document.querySelector('#routeBox .mx-tray-head').setAttribute('aria-label',
                trans('selected_short', { count: stops.length }) + (stops.length > 1 ? ', ' + totalKm.toFixed(1) + ' km' : ''));
            if (window.GiyaTrayTuck) window.GiyaTrayTuck.count(stops.length);

            meta = meta || {};

            if (meta.mode === 'road') {
                note.textContent = trans('following') +
                    (meta.minutes ? ' \u00b7 about ' + meta.minutes + ' min by car' : '');
                note.className = 'route-mode is-road';
            } else if (stops.length < 2) {
                note.textContent = trans('add_another');
                note.className = 'route-mode';
            } else if (meta.pending) {
                note.textContent = 'Straight-line estimate, checking roads\u2026';
                note.className = 'route-mode';
            } else {
                const why = {
                    no_key:   'no routing key configured',
                    quota:    'daily routing limit reached',
                    offline:  'no connection',
                    upstream: 'routing service unavailable',
                    empty:    'no road route found'
                }[meta.reason] || 'roads unavailable';

                note.textContent = 'Straight-line distance: ' + why;
                note.className = 'route-mode is-direct';
            }
            wrap.innerHTML = stops.map(function (s, i) {
                return '<li class="mx-tray-item">' +
                    '<span class="mx-tray-n">' + (i + 1) + '.</span>' +
                    '<span class="mx-tray-name">' + escapeAttr(s.name) + '</span>' +
                    '<button type="button" class="mx-stop-drop" data-drop="' + s.id + '" ' +
                            'aria-label="Remove ' + escapeAttr(s.name) + '">&times;</button>' +
                '</li>';
            }).join('');

            renderList();

            // Plan Route carries the selection into the planner - see below.
        }
    });

/**
     * Search across name, location, category - and the words the chips used to
     * stand for.
     *
     * "open now" and "mass" were toggles taking permanent space for something
     * asked occasionally. Typing them is one action instead of finding and
     * pressing a chip, and it combines: "open basilica" narrows twice.
     *
     * The keywords are listed per language rather than hardcoded in English,
     * so a devotee reading Cebuano can type "bukas" or "misa" and a devotee
     * reading English can type "open" or "mass" - and either works whichever
     * language the interface happens to be in, because all three lists are
     * loaded at once.
     */
    const KEYWORDS = @json($searchKeywords);
    const FALLBACK_CATEGORIES = ['Basilica', 'Shrine', 'Church'];
    const MAJOR_CATEGORIES = ['Basilica', 'Cathedral', 'Shrine'];
    const FALLBACK_LIMIT = 12;

    function normalizeCategory(cat) {
        if (!cat) return cat;
        if (cat === 'Parish' || cat === 'Parishes') return 'Church';
        if (cat.toLowerCase().indexOf('shrine') !== -1) return 'Shrine';
        return cat;
    }

    function matchesQuery(c) {
        if (!query) return true;

        const words = query.split(/\s+/).filter(Boolean);
        const haystack = (c.name + ' ' + (c.location || '') + ' ' + (c.address || '') + ' ' + (c.town || '') + ' ' + (c.category || '')).toLowerCase();

        return words.every(function (w) {
            if (KEYWORDS.open.indexOf(w) !== -1)   return c.open;
            if (KEYWORDS.masses.indexOf(w) !== -1) return c.masses;
            return haystack.indexOf(w) !== -1;
        });
    }

    function filtered() {
        const normalizedCategory = normalizeCategory(category);
        // A town search shows all of its churches, regardless of the selected chip.
        const townQuery = query.trim().toLowerCase();
        if (townQuery && churches.some(c => (c.town || '').trim().toLowerCase() === townQuery)) {
            return churches.filter(c => matchesQuery(c)).sort((a, b) => a.name.localeCompare(b.name));
        }

        /* Opened from a church's page: only that church's town, the church
           first, so the map shows where it is among its neighbours. */
        if (focusTown) {
            return churches
                .filter(function (c) { return (c.town || '') === focusTown && matchesQuery(c); })
                .sort(function (a, b) {
                    return (b.id === focusId) - (a.id === focusId) || a.name.localeCompare(b.name);
                });
        }

        let list = churches.filter(function (c) {
            const normalizedChurchCategory = normalizeCategory(c.category);
            const inRadius = distances[c.id] != null && distances[c.id] <= NEAR_KM;

            /* All means all.

               It did not. With a location it returned inRadius, which made it
               a second copy of Near - every church beyond 10 km vanished from
               the one filter whose job is to hide nothing. Without a location
               it returned only the three fallback categories, so a Cathedral
               or a Heritage church was not in All either. Two different ways
               of being not-all, in the filter named All. */
            if (category === 'All') {
                return true;
            }

            /* A search looks through every church. Major and Near only
               decide what the map opens on; typing a name that is not a main
               church, or not nearby, must still find it. */
            if (query && (category === 'Major' || category === 'Near')) {
                return true;
            }

            if (category === 'Near') {
                // Near without a fix cannot be a radius, so it falls back to
                // the categories a pilgrim is most likely to be looking for.
                return hasLocation
                    ? inRadius
                    : FALLBACK_CATEGORIES.indexOf(normalizedChurchCategory) !== -1;
            }

            if (category === 'Major') {
                // The town's main church, plus the pilgrimage churches.
                return c.major === true || MAJOR_CATEGORIES.indexOf(normalizedChurchCategory) !== -1;
            }

            // A category chip filters by category. Pairing it with the radius
            // was another quiet way of hiding churches: picking Basilica told
            // the devotee they had none, when what they had was none nearby.
            return normalizedChurchCategory === normalizedCategory;
        });

        list = list.filter(function (c) { return matchesQuery(c); });

        /* Major is a list of towns as much as a list of churches, so it is
           ordered by town - otherwise the one-per-municipality shape is
           invisible and it reads as an arbitrary handful of churches.

           It returns rather than falling through, because the sort at the
           bottom orders by distance and would quietly undo this. That is what
           it did: the towns came out in neither alphabetical nor any other
           discernible order, which looked like the sort had not run at all. */
        if (category === 'Major') {
            return list.sort(function (a, b) {
                return (a.town || '').localeCompare(b.town || '') || a.name.localeCompare(b.name);
            });
        }

        if (!hasLocation && category !== 'Near' && category !== 'All') {
            list = list
                .sort(function (a, b) {
                    if (a.open !== b.open) return Number(b.open) - Number(a.open);
                    return (b.rating || 0) - (a.rating || 0) || a.name.localeCompare(b.name);
                })
                .slice(0, FALLBACK_LIMIT);
            return list;
        }

        return list.sort(function (a, b) {
            const da = distances[a.id], db = distances[b.id];
            if (da != null && db != null) return da - db;
            if (da != null) return -1;
            if (db != null) return 1;
            return a.name.localeCompare(b.name);
        });
    }

    function renderList() {
        const list = filtered();
        const chosen = map.selected();

        /* Say plainly when Near is showing everything because no position is
           known yet - a count with no explanation reads as a failed filter. */
        const unlocated = category === 'Near' && !hasLocation;

        document.getElementById('listCount').textContent = unlocated
            ? trans('near_unlocated', { count: list.length })
            : trans('results', { count: list.length });

        // Keep the map showing exactly what the list shows.
        if (map.showOnly) {
            map.showOnly(list.map(function (c) { return c.id; }));
        }

        if (!list.length) {
            listBox.innerHTML = '<p class="mx-empty">' + trans('no_match') + '</p>';
            return;
        }

        listBox.innerHTML = list.map(function (c) {
            const picked = chosen.indexOf(c.id) !== -1;

            return '<article class="mx-row' + (picked ? ' is-picked' : '') + '" data-church="' + c.id + '">' +
                '<span class="mx-thumb">' +
                    (c.image
                        ? '<img src="' + escapeAttr(c.image) + '" alt="" loading="lazy" onerror="this.parentNode.classList.add(\'is-empty\')">'
                        : '<i class="bi bi-giya-spires"></i>') +
                '</span>' +
                '<div class="mx-row-body">' +
                    '<h3>' +
                        (c.details
                            ? '<a href="' + escapeAttr(c.details) + '" data-details="' + escapeAttr(c.details) + '" data-church="' + escapeAttr(c.name) + '">' +
                                  escapeAttr(c.name) + (GUEST ? ' <i class="bi bi-lock-fill mx-lock" title="Sign in to view"></i>' : '') +
                              '</a>'
                            : escapeAttr(c.name)) +
                    '</h3>' +
                    '<p class="mx-row-place">' +
                        '<i class="bi bi-geo-alt-fill"></i>' + escapeAttr(c.location || '') +
                        /* A bare "12.3 km" reads as "from you". It only is
                           when we have the devotee's own position; measured
                           from the middle of the map it would be a false
                           claim, so the order stands and the number waits. */
                        (hasLocation && distances[c.id] != null
                            ? ' &middot; ' + distances[c.id].toFixed(1) + ' km' : '') +
                    '</p>' +
                    '<p class="mx-row-tags">' +
                        (c.rating > 0 ? '<span class="mx-star"><i class="bi bi-star-fill"></i>' + c.rating.toFixed(1) + '</span>' : '') +
                        (c.open ? '<span class="mx-tag is-open">Open</span>' : '') +
                        '<span class="mx-tag">' + escapeAttr(c.category || '') + '</span>' +

                        /* Under Major the list is one church per town, and the
                           town is the reason each one is in it - so it is said
                           rather than left to be inferred from an address that
                           begins with a street name. */
                        (category === 'Major' && c.town
                            ? '<span class="mx-tag is-town">' + escapeAttr(c.town) + '</span>' : '') +
                        (c.lat == null ? '<span class="mx-tag is-nopin">' + escapeAttr(trans('no_pin')) + '</span>' : '') +
                    '</p>' +
                '</div>' +
                '<button type="button" class="mx-pick' + (picked ? ' is-on' : '') + '" ' +
                        'data-add="' + c.id + '" role="switch" aria-checked="' + picked + '" ' +
                        'aria-label="' + escapeAttr(trans('select_route', { church: c.name })) + '">' +
                    '<i class="bi bi-check-lg"></i>' +
                '</button>' +
            '</article>';
        }).join('') + moreRow(list.length);
    }

    /* Under Major the list is a selection, so say so and offer the rest -
       otherwise a church an admin published looks missing. */
    function moreRow(shown) {
        if (category !== 'Major' || query || churches.length <= shown) return '';

        return '<p class="mx-more">' + escapeAttr(trans('major_only')) +
               ' <button type="button" class="mx-more-btn" data-show-all>' +
               escapeAttr(trans('show_all', { count: churches.length })) + '</button></p>';
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest('[data-show-all]')) return;
        const all = document.querySelector('[data-cat="All"]');
        if (all) all.click();
    });

    /* ---- zoom ---- */
    document.getElementById('btnZoomIn').addEventListener('click', function () { map.map.zoomIn(); });
    document.getElementById('btnZoomOut').addEventListener('click', function () { map.map.zoomOut(); });

    /* ---- fullscreen ---- */
    const shell = document.querySelector('.map-grid');
    const fsBtn = document.getElementById('btnFullscreen');

    fsBtn.addEventListener('click', function () {
        const on = shell.classList.toggle('is-fullscreen');

        fsBtn.innerHTML = on
            ? '<i class="bi bi-fullscreen-exit"></i>'
            : '<i class="bi bi-arrows-fullscreen"></i>';
        fsBtn.title = on ? trans('exit_full') : trans('fullscreen');

        // Stop the page behind scrolling while the map covers it.
        document.body.style.overflow = on ? 'hidden' : '';

        // Leaflet has to be told its container changed size.
        setTimeout(function () { map.map.invalidateSize(); }, 120);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && shell.classList.contains('is-fullscreen')) {
            fsBtn.click();
        }
    });

    const locBtn = document.getElementById('btnLocate');
    locBtn.addEventListener('click', function () {
        locBtn.classList.add('is-busy');
        map.locate(function () { locBtn.classList.remove('is-busy'); });
        // Release the button even if the fix fails or is denied.
        setTimeout(function () { locBtn.classList.remove('is-busy'); }, 13000);
    });
    document.getElementById('btnClearRoute').addEventListener('click', function () { map.clearRoute(); });
    document.getElementById('btnFitRoute').addEventListener('click', function () { map.fitRoute(); });

    /* Plan Route opens the trip's details above the map rather than leaving for
       a second screen. The churches are already picked and the distances are
       already on screen; all that is missing is a name, so that is all that
       appears. The next press of the same button saves. */
    let planOpen = @json($openPlan);

    /* Where the back link points, kept in step with what is picked.

       BACK_BASE is the planner that sent us here; the stops are appended so
       the two screens stay one trip. Written on every route change rather
       than read at the moment of the click, because the link is a plain <a>
       and the browser follows it without asking us anything. */
    const BACK_BASE = @json($isVisita ? route('plan.visita') : route('plan.hub'));
    const BACK_KEEPS_STOPS = @json($isVisita);

    function rememberRoute(stops) {
        if (!BACK_KEEPS_STOPS) { return; }

        const link = document.getElementById('planBack');
        if (!link) { return; }
        const ids  = (stops || []).map(function (s) { return s.id; }).filter(Boolean);

        link.href = ids.length ? BACK_BASE + '?stops=' + ids.join(',') : BACK_BASE;
    }

    /* Puts the page into planning mode: the heading and the tray's button
       say so. The details themselves are asked in the pop-up below. */
    function openPlanBar() {
        if (!document.getElementById('planForm')) { return false; }

        /* The link back to the hub stays hidden: opening the planner here is
           not arriving from the hub. */
        document.getElementById('mapEyebrow').hidden = true;
        document.getElementById('mapTitle').textContent = trans('custom_title');
        document.getElementById('mapLead').textContent  = trans('plan_lead');

        const btn = document.getElementById('btnDirections');
        btn.innerHTML = '<i class="bi bi-giya-on-route"></i> ';
        btn.appendChild(document.createTextNode(trans('start_pilgrimage')));

        planOpen = true;
        return true;
    }

    /* ---- the trip's details: a pop-up opened from the tray, like checking out a cart ---- */
    const planModal = document.getElementById('planModal');

    function openPlanModal(ids) {
        if (!planModal) { return; }

        /* A name is filled in so a devotee can just press Save: the first
           church's town ("Danao City Pilgrimage"). It stays editable, and a
           name they already typed is never replaced. */
        const name = planModal.querySelector('input[name=name]');
        if (!name.value.trim()) {
            const first = churches.filter(function (c) { return c.id === ids[0]; })[0];
            // The town, else the last part of the address ("Osmena Blvd, Cebu City" -> "Cebu City").
            const town  = first ? (String(first.town || '').trim() || String(first.location || '').split(',').pop().trim()) : '';
            name.value  = town ? trans('default_name').split(':town').join(town) : trans('default_name_plain');
        }

        const km = document.getElementById('routeDistance').textContent.trim();
        document.getElementById('planModalSub').textContent =
            trans(ids.length === 1 ? 'selected_one' : 'selected', { count: ids.length }) + (km ? ' \u00b7 ' + km : '');

        planModal.hidden = false;
        document.body.classList.add('has-plan-modal');

        // On a computer the name is ready to retype; on a phone the keyboard waits for a tap.
        if (!phone.matches) { setTimeout(function () { name.focus(); name.select(); }, 60); }
    }

    function closePlanModal() {
        if (!planModal) { return; }
        planModal.hidden = true;
        document.body.classList.remove('has-plan-modal');
    }

    function currentStopIds() {
        const ordered = (map.orderedStops ? map.orderedStops() : [])
            .map(function (s) { return s.id; })
            .filter(Boolean);
        return ordered.length ? ordered : map.selected();
    }

    if (planModal) {
        planModal.addEventListener('click', function (e) {
            // The cancel button, or the dimmed page around the box.
            if (e.target.closest('[data-plan-cancel]') || e.target === planModal) closePlanModal();
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !planModal.hidden) closePlanModal();
        });

        document.getElementById('planSave').addEventListener('click', function () {
            const ids  = currentStopIds();
            const form = document.getElementById('planForm');

            if (!ids.length) { closePlanModal(); showNote(trans('pick_first'), 'error'); return; }

            /* The stops are written in at the moment of saving rather than kept
               in sync as they change - one moment matters, and syncing on
               every tick is a second source of truth. */
            document.getElementById('planStops').innerHTML =
                ids.map(function (id) {
                    const c = churches.filter(function (x) { return x.id === id; })[0];
                    return '<input type="hidden" name="stops[]" value="' + escapeAttr(c ? c.name : '') + '">';
                }).join('') +
                '<input type="hidden" name="stop_ids" value="' + ids.join(',') + '">';

            // requestSubmit, not submit: it runs the browser's own checks first.
            form.requestSubmit();
        });
    }

    document.getElementById('btnDirections').addEventListener('click', function () {
        const ids = currentStopIds();

        if (!ids.length) {
            showNote(trans('pick_first'), 'error');
            return;
        }

        /* Where a guest is sent to sign in. The map in planning mode, not the
           old form: it is behind auth, so it becomes the intended page and
           they come back to it with these churches already picked. */
        const planner = @json(route('map', ['plan' => 1])) + '&stops=' + ids.join(',');

        if (GUEST) { askToSignIn(trans('act_plan'), planner); return; }

        if (!planOpen) openPlanBar();
        openPlanModal(ids);
    });

    document.getElementById('mapSearch').addEventListener('input', function () {
        leaveTownFocus();
        query = this.value.trim().toLowerCase();
        renderList();
    });

    /* Open Now and Mass Schedule are gone - the search box answers both, so
       every chip left is a category and this handler no longer needs the
       toggle branch. */
    document.querySelectorAll('.cat-chip').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('.cat-chip').forEach(function (b) {
                b.classList.remove('is-active');
            });
            this.classList.add('is-active');
            category = this.dataset.cat;
            leaveTownFocus();

            if (category === 'Near') {
                map.locate();

                /* Said AFTER locate(), which posts a "finding your location"
                   note of its own. On a phone over plain http the prompt is
                   never shown and never answered, so that note would sit there
                   forever describing something that is not happening - while
                   the list below it is perfectly usable, just unsorted. If a
                   fix does arrive, onLocated replaces this with the count. */
                if (!hasLocation) showNote(trans('near_unsorted'), 'info');
            }

            renderList();
        });
    });

    document.querySelector('[data-cat="' + category + '"]').classList.add('is-active');

    /* Locate quietly on Major too: the distances still sort Near and the
       list as soon as the devotee switches over. Not when the map was
       opened on one church: its town note would be replaced by the location
       prompt's messages. */
    if (!focusTown) map.locate();

    document.addEventListener('click', function (e) {
        // The tick toggles: a second press deselects, no Clear needed.
        const pick = e.target.closest('[data-add]');
        if (pick) {
            e.preventDefault();
            e.stopPropagation();

            if (GUEST) {
                const id = Number(pick.dataset.add);
                askToSignIn(trans('act_add', { church: churchName(id) }), churchUrl(id));
                return;
            }

            // Flip the control immediately, so it responds even if the route
            // callback takes a different path afterwards.
            const on = !pick.classList.contains('is-on');
            pick.classList.toggle('is-on', on);
            pick.setAttribute('aria-checked', String(on));
            pick.closest('.mx-row')?.classList.toggle('is-picked', on);

            map.toggleStop(Number(pick.dataset.add));
            return;
        }

        const drop = e.target.closest('[data-drop]');
        if (drop) { map.removeStop(Number(drop.dataset.drop)); return; }

        // The name opens the church's own page.
        const link = e.target.closest('[data-details]');
        if (link) {
            e.stopPropagation();

            /* The name is a real <a href>, so the browser would follow it
               before any of this ran. Both branches below navigate for
               themselves, and the guest branch has a dialog to show first. */
            e.preventDefault();

            /* A guest may browse the map freely, but a church's own page -
               its schedules, reviews and visit history - needs an account.
               Saying so here beats bouncing them to a login form with no
               explanation of what they clicked or why. */
            if (GUEST) {
                askToSignIn(
                    trans('act_details', { church: link.dataset.church || trans('this_church') }),
                    link.dataset.details
                );
                return;
            }

            window.location.href = link.dataset.details;
            return;
        }

        // Anywhere else on the row centres the map on it.
        const row = e.target.closest('[data-church]');
        if (!row) return;

        if (phone.matches) {
            showCard(Number(row.dataset.church), true);
            return;
        }

        map.focus(Number(row.dataset.church));
    });

    showReminder();
    if (query) {
        document.getElementById('mapSearch').value = query;
    }

    /* Stops sent back from the planner arrive as ?stops=3,7,1 - tick them and
       frame the map on them, so the devotee sees their route rather than a
       fresh map they have to rebuild. */
    (function () {
        /* old('stop_ids') first: when a save is rejected - a missing name, a
           date in the past - Laravel sends the devotee back here, and without
           this the map would reload empty and every church would have to be
           picked again. The URL is the other way in, from a planner. */
        const raw = @json($rejectedStops) ||
                    new URLSearchParams(window.location.search).get('stops');
        if (!raw) return;

        const ids = raw.split(',')
            .map(function (n) { return parseInt(n, 10); })
            .filter(function (n) { return !isNaN(n); });

        const known = ids.filter(function (id) {
            return churches.some(function (c) { return c.id === id; });
        });

        if (!known.length) return;

        known.forEach(function (id) { map.addStop(id); });
        renderList();
        // A saved trip opening is the one time the map frames it unasked.
        map.fitRoute();
    })();

    /* Arriving from ?church=<id> - a "View Details" in Favorites, a link in
       the planner. It used to sit inside onLocated, so the church was only
       focused if geolocation succeeded: deny the prompt, or open the page
       over plain http on a phone, and the deep link did nothing at all. */
    const initialChurchId = Number(new URLSearchParams(window.location.search).get('church'));
    if (initialChurchId) {
        setTimeout(function () {
            map.focus(initialChurchId);
            map.keepView(true);
            if (focusTown) showNote(trans('town_focus', { town: focusTown }), 'info');
        }, 0);
    }


    /* ================================================== phone: bottom sheet */

    const sheetEl  = document.getElementById('mapSheet');
    const grab     = document.getElementById('sheetGrab');
    const card     = document.getElementById('churchCard');
    const grid     = document.querySelector('.map-grid');
    const mapShell = document.querySelector('.giya-map-shell');
    const floatBar = document.createElement('div');
    floatBar.className = 'mx-float';

    const PEEK = 148;
    sheetReady = true;
    let sheetState = 'peek';
    let cardId = null;

    /* Elements that move into the phone layout, each remembering its place
       so a rotation to a wide screen puts it back. */
    const moves = [
        [document.querySelector('.mx-controls'), floatBar],
        [document.getElementById('mapNote'),     floatBar],
        [document.querySelector('.mx-head'),     sheetEl, card],
        [document.getElementById('routeBox'),    sheetEl, card],
    ].filter(function (m) { return m[0]; }).map(function (m) {
        const mark = document.createComment('map-home');
        m[0].parentNode.insertBefore(mark, m[0]);
        return { el: m[0], to: m[1], before: m[2] || null, mark: mark };
    });

    function trayHeight() {
        const t = document.getElementById('routeBox');
        return t && !t.hidden ? t.offsetHeight + 8 : 0;
    }

    /* With a trip picked, the lowered sheet is just the handle, the trip bar
       and the results line: the map keeps the room, and the list is a drag
       up away. With nothing picked, a church peeks so the list is found. */
    function peekWithTray() {
        const tray = trayHeight();
        if (!tray) return PEEK;
        const head = document.getElementById('listHeading');
        return grab.offsetHeight + tray + (head ? head.offsetHeight : 0) + 6;
    }

    /* The map buttons start just under the search and the chips. */
    function placeTools() {
        const controls = floatBar.querySelector('.mx-controls');
        if (!controls) return;
        const b = floatBar.offsetTop + controls.offsetTop + controls.offsetHeight;
        document.documentElement.style.setProperty('--mx-controls-b', b + 'px');
    }

    function heights() {
        const total = grid.clientHeight;
        const top = floatBar.offsetTop + floatBar.offsetHeight + 8;
        return {
            peek: PEEK,
            half: Math.round(total * 0.5),
            full: Math.max(PEEK, total - top),
            card: Math.min(Math.max(PEEK, total - top), card.scrollHeight + 34 + trayHeight()),
            peekTray: peekWithTray()
        };
    }

    function setSheet(state) {
        sheetState = state;
        const h = heights();
        sheetEl.style.height = (state === 'peek' ? h.peekTray : h[state]) + 'px';
        sheetEl.dataset.state = state;
        placeTools();
        // So the Giya robot can sit just above the lowered list.
        document.documentElement.style.setProperty('--mx-sheet-h', sheetEl.style.height);
    }

    function layout() {
        if (phone.matches) {
            if (!floatBar.parentNode) mapShell.appendChild(floatBar);
            moves.forEach(function (m) { m.to.insertBefore(m.el, m.before); });
            setSheet(cardId ? 'card' : sheetState === 'card' ? 'peek' : sheetState);
        } else {
            moves.forEach(function (m) { m.mark.parentNode.insertBefore(m.el, m.mark.nextSibling); });
            if (floatBar.parentNode) floatBar.remove();
            sheetEl.style.height = '';
            hideCard();
        }
        setTimeout(function () { map.map.invalidateSize(); }, 60);
    }

    /* Puts the church in the part of the map the sheet leaves uncovered. */
    function centreOn(c, zoomIn) {
        if (c.lat == null || c.lng == null) return;
        const lm = map.map;
        const z = zoomIn ? Math.max(lm.getZoom(), 16) : lm.getZoom();
        const covered = sheetEl.offsetHeight;
        const pt = lm.project([c.lat, c.lng], z).add([0, covered / 2]);
        lm.setView(lm.unproject(pt, z), z, { animate: true });
    }

    function churchById(id) {
        return churches.filter(function (c) { return c.id === id; })[0];
    }

    function cardHtml(c) {
        const picked = map.selected().indexOf(c.id) !== -1;
        return '<button type="button" class="mx-card-close" data-card-close aria-label="' + escapeAttr(trans('close')) + '">' +
                   '<i class="bi bi-x-lg"></i></button>' +
            '<div class="mx-card-top">' +
                '<img class="mx-card-photo" src="' + escapeAttr(c.image || '') + '" alt="">' +
                '<div>' +
                    '<h2 class="mx-card-name">' + escapeAttr(c.name) + '</h2>' +
                    '<p class="mx-card-meta">' + escapeAttr(c.category || '') + ' &middot; ' + escapeAttr(c.location || '') + '</p>' +
                    '<p class="mx-card-meta">' +
                        (c.rating > 0 ? '<span class="mx-star"><i class="bi bi-star-fill"></i>' + c.rating.toFixed(1) + '</span> ' : '') +
                        (c.open ? '<span class="mx-tag is-open">Open</span> ' : '') +
                        (c.hours ? escapeAttr(c.hours) : '') +
                    '</p>' +
                '</div>' +
            '</div>' +
            '<div class="mx-card-actions">' +
                '<button type="button" class="btn btn-primary" data-card-dir="' + c.id + '"><i class="bi bi-sign-turn-right-fill"></i> ' + escapeAttr(trans('directions')) + '</button>' +
                (c.details
                    ? '<a class="btn btn-outline" href="' + escapeAttr(c.details) + '" data-details="' + escapeAttr(c.details) + '" data-church="' + escapeAttr(c.name) + '">' +
                          '<i class="bi bi-info-circle"></i> ' + escapeAttr(trans('see_details')) + '</a>'
                    : '') +
                '<button type="button" class="btn btn-outline' + (picked ? ' is-on' : '') + '" data-card-add="' + c.id + '">' +
                    '<i class="bi bi-' + (picked ? 'check-lg' : 'plus-lg') + '"></i> ' + escapeAttr(trans(picked ? 'in_route' : 'add_to_route')) + '</button>' +
            '</div>';
    }

    function showCard(id, zoomIn) {
        const c = churchById(id);
        if (!c) return;
        cardId = id;
        card.innerHTML = cardHtml(c);
        card.hidden = false;
        sheetEl.classList.add('is-card');
        setSheet('card');
        centreOn(c, zoomIn);
    }

    function hideCard() {
        cardId = null;
        card.hidden = true;
        card.innerHTML = '';
        sheetEl.classList.remove('is-card');
    }

    sheetEl.addEventListener('click', function (e) {
        if (e.target.closest('[data-card-close]')) {
            hideCard();
            setSheet('peek');
            return;
        }

        const dir = e.target.closest('[data-card-dir]');
        if (dir) { GiyaLeaflet.directionsTo(Number(dir.dataset.cardDir)); return; }

        const add = e.target.closest('[data-card-add]');
        if (add) {
            const id = Number(add.dataset.cardAdd);
            if (map.selected().indexOf(id) !== -1) map.removeStop(id); else GiyaLeaflet.addStop(id);
            if (cardId === id) card.innerHTML = cardHtml(churchById(id));
        }
    });

    /* ---- dragging the sheet: from the grip, the results line or the card top */
    (function () {
        let startY = null, startH = 0, moved = false;
        const order = ['peek', 'half', 'full'];

        function down(e) {
            if (!phone.matches || e.target.closest('button:not(.mx-grab), a, input')) return;
            startY = e.clientY; startH = sheetEl.offsetHeight; moved = false;
            sheetEl.classList.add('is-dragging');
        }
        function move(e) {
            if (startY === null) return;
            const dy = e.clientY - startY;
            if (Math.abs(dy) > 6) moved = true;
            const h = heights();
            sheetEl.style.height = Math.min(h.full, Math.max(80, startH - dy)) + 'px';
        }
        function up(e) {
            if (startY === null) return;
            const dy = e.clientY - startY;
            startY = null;
            sheetEl.classList.remove('is-dragging');

            if (cardId && dy > 60) { hideCard(); setSheet('peek'); return; }

            if (!moved) {
                if (cardId) return setSheet('card');
                return setSheet(order[(order.indexOf(sheetState) + 1) % order.length]);
            }

            // The nearest stop, nudged in the direction of the swipe.
            const h = heights(), now = sheetEl.offsetHeight - (dy < 0 ? -40 : 40);
            const pool = cardId ? ['card', 'full'] : order;
            let best = pool[0];
            pool.forEach(function (st) { if (Math.abs(h[st] - now) < Math.abs(h[best] - now)) best = st; });
            setSheet(best);
        }

        [grab, document.getElementById('listHeading'), card].forEach(function (el) {
            el.addEventListener('pointerdown', down);
        });
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', up);
        window.addEventListener('pointercancel', up);
    })();

    /* ---- the tray tucks away to the right (phones) ----
       Swipe the tray right and it slides off, its row closes up, and a
       small tab ("4 <") waits at the end of the results line. Tap the tab
       or swipe it left to bring the tray back. Ticking or unticking a
       church brings it back too, so the new count and distance are seen.
       Right, not left: a swipe in from the left edge is Safari's Back. */
    window.GiyaTrayTuck = (function () {
        const tray = document.getElementById('routeBox');
        const tab = document.getElementById('trayTab');
        const KEY = 'giya.trayTucked';
        let tucked = false, n = 0;
        try { tucked = sessionStorage.getItem(KEY) === '1'; } catch (e) {}

        function paint() {
            const on = phone.matches && tucked && n > 0;
            tray.classList.toggle('is-tucked', on);
            tab.hidden = !on;
            document.getElementById('trayTabN').textContent = n;
            tab.setAttribute('aria-label', trans('tray_show', { count: n }));
            refitSheet();
        }
        function set(v) {
            tucked = v;
            try { sessionStorage.setItem(KEY, v ? '1' : '0'); } catch (e) {}
            if (v) {
                // Slide out first, then close the row up.
                tray.classList.add('is-leaving');
                setTimeout(function () { tray.classList.remove('is-leaving'); tray.style.transform = ''; paint(); }, reduce() ? 0 : 200);
            } else {
                paint();
                tray.classList.add('is-arriving');
                requestAnimationFrame(function () { requestAnimationFrame(function () { tray.classList.remove('is-arriving'); }); });
            }
        }
        function reduce() { return window.matchMedia('(prefers-reduced-motion: reduce)').matches; }

        /* Follow the finger on the tray itself. Dragging the map or the list
           is untouched: only a sideways drag that starts on the tray counts. */
        let x0 = null, y0 = 0, t0 = 0, dx = 0, sideways = null;
        tray.addEventListener('pointerdown', function (e) {
            if (!phone.matches || e.button > 0) return;
            x0 = e.clientX; y0 = e.clientY; t0 = Date.now(); dx = 0; sideways = null;
        });
        window.addEventListener('pointermove', function (e) {
            if (x0 === null) return;
            const mx = e.clientX - x0, my = e.clientY - y0;
            if (sideways === null && (Math.abs(mx) > 8 || Math.abs(my) > 8)) sideways = Math.abs(mx) > Math.abs(my);
            if (!sideways) return;
            dx = Math.max(0, mx);
            tray.style.transition = 'none';
            tray.style.transform = 'translateX(' + dx + 'px)';
            tray.style.opacity = String(Math.max(.35, 1 - dx / tray.offsetWidth));
        });
        function release() {
            if (x0 === null) return;
            const fast = dx / Math.max(1, Date.now() - t0) > 0.5;
            const far = dx > tray.offsetWidth * 0.35;
            x0 = null;
            tray.style.transition = ''; tray.style.opacity = '';
            if (sideways && (far || (fast && dx > 30))) {
                tray.dataset.swiped = '1';      // the click that follows is not a tap
                setTimeout(function () { delete tray.dataset.swiped; }, 350);
                set(true);
            } else {
                tray.style.transform = '';
            }
        }
        window.addEventListener('pointerup', release);
        window.addEventListener('pointercancel', release);
        // A swipe that ended over Start or the line must not also press them.
        tray.addEventListener('click', function (e) {
            if (tray.dataset.swiped) { e.preventDefault(); e.stopPropagation(); }
        }, true);

        // The tab: tap it, or swipe it left.
        let tx = null;
        tab.addEventListener('pointerdown', function (e) { tx = e.clientX; e.stopPropagation(); });
        tab.addEventListener('pointerup', function (e) {
            if (tx !== null && e.clientX - tx < -24) set(false);
            tx = null;
        });
        tab.addEventListener('click', function () { set(false); });

        (phone.addEventListener ? phone.addEventListener('change', paint) : phone.addListener(paint));

        return {
            // A route restored from the address bar was drawn before this ran.
            init: function () { n = map.selected().length; paint(); },
            count: function (next) {
                const changed = next !== n;
                n = next;
                if (changed && tucked && next > 0 && sheetReady) { set(false); return; }
                paint();
            },
        };
    })();

    window.GiyaTrayTuck.init();

    /* On a phone the tray is one line - "3 churches selected \u00b7 12.4 km" and
       Start. Tapping that line shows the stops, to reorder or drop one. */
    document.querySelector('#routeBox .mx-tray-head').addEventListener('click', function () {
        if (!phone.matches) return;
        document.getElementById('routeBox').classList.toggle('is-open');
        refitSheet();
    });

    /* Searching or picking a filter shows the results, not just the peek. */
    document.getElementById('mapSearch').addEventListener('focus', function () {
        if (phone.matches) { hideCard(); setSheet('half'); }
    });
    document.querySelectorAll('.cat-chip').forEach(function (b) {
        b.addEventListener('click', function () {
            if (phone.matches) { hideCard(); if (sheetState === 'peek') setSheet('half'); }
        });
    });

    (phone.addEventListener ? phone.addEventListener('change', layout) : phone.addListener(layout));
    window.addEventListener('resize', function () { if (phone.matches) setSheet(sheetState); });
    layout();

    renderList();
})();
</script>
@endpush
