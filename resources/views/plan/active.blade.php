@extends('layouts.app')
@section('title', __('giya.plan.title_active'))
@section('no-footer', true)

@push('head')
<link rel="stylesheet" href="{{ asset('assets/css/leaflet.css') }}?v={{ filemtime(public_path('assets/css/leaflet.css')) }}">
@endpush

@section('content')
@php
    // Changing the stops of a trip is a Premium feature (admins too).
    $canEditStops = auth()->user()->is_premium || auth()->user()->isAdmin();
    // Built here, not inside @json(...): Blade cannot match the brackets of a
    // closure inside a directive (the same reason as the map data below).
    $editStops = $stops->map(fn ($s) => [
        'id' => $s->id, 'church' => $s->church_id, 'name' => $s->church_name,
        'location' => $s->church?->location ?? 'Cebu', 'visited' => (bool) $s->is_visited,
        'order' => (int) $s->stop_order,
        'lat' => $s->church && $s->church->latitude !== null ? (float) $s->church->latitude : null,
        'lng' => $s->church && $s->church->longitude !== null ? (float) $s->church->longitude : null,
        'image' => $s->church?->imagePath(),
    ])->values();
    $editUrls = [
        'add'    => route('plan.stops.add', $itinerary),
        'order'  => route('plan.stops.reorder', $itinerary),
        'arrange' => route('plan.stops.arrange', $itinerary),
        'stop'   => route('plan.stops.remove', [$itinerary, 0]),
        'search' => route('search.churches'),
    ];
@endphp
@php
    // Same as the map page: built outside @json(...) because Blade matches the
    // directive's brackets textually and a multi-line array defeats it.
    $mapLabels = [
        'youAreHere' => __('giya.map.you_are_here'),
        'finding'    => __('giya.map.finding'),
        'noGeo'      => __('giya.map.no_geo'),
        'denied'     => __('giya.map.denied'),
        'noFix'      => __('giya.map.no_fix'),

        // Only the pilgrimage says these: on this screen a refused location
        // means the stops stop ticking themselves.
        'noTicking'  => __('giya.map.no_ticking'),
        'noFollow'   => __('giya.map.no_follow'),

        // The marker popups are built inside the engine, which cannot reach
        // the translator, so their words are handed over like the rest.
        'popupStop'    => __('giya.plan.popup_stop', ['order' => ':order']),
        'popupVisited' => __('giya.plan.popup_visited'),
        'popupMark'    => __('giya.plan.popup_mark'),
    ];
@endphp
@if ($itinerary->schedule_date && $itinerary->schedule_date->gt(today()) && $itinerary->status !== 'Completed')
    <div class="alert alert-warning" role="status" style="margin:12px 16px">
        <i class="bi bi-calendar3"></i> {{ __('giya.trip_reminder.not_yet', ['date' => $itinerary->schedule_date->format('M j, Y')]) }}
    </div>
@endif
<div class="active-layout">

    <aside class="active-sidebar">
        <div class="ap-head">
            @php
                $visitedNow = $stops->where('is_visited', true)->count();
                /* The count is split around the number so the number can be
                   replaced on its own as stops tick, without the sentence
                   around it having to be rebuilt in the script. */
                [$countBefore, $countAfter] = explode(':done', __('giya.plan.stops_visited', [
                    'done' => ':done', 'total' => $stops->count(),
                ]), 2);
            @endphp

            <div class="ap-head-inner">
                {{-- On a phone the label is hidden and the chevron alone is
                     the button, so the strip spends its width on the route
                     rather than on the way back out of it. The label is still
                     in the markup for a screen reader and for the sidebar,
                     where there is room for it. --}}


                <div class="ap-head-row">
                    <div class="ap-head-titles">
                        <h1 class="ap-title">{{ $itinerary->name }}</h1>
                        <p class="ap-count">{{ $countBefore }}<span
                            id="visitedCount">{{ $visitedNow }}</span>{{ $countAfter }}</p>
                    </div>

                    {{-- One candle per stop, lit as each is marked. Rendered
                         already-lit for stops visited before this page load,
                         so returning to a half-finished route shows where you
                         are rather than replaying it.

                         Beside the route on a phone, under it in the sidebar:
                         stacked, the strip was 151px of a 664px screen. --}}
                    <x-candle-progress :total="$stops->count()" :done="$visitedNow"
                                       id="candleRow" class="ap-candles" />
                </div>

                <div id="progressLabel" class="ap-percent">
                    {{ __('giya.plan.percent_done', ['pct' => $itinerary->progressPercent()]) }}
                </div>
            </div>
        </div>

        {{-- The sheet's handle. Only on a phone, where the sidebar becomes a
             panel over the map: drag it, or press it, to see the whole route.
             A button rather than a bare div, because opening the stop list is
             something a keyboard and a screen reader have to be able to do
             too - dragging is an enhancement on top of that. --}}
        <button type="button" class="ap-grab" id="apGrab"
                aria-expanded="false" aria-controls="stopList">
            <span class="ap-grab-bar"></span>
            <span class="visually-hidden">{{ __('giya.plan.show_stops') }}</span>
        </button>

        <div class="ap-banner" id="currentBanner">
            <div class="ap-cur-label">{{ __('giya.plan.current_stop') }}</div>
            {{-- On a phone the distance sits at the end of this line instead of on the map. --}}
            <div class="ap-cur-row">
                <div id="currentName" class="ap-cur-name"></div>
                <span class="ap-cur-dist" id="currentDist" hidden></span>
            </div>
            <div id="currentNext" class="ap-cur-next"></div>
        </div>

        <div class="ap-banner d-none" id="doneBanner" style="text-align:center">
            <i class="bi bi-award-fill" style="font-size: 1.625rem;color:var(--gold)"></i>
            <div style="font-size: 0.875rem;font-weight:700;color:var(--text);margin-top:4px">{{ __('giya.plan.finished') }}</div>
            <div style="font-size: 0.75rem;color:var(--text-muted)">{{ __('giya.plan.all_visited', ['count' => $stops->count()]) }}</div>
        </div>

        {{-- Drawn by the script, like the map's list, and replaced by its
             first render. Short, so the rows are few. --}}
        <div class="ap-list" id="stopList">
            @foreach ($stops as $i => $stop)
                @continue($i > 3)
                <div class="gs-row" style="border:0;margin:0 8px 4px" aria-hidden="true">
                    <span class="gs gs-dot"></span>
                    <span class="gs-row-body">
                        <span class="gs gs-line is-title" style="width:{{ [76, 62, 80, 68][$i] }}%"></span>
                        <span class="gs gs-line" style="width:38%"></span>
                    </span>
                </div>
            @endforeach
        </div>

        <div class="ap-foot{{ $itinerary->status === 'Completed' ? ' is-done' : '' }}">
            <button type="button" class="btn btn-primary btn-w-full" id="markBtn" onclick="GiyaActive.markCurrent()">
                <i class="bi bi-check-lg"></i> {{ __('giya.plan.mark_visited') }}
            </button>
            @if ($itinerary->status !== 'Completed')
                {{-- Add, remove, swap or reorder the stops still to come. Shown to Premium only. --}}
                <button type="button" class="btn btn-ghost btn-w-full es-open" id="editStopsBtn" @if ($canEditStops) data-edit-stops @endif
                        aria-label="{{ __($canEditStops ? 'giya.plan.edit_trip' : 'giya.plan.arrange_label') }}" title="{{ __($canEditStops ? 'giya.plan.edit_trip' : 'giya.plan.arrange_label') }}">
                    <i class="bi bi-pencil-square" aria-hidden="true"></i> <span class="es-open-label">{{ __($canEditStops ? 'giya.plan.edit_trip' : 'giya.plan.arrange_label') }}</span>
                </button>
            @endif
            <form class="ap-end" method="POST" action="{{ route('plan.destroy', $itinerary) }}"
                  data-confirm-title="{{ __('giya.plan.end_q') }}"
                  data-confirm="Your progress and this itinerary are removed. Visits you already recorded stay in your history, and on a free account this itinerary still counts towards your 3."
                  data-confirm-ok="End pilgrimage">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger btn-w-full ap-end-btn"
                        aria-label="{{ __('giya.plan.end') }}" title="{{ __('giya.plan.end') }}">
                    <i class="bi bi-giya-route-end ap-end-icon" aria-hidden="true"></i> <span class="ap-end-label">{{ __('giya.plan.end') }}</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="map-wrap">
        @php
            $points = $stops
                ->filter(fn ($s) => $s->church && $s->church->latitude && $s->church->longitude)
                ->map(fn ($s) => [
                    'id'       => $s->id,
                    'name'     => $s->church_name,
                    'lat'      => (float) $s->church->latitude,
                    'lng'      => (float) $s->church->longitude,
                    'image'    => $s->church->imagePath(),
                    'color'    => $s->is_visited ? '#6B9B5A' : $s->church->color(),
                    'location' => $s->church->location,
                    'order'    => $s->stop_order,
                    'visited'  => (bool) $s->is_visited,
                ])->values();
        @endphp

        <div class="giya-map-canvas" id="activeMap" style="height:100%;border-radius:0;border:0"></div>

        {{-- The pilgrimage opens straight onto its map, so this is the first
             thing a devotee sees on the screen they walk with. --}}
        <x-map-loading />

        <div class="map-tools">
            {{-- Follows the devotee with the map turned to the way ahead; tap again for north up. --}}
            <button type="button" class="map-tool" id="apLocate" aria-pressed="false"
                    data-on="{{ __('giya.plan.follow_stop') }}" data-off="{{ __('giya.plan.follow_me') }}"
                    title="{{ __('giya.plan.follow_me') }}" aria-label="{{ __('giya.plan.follow_me') }}">
                <i class="bi bi-geo-alt-fill"></i>
            </button>
            <button type="button" class="map-tool" id="apFullscreen"
                    title="{{ __('giya.map.fullscreen') }}" aria-label="{{ __('giya.common.fullscreen_t') }}">
                <i class="bi bi-arrows-fullscreen"></i>
            </button>
            <button type="button" class="map-tool" id="apRecenter"
                    title="{{ __('giya.plan.show_route') }}" aria-label="{{ __('giya.plan.show_route') }}">
                <i class="bi bi-map"></i>
            </button>
            {{-- Share this pilgrimage with family or a parish group: a private link. --}}
            <button type="button" class="map-tool" id="apShare"
                    title="{{ __('giya.share.title') }}" aria-label="{{ __('giya.share.title') }}"
                    onclick="GiyaShare.open({{ $itinerary->id }}, @js($itinerary->name))">
                <i class="bi bi-people-fill"></i>
            </button>
        </div>

        {{-- Notes about the trip itself ("Location is off...") sit in a thin
             bar across the top of the map, never over the route, and can be
             closed. The distance is a small pill in the bottom-left corner. --}}
        <div class="ap-notice" id="apNotice" hidden role="status">
            <i class="bi bi-exclamation-circle-fill"></i>
            <span id="apNoticeText"></span>
            <button type="button" class="ap-notice-close" id="apNoticeClose" aria-label="{{ __('giya.common.dismiss') }}">&times;</button>
        </div>

        <div class="ap-summary" id="routeSummary"></div>

        {{-- What the colours on the route mean. Three lines on a map are only
             useful if the devotee knows which one is theirs, and a legend is
             cheaper than making them work it out while walking. --}}
        <div class="ap-legend" aria-hidden="false">
            <span class="ap-legend-item">
                <span class="ap-legend-dash is-live"></span>{{ __('giya.plan.leg_live') }}
            </span>
            <span class="ap-legend-item">
                <span class="ap-legend-dash is-upcoming"></span>{{ __('giya.plan.leg_upcoming') }}
            </span>
            <span class="ap-legend-item">
                <span class="ap-legend-dash is-done"></span>{{ __('giya.plan.leg_done') }}
            </span>
        </div>

        {{-- Shown when the devotee walks into a stop's radius. --}}
        <div class="arrive-toast" id="arriveToast" hidden role="status" aria-live="polite">
            <span class="arrive-icon"><i class="bi bi-check-lg"></i></span>
            <div class="arrive-body">
                <strong>{{ __('giya.plan.arrived') }}</strong>
                <span id="arriveName"></span>
            </div>
            <button type="button" class="arrive-undo" id="arriveUndo">{{ __('giya.plan.not_yet') }}</button>
        </div>

        {{-- The corner button is gone: a stop is marked from its own pin, or
             from the sidebar. Both are where the devotee is already looking. --}}
    </div>
</div>

{{-- "Rate your pilgrimage": opens after the last stop, or from the bell's
     reminder (?rate=1). Stars for each church visited, an optional comment,
     all sent together. "Later" keeps the reminder in the bell. --}}
<div class="plan-modal" id="rateModal" hidden role="dialog" aria-modal="true" aria-labelledby="rateTitle">
    <div class="plan-modal-box rate-box">
        <div id="rateForm">
            <h2 class="plan-modal-title" id="rateTitle"><i class="bi bi-check-circle-fill rate-done-icon"></i> {{ __('giya.plan.rate_title') }}</h2>
            <p class="plan-modal-sub">{{ $itinerary->name }} &middot; <span id="rateProgress"></span></p>
            <p class="rate-ask">{{ __('giya.plan.rate_ask') }}</p>
            <div id="rateList" class="rate-list"></div>
            {{-- About GIYA itself, not a church: goes to the admins' App Feedback. --}}
            <div class="rate-item rate-app">
                <p class="rate-name">{{ __('giya.plan.rate_app') }}</p>
                <div class="rate-stars" role="radiogroup" data-stars="app">
                    @for ($n = 1; $n <= 5; $n++)
                        <button type="button" class="rate-star" role="radio" aria-checked="false" data-star="{{ $n }}"
                                aria-label="{{ __('giya.plan.rate_stars', ['n' => $n]) }}">★</button>
                    @endfor
                </div>
                <textarea class="giya-input rate-comment" rows="1" maxlength="1000" data-comment="app"
                          placeholder="{{ __('giya.plan.rate_app_ph') }}"></textarea>
            </div>
            <p class="rate-error" id="rateError" hidden>{{ __('giya.plan.rate_need_one') }}</p>
            <div class="plan-modal-actions">
                <button type="button" class="btn btn-ghost" data-rate-later>{{ __('giya.plan.rate_later') }}</button>
                <button type="button" class="btn btn-primary" id="rateSend"><i class="bi bi-star-fill"></i> {{ __('giya.plan.rate_send') }}</button>
            </div>
        </div>
        <div id="rateThanks" class="rate-thanks" hidden>
            <i class="bi bi-check-circle-fill rate-done-icon"></i>
            <p>{{ __('giya.plan.rate_thanks') }}</p>
            <div class="plan-modal-actions">
                <button type="button" class="btn btn-ghost" data-rate-later>{{ __('giya.plan.stay_here') }}</button>
                <a class="btn btn-primary" href="{{ route('plan.index', ['trip' => $itinerary->id]) }}#trip-{{ $itinerary->id }}">{{ __('giya.hub.view_saved') }}</a>
            </div>
        </div>
    </div>
</div>
{{-- Change the stops of this trip: add, remove, swap, reorder. Premium only;
     free accounts get the Upgrade offer instead. Visited stops never change. --}}
@if ($itinerary->status !== 'Completed')
<div class="plan-modal" id="editStopsModal" hidden role="dialog" aria-modal="true" aria-labelledby="editStopsTitle">
    <div class="plan-modal-box es-box">
        <div class="es-toolbar">
        <div class="es-head">
            <h2 class="plan-modal-title" id="editStopsTitle">{{ __($canEditStops ? 'giya.plan.edit_title' : 'giya.plan.arrange_label') }}</h2>
            <button type="button" class="btn btn-primary btn-sm" id="esDone">{{ __('giya.plan.edit_done') }}</button>
        </div>
        <p class="rate-error es-error" id="esError" role="alert" hidden></p>
        <div class="ap-arrange" id="apArrange" role="group" aria-label="{{ __('giya.plan.arrange_label') }}">
            <button type="button" class="btn btn-ghost ap-arrange-btn" data-mode="nearest" aria-pressed="false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 4v16m-4-4 4 4 4-4M15 5h5m-5 6h3m-3 6h1"/></svg>
                <span>{{ __('giya.plan.arrange_nearest') }}</span>
            </button>
            <button type="button" class="btn btn-ghost ap-arrange-btn" data-mode="farthest" aria-pressed="false">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 20V4M4 8l4-4 4 4m3-3h5m-5 6h3m-3 6h1"/></svg>
                <span>{{ __('giya.plan.arrange_farthest') }}</span>
            </button>
        </div>
        </div>
        {{-- The list scrolls in its own space below the toolbar, so a stop or a
             label never ends up half hidden behind the title or the arrange buttons. --}}
        <div class="es-body">
        @if ($canEditStops)
            {{-- Search first: its results appear right under it, not below the
                 list where the keyboard would cover them. --}}
            <div class="es-add">
                <p class="es-label" id="esAddLabel">{{ __('giya.plan.edit_add') }}</p>
                <div class="es-swapping" id="esSwapping" hidden>
                    <span id="esSwapText"></span>
                    <button type="button" class="btn btn-ghost btn-sm" id="esCancelSwap">{{ __('giya.plan.edit_cancel_swap') }}</button>
                </div>
                <div class="es-search-wrap">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" class="giya-input es-search" id="esSearch" autocomplete="off" enterkeyhint="search"
                           placeholder="{{ __('giya.plan.edit_search') }}" aria-labelledby="esAddLabel">
                </div>
                <ul class="es-results" id="esResults"></ul>
            </div>

            <div class="es-stops">
                <p class="es-label">{{ __('giya.plan.edit_to_come') }}</p>
                <ol class="es-list" id="esList"></ol>
            </div>
        @endif
        </div>
    </div>
</div>
@endif

<x-share-modal />

{{-- The guided tour, the first time a pilgrimage opens on this account.
     Mark, Change stops and End only point: they change the trip. --}}
<x-tour name="trip" wait-for=".is-map-ready" :steps="[
    ['.ap-head', 'head'],
    ['#apGrab', 'stops', true, '(max-width: 1024px)'],
    ['#stopList', 'list', false, '(min-width: 1025px)'],
    ['#markBtn', 'mark'],
    ['#editStopsBtn', 'edit'],
    ['.ap-end-btn', 'end'],
    ['#apRecenter', 'whole', true],
    ['#apShare', 'share'],
    ['#apLocate', 'follow', true],
]" />
@endsection

@push('scripts')
@if ($itinerary->status !== 'Completed')
<script>
    window.GIYA_EDIT_STOPS = {
        can: @json($canEditStops),
        stops: @json($editStops),
        urls: @json($editUrls),
        text: {
            drag: @json(__('giya.plan.drag_label', ['name' => ':name'])), dragHint: @json(__('giya.plan.drag_hint')),
            swap: @json(__('giya.plan.edit_swap')), remove: @json(__('giya.plan.edit_remove')),
            next: @json(__('giya.plan.edit_next')), end: @json(__('giya.plan.edit_end')),
            swapIn: @json(__('giya.plan.edit_swap_in')), swapFor: @json(__('giya.plan.edit_swap_for', ['name' => ':name'])),
            none: @json(__('giya.plan.edit_none')), allVisited: @json(__('giya.plan.edit_all_visited')),
            fail: @json(__('giya.plan.edit_fail')),
            already: @json(__('giya.plan.edit_already')),
        },
    };
</script>
<script src="{{ asset('assets/js/giya-edit-stops.js') }}?v={{ filemtime(public_path('assets/js/giya-edit-stops.js')) }}" defer></script>
@endif
<script src="{{ asset('assets/js/leaflet.js') }}?v={{ filemtime(public_path('assets/js/leaflet.js')) }}"></script>
<script src="{{ asset('assets/js/giya-leaflet.js') }}?v={{ filemtime(public_path('assets/js/giya-leaflet.js')) }}"></script>
<script>
/**
 * Active pilgrimage controller.
 *
 * Progress is persisted through the local Laravel API. The map is Leaflet,
 * so it shows real streets and the route follows roads when a routing key is
 * configured.
 */
const GiyaActive = window.GiyaActive = (function () {
    const points = {!! $points->toJson(JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};
    const stops = {!! $editStops->toJson(JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!};

    const csrf    = document.querySelector('meta[name="csrf-token"]').content;
    const markUrl = @js(route('plan.stop.visited'));
    const doneUrl = @js(route('plan.index'));

    const visited = new Set(stops.filter(s => s.visited).map(s => s.id));

    function current() {
        return stops.find(s => !visited.has(s.id)) || null;
    }

    /* Arrival is recorded automatically. A pilgrim standing at the church door
       should not have to tell the app they are there. */
    function announceArrival(stop, metres) {
        if (visited.has(stop.id)) return;

        const box = document.getElementById('arriveToast');
        const name = document.getElementById('arriveName');
        if (!box) return;

        name.textContent = stop.name;
        box.hidden = false;
        box.classList.add('is-open');
        box.dataset.stop = stop.id;

        mark(stop.id, true);    // record it (and leave a note in the bell); the toast offers an undo

        clearTimeout(announceArrival._t);
        announceArrival._t = setTimeout(function () {
            box.classList.remove('is-open');
            setTimeout(function () { box.hidden = true; }, 300);
        }, 9000);
    }

    /* ---- the distance pill and the notice bar ----

       The distance is a small pill in the map's bottom-left corner. It fades
       after a while so it does not sit on the route, and comes back whenever
       the distance changes. Notes about the trip go in the bar along the top. */
    const summaryEl = document.getElementById('routeSummary');
    let summaryTimer = null;

    /* The distance: a pill on the map on a computer; on a phone, a short
       line beside "Current stop", so the map is left clear. The panel keeps
       the latest one (no fading), and a distance from where the devotee is
       wins over the length of the whole route. */
    const distEl = document.getElementById('currentDist');
    let distFromHere = false;
    function showDistance(text, fromHere) {
        if (!distEl || !text || (distFromHere && !fromHere)) return;
        distFromHere = distFromHere || fromHere;
        distEl.textContent = text;
        distEl.hidden = false;
    }

    function showSummary(text) {
        if (!summaryEl || !text) return;
        if (summaryEl.textContent !== text || summaryEl.classList.contains('is-quiet')) {
            summaryEl.textContent = text;
            summaryEl.classList.remove('is-quiet');
        }
        clearTimeout(summaryTimer);
        summaryTimer = setTimeout(function () { summaryEl.classList.add('is-quiet'); }, 8000);
    }

    const noticeEl = document.getElementById('apNotice');
    const layoutEl = document.querySelector('.active-layout');

    function showNotice(text) {
        if (!noticeEl || !text) return;
        document.getElementById('apNoticeText').textContent = text;
        noticeEl.hidden = false;
        layoutEl && layoutEl.classList.add('has-notice');
        layoutEl && layoutEl.style.setProperty('--ap-notice-h', noticeEl.offsetHeight + 'px');
    }

    function hideNotice() {
        if (!noticeEl || noticeEl.hidden) return;
        noticeEl.hidden = true;
        layoutEl && layoutEl.classList.remove('has-notice');
    }

    document.getElementById('apNoticeClose').addEventListener('click', hideNotice);

    const liveMap = GiyaLeaflet.pilgrimage({
        element: 'activeMap',
        stops: points,

        labels: @json($mapLabels),

        /* What the sheet is covering, so the route is framed into the part
           of the map that can actually be seen. */
        viewPadding: function () {
            if (window.innerWidth > 1024) return null;

            /* The map runs behind the strip and the sheet on a phone, so the
               route is framed into the part between them. */
            const bar = document.querySelector('.active-sidebar');
            const strip = document.querySelector('.active-layout .ap-head');
            const map = document.getElementById('activeMap');
            const top = strip && map ? Math.max(8, strip.getBoundingClientRect().bottom - map.getBoundingClientRect().top + 8) : 8;
            return [top, (bar ? bar.getBoundingClientRect().height : 196) + 16];
        },
        currentId: (stops.find(s => !s.visited) || {}).id,
        onArrive: announceArrival,
        onStatus: function (message, kind) {
            if (kind === 'error') showNotice(message);
        },
        /* The location button shows when the map is turned and following. */
        onTurn: function (on) {
            const b = document.getElementById('apLocate');
            const label = on ? b.dataset.on : b.dataset.off;
            b.classList.toggle('is-on', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            b.title = label;
            b.setAttribute('aria-label', label);
            b.innerHTML = on ? '<i class="bi bi-compass-fill"></i>' : '<i class="bi bi-geo-alt-fill"></i>';
        },
        onLocated: function (here, next, distanceKm) {
            hideNotice();   // a fresh fix: "could not follow your location" is no longer true
            showSummary(@json(__('giya.plan.km_to', ['km' => ':km', 'name' => ':name']))
                .replace(':km', distanceKm.toFixed(1)).replace(':name', next.name));
            showDistance(@json(__('giya.plan.km_away', ['km' => ':km'])).replace(':km', distanceKm.toFixed(1)), true);
        },
        onRoads: function (d) {
            const text = (d.duration_min
                    ? @json(__('giya.plan.km_roads_min', ['km' => ':km', 'min' => ':min']))
                        .replace(':min', d.duration_min)
                    : @json(__('giya.plan.km_roads', ['km' => ':km'])))
                .replace(':km', d.distance_km);
            showSummary(text);
            showDistance(text, false);
        }
    });

    /* ---- map controls ---- */
    const apShell = document.querySelector('.active-layout');
    const apLocate = document.getElementById('apLocate');
    const apFull = document.getElementById('apFullscreen');

    apLocate.addEventListener('click', function () {
        apLocate.classList.add('is-busy');
        liveMap.toggleTurn(function () { apLocate.classList.remove('is-busy'); });
        setTimeout(function () { apLocate.classList.remove('is-busy'); }, 13000);
    });

    apFull.addEventListener('click', function () {
        const on = apShell.classList.toggle('is-fullscreen');
        apFull.innerHTML = on
            ? '<i class="bi bi-fullscreen-exit"></i>'
            : '<i class="bi bi-arrows-fullscreen"></i>';
        apFull.title = on ? @json(__('giya.common.exit_full')) : @json(__('giya.map.fullscreen'));
        document.body.style.overflow = on ? 'hidden' : '';
        setTimeout(function () { liveMap.map.invalidateSize(); }, 120);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && apShell.classList.contains('is-fullscreen')) apFull.click();
    });

    /* ---- the sheet, on a phone ----

       The sidebar becomes a panel over the map, and this is what opens it.
       Two heights: closed, which is the next church and Mark Visited, and
       open, which is the whole route. A drag moves between them and a press
       toggles - the press is the one that has to work, so it is a real
       button and the drag is layered on top.

       The height is written to the document element rather than kept in
       here, because the summary pill and the chat button have to stay clear
       of the sheet and neither of them is inside it.
    */
    const sheet = document.querySelector('.active-sidebar');
    const grab  = document.getElementById('apGrab');
    const head  = document.querySelector('.ap-head');

    /* Both heights are measured, never typed.

       They were typed: 104 for the strip and 196 for the closed sheet, in
       the JS and again in the stylesheet. Both went stale the moment their
       contents changed - the candle row is 46px where the progress bar it
       replaced was 8, so the strip clipped it; and a phone with a home
       indicator adds env(safe-area-inset-bottom) to the sheet's foot, so the
       real sheet is taller than 196 and the map's attribution, which reads
       the same number, printed itself across the church name.

       Anything that has to clear either one reads the property, so measuring
       once fixes every one of them at the same time. */
    /* A floor against a measurement taken before the strip has rendered, not
       a design value. It was 104 - the height the strip used to be - and once
       the strip folded to 63 the floor went on pushing the map 41px further
       down than the strip actually reaches, leaving a band of dead colour
       nobody asked for. Low enough now that only a genuinely broken
       measurement can hit it. */
    const HEAD_MIN = 40;
    const SHEET_MIN = 150;

    let SHEET_CLOSED = 196;

    function measureHead() {
        if (!head) return;

        // Only on the phone layout, where the strip is fixed over the map.
        if (getComputedStyle(head).position !== 'fixed') return;

        const layout = document.querySelector('.active-layout');
        if (!layout) return;

        /* The distance from the top of the layout to the bottom of the strip,
           which is what the map is inset by.

           Today that equals the strip's own height, because the layout and
           the fixed strip both start just below the navbar - swapping one
           formula for the other changes nothing and the probe says so. It is
           written this way because it is what the map actually needs, and the
           two stop being equal the moment the navbar height or the strip's
           offset changes. */
        const strip = head.getBoundingClientRect();
        const top = layout.getBoundingClientRect().top;

        const offset = Math.max(HEAD_MIN, Math.ceil(strip.bottom - top));

        /* On the layout, not on the document element.

           .active-layout declares --ap-head itself, and a custom property
           declared on a closer ancestor beats one inherited from further up.
           Publishing to documentElement therefore changed nothing for
           anything inside the layout - the measurement was correct, was
           written, and the map went on reading the stylesheet's 128px
           default. Setting it here is an inline declaration on the same
           element, which does win. */
        layout.style.setProperty('--ap-head', offset + 'px');
    }

    function measureSheet() {
        if (!sheet || sheet.classList.contains('is-open')) return;

        sheet.classList.add('is-measuring');
        const natural = Math.ceil(sheet.getBoundingClientRect().height);
        sheet.classList.remove('is-measuring');

        /* Clamped. A measurement taken mid-transition, or before a web font
           has swapped, can come back as something absurd, and a closed sheet
           that fills the screen takes the map with it. */
        SHEET_CLOSED = Math.min(Math.max(natural, SHEET_MIN), Math.round(window.innerHeight * 0.55));

        setSheet(SHEET_CLOSED);
    }

    function sheetOpenHeight() {
        const layout = document.querySelector('.active-layout');

        const headPx = parseInt(
            getComputedStyle(layout || document.documentElement).getPropertyValue('--ap-head'), 10
        ) || HEAD_MIN;

        // Enough of the map left to see where you are going.
        return Math.round(Math.min(window.innerHeight * 0.72, window.innerHeight - 64 - headPx - 24));
    }

    function setSheet(px) {
        document.documentElement.style.setProperty('--ap-sheet', Math.round(px) + 'px');
    }

    function remeasure() {
        measureHead();
        measureSheet();
    }

    remeasure();

    /* After the web fonts land, because a strip measured in the fallback face
       is a strip measured at the wrong height. */
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(remeasure);
    }

    window.addEventListener('resize', remeasure);
    window.addEventListener('orientationchange', function () {
        // After the rotation has actually happened, not as it is announced.
        setTimeout(remeasure, 250);
    });

    /* Measuring once at load is not enough, and the reason is not exotic: a
       stylesheet that arrives late, a church name that wraps to a second
       line, a translated button that is taller in Cebuano, or the safe-area
       padding a home indicator adds - any of them changes the sheet after
       the measurement and leaves the published height describing a sheet
       that no longer exists.

       So the parts are watched instead. Deliberately the parts and not the
       sheet: the sheet's own height is what this code sets, and observing
       something you set is a loop. The banner, the handle and the foot are
       sized by their contents and by nothing here. */
    if (window.ResizeObserver) {
        const watch = new ResizeObserver(function () {
            // Next frame - the observer fires mid-layout, and measuring the
            // sheet requires changing its height, which layout is busy with.
            window.requestAnimationFrame(remeasure);
        });

        /* border-box, not the default content-box. The safe-area inset a home
           indicator costs arrives as padding on .ap-foot, and padding does
           not move the content box at all - so the default observer watched
           the exact change it was added for and saw nothing. */
        sheet.querySelectorAll('.ap-grab, .ap-banner, .ap-foot').forEach(function (el) {
            watch.observe(el, { box: 'border-box' });
        });
    }

    function openSheet(open) {
        sheet.classList.toggle('is-open', open);
        grab.setAttribute('aria-expanded', open ? 'true' : 'false');
        setSheet(open ? sheetOpenHeight() : SHEET_CLOSED);

        // Once it has finished moving: the map is a different size, and the
        // part of it that can be seen is a different shape.
        setTimeout(function () {
            liveMap.map.invalidateSize();
            liveMap.frameAll();
        }, 300);
    }

    if (grab) {
        grab.addEventListener('click', function () {
            if (grab.dataset.dragged === '1') { grab.dataset.dragged = '0'; return; }
            openSheet(!sheet.classList.contains('is-open'));
        });

        let startY = 0, startH = 0, dragging = false;

        /* Touch and mouse events, not pointer events.

           Pointer events are the modern answer and they cost two days of
           this sheet not closing. Capture the press to the button and
           Chromium cancels the pointer on the spot, because the press landed
           on the bar inside it; capture nothing and the first downward move
           re-targets onto the banner and is cancelled there instead. Either
           way pointercancel arrived before the sheet had moved, the snap read
           a height that had not changed, and the sheet sprang back open -
           while dragging upwards worked perfectly, which is what made it look
           like a maths problem rather than an event one.

           touchmove and mousemove have none of that. They go to the document,
           they are not retargeted, and nothing cancels them. Two listeners
           instead of one is a small price for a gesture that works.

           The listeners live only for the length of the drag. */
        function pointY(e) {
            return e.touches && e.touches.length ? e.touches[0].clientY : e.clientY;
        }

        function onMove(e) {
            if (!dragging) return;

            const dy = startY - pointY(e);
            if (Math.abs(dy) > 6) grab.dataset.dragged = '1';

            // Up past the open height and down past the closed one do nothing:
            // a sheet that can be dragged off the screen is a sheet that can
            // take Mark Visited with it.
            setSheet(Math.max(SHEET_CLOSED, Math.min(sheetOpenHeight(), startH + dy)));

            // Stop the map panning under the finger that is moving the sheet.
            if (e.cancelable) e.preventDefault();
        }

        function endDrag() {
            if (!dragging) return;
            dragging = false;

            document.removeEventListener('mousemove', onMove);
            document.removeEventListener('mouseup', endDrag);
            document.removeEventListener('touchmove', onMove);
            document.removeEventListener('touchend', endDrag);
            document.removeEventListener('touchcancel', endDrag);

            sheet.classList.remove('is-dragging');

            // Snap to whichever it is nearer, so it never rests half-open.
            const h = sheet.getBoundingClientRect().height;
            openSheet(h > (SHEET_CLOSED + sheetOpenHeight()) / 2);
        }

        function startDrag(e) {
            /* Stops the browser starting a selection drag instead of ours.

               Without it exactly one move arrived and the stream went dead -
               the browser had taken the gesture to drag a text selection, and
               a mouse it has taken sends nothing back. Which is why the sheet
               opened by dragging and would not close: the upward drag ended
               over the handle, so the tap that follows a press did the work
               and it only looked like the drag had. */
            if (e.type === 'mousedown' && e.cancelable) e.preventDefault();

            dragging = true;
            startY = pointY(e);
            startH = sheet.getBoundingClientRect().height;
            grab.dataset.dragged = '0';
            sheet.classList.add('is-dragging');

            document.addEventListener('mousemove', onMove, { passive: false });
            document.addEventListener('mouseup', endDrag);
            document.addEventListener('touchmove', onMove, { passive: false });
            document.addEventListener('touchend', endDrag);
            document.addEventListener('touchcancel', endDrag);
        }

        grab.addEventListener('mousedown', startDrag);
        grab.addEventListener('touchstart', startDrag, { passive: true });

        // Rotating the phone changes what "open" means.
        window.addEventListener('resize', function () {
            if (sheet.classList.contains('is-open')) setSheet(sheetOpenHeight());
        });

        setSheet(SHEET_CLOSED);
    }

    /* Ask for location as soon as the pilgrimage opens. Without it nothing can
       tick itself, so it is asked for once, up front, with the reason visible
       on screen rather than as a bare browser prompt. */
    liveMap.track();

    document.getElementById('arriveUndo').addEventListener('click', function () {
        const box = document.getElementById('arriveToast');
        const id = Number(box.dataset.stop);

        if (id) unmark(id);

        box.classList.remove('is-open');
        setTimeout(function () { box.hidden = true; }, 300);
    });

    document.getElementById('apRecenter').addEventListener('click', function () {
        liveMap.frameAll();
    });

    function paintPins() {
        const cur = current();
        liveMap.refresh(Array.from(visited), cur ? cur.id : null);
    }

    function render() {
        const total = stops.length;
        const done  = visited.size;
        const pct   = total ? Math.round((done / total) * 100) : 0;
        const cur   = current();
        const next  = cur ? stops[stops.indexOf(cur) + 1] : null;

        document.getElementById('visitedCount').textContent  = done;
        window.GiyaCandles.grow(document.getElementById('candleRow'), total);
        window.GiyaCandles.set(document.getElementById('candleRow'), done);
        const countParts = @json(__('giya.plan.stops_visited', ['done' => ':done', 'total' => ':total'])).replace(':total', total).split(':done');
        const countNumber = document.createElement('span');
        countNumber.id = 'visitedCount'; countNumber.textContent = done;
        document.querySelector('.ap-count').replaceChildren(countParts[0], countNumber, countParts[1] || '');
        document.getElementById('progressLabel').textContent =
            @json(__('giya.plan.percent_done', ['pct' => ':pct'])).replace(':pct', pct);

        const banner  = document.getElementById('currentBanner');
        const doneB   = document.getElementById('doneBanner');
        const markBtn = document.getElementById('markBtn');

        if (cur) {
            banner.classList.remove('d-none');
            doneB.classList.add('d-none');
            markBtn.classList.remove('d-none');
            document.querySelector('.ap-foot').classList.remove('is-done');
            document.getElementById('currentName').textContent = cur.name;
            document.getElementById('currentNext').textContent =
                next ? @json(__('giya.common.next')) + ' → ' + next.name : @json(__('giya.plan.final_stop'));
        } else {
            banner.classList.add('d-none');
            doneB.classList.remove('d-none');
            markBtn.classList.add('d-none');
            document.querySelector('.ap-foot').classList.add('is-done');
        }

        document.getElementById('stopList').innerHTML = stops.map(function (s) {
            const isDone = visited.has(s.id);
            const isCur  = cur && cur.id === s.id;
            const dotBg  = isDone ? 'var(--primary)' : (isCur ? 'var(--gold-bg)' : '#F5E8D0');
            const inner  = isDone
                ? '<i class="bi bi-check-lg" style="color:var(--gold);font-size: 0.9375rem"></i>'
                : '<span style="font-size: .75rem;font-weight:700;color:' +
                  (isCur ? 'var(--primary)' : 'var(--text-muted)') + '">' + s.order + '</span>';

            return '<div class="stop-item' + (isCur ? ' is-current' : '') + '">' +
                '<span style="width:32px;height:32px;border-radius:50%;display:flex;align-items:center;' +
                'justify-content:center;flex-shrink:0;background:' + dotBg + '">' + inner + '</span>' +
                '<span style="flex:1;min-width:0">' +
                  '<span style="display:block;font-size: 0.8125rem;color:' + (isDone ? 'var(--text-muted)' : 'var(--text)') +
                  ';font-weight:' + (isCur ? '700' : '500') + (isDone ? ';text-decoration:line-through' : '') + '">' +
                  window.giyaEsc(s.name) + '</span>' +
                  '<span style="display:block;font-size: .75rem;color:var(--text-muted)">' + window.giyaEsc(s.location) + '</span>' +
                '</span>' +
                (isCur ? '<button type="button" onclick="GiyaActive.mark(' + s.id + ')" ' +
                         'style="padding:5px 11px;border-radius:8px;font-size: .75rem;font-weight:700;border:none;' +
                         'cursor:pointer;background:var(--primary);color:#fff;font-family:var(--font-body);' +
                         'flex-shrink:0">' + @json(__('giya.plan.mark_short')) + '</button>' : '') +
                '</div>';
        }).join('');

        paintPins();
    }

    /* Undo for a false arrival. GPS drifts, and a devotee walking past a
       church on their route should be able to say "not yet" without losing
       their place. */
    function unmark(stopId) {
        if (!visited.has(stopId)) return;

        visited.delete(stopId);
        render();

        fetch(markUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
            },
            body: JSON.stringify({ stop_id: stopId, undo: true }),
        }).then(function () {
            // The arrival note leaves the bell with the undo.
            if (window.GiyaNotifications) window.GiyaNotifications.refresh();
        }).catch(function () {
            // Put it back if the server did not accept the undo.
            visited.add(stopId);
            render();
        });
    }

    function mark(stopId, auto) {
        if (visited.has(stopId)) return;

        fetch(markUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
            },
            body: JSON.stringify(auto ? { stop_id: stopId, auto: true } : { stop_id: stopId }),
        })
        .then(response => response.ok ? response.json() : Promise.reject(response))
        .then(function (data) {
            visited.add(stopId);
            render();

            // The bell shows the "You have arrived" note straight away.
            if (auto && window.GiyaNotifications) window.GiyaNotifications.refresh();
            if (data.all_done) {
                // The last stop: ask how each church was, instead of only
                // offering the list of itineraries.
                setTimeout(openRate, 350);
                if (window.GiyaNotifications) window.GiyaNotifications.refresh();
            }
        })
        .catch(function () {
            GiyaConfirm.ask({
                title: @json(__('giya.plan.stop_fail_t')),
                message: @json(__('giya.plan.stop_fail_b')),
                ok: @json(__('giya.common.got_it')),
                cancel: 'Dismiss',
                tone: 'primary'
            });
        });
    }

    /* ---- "Rate your pilgrimage" ---- */
    const rateModal = document.getElementById('rateModal');
    const rateUrl   = @js(route('plan.ratings', $itinerary));
    const GIVEN     = @json($stops->mapWithKeys(fn ($s) => [$s->id => ($given[$s->church_id] ?? null) ? ['rating' => $given[$s->church_id]->rating, 'comment' => $given[$s->church_id]->comment] : null]));
    const STAR_LABEL = @json(__('giya.plan.rate_stars'));
    const COMMENT_PH = @json(__('giya.plan.rate_comment'));
    const PROGRESS   = @json(__('giya.plan.rate_progress', ['done' => ':done', 'total' => ':total']));
    const picked = {};

    function escapeHtml(v) {
        return String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function starsHtml(id, value) {
        let out = '<div class="rate-stars" role="radiogroup" data-stars="' + id + '">';
        for (let n = 1; n <= 5; n++) {
            out += '<button type="button" class="rate-star' + (n <= value ? ' is-on' : '') + '" role="radio"' +
                   ' aria-checked="' + (n === value) + '" data-star="' + n + '"' +
                   ' aria-label="' + escapeHtml(STAR_LABEL.replace(':n', n)) + '">★</button>';
        }
        return out + '</div>';
    }

    function openRate() {
        if (!rateModal) return;
        const done = stops.filter(function (s) { return visited.has(s.id); });

        document.getElementById('rateProgress').textContent =
            PROGRESS.replace(':done', done.length).replace(':total', stops.length);

        document.getElementById('rateList').innerHTML = done.map(function (s) {
            const g = GIVEN[s.id] || {};
            if (g.rating && !picked[s.id]) picked[s.id] = g.rating;
            return '<div class="rate-item">' +
                '<p class="rate-name">' + escapeHtml(s.name) + '</p>' +
                starsHtml(s.id, picked[s.id] || 0) +
                '<textarea class="giya-input rate-comment" rows="1" maxlength="2000" data-comment="' + s.id + '"' +
                ' placeholder="' + escapeHtml(COMMENT_PH) + '">' + escapeHtml(g.comment || '') + '</textarea>' +
            '</div>';
        }).join('');

        document.getElementById('rateForm').hidden = false;
        document.getElementById('rateThanks').hidden = true;
        document.getElementById('rateError').hidden = true;
        rateModal.hidden = false;
        document.body.classList.add('has-plan-modal');
    }

    function closeRate() {
        rateModal.hidden = true;
        document.body.classList.remove('has-plan-modal');
    }

    if (rateModal) {
        rateModal.addEventListener('click', function (e) {
            if (e.target.closest('[data-rate-later]') || e.target === rateModal) { closeRate(); return; }

            const star = e.target.closest('[data-star]');
            if (star) {
                const group = star.closest('[data-stars]');
                // A church's stop id, or "app" for GIYA itself.
                const id = group.dataset.stars === 'app' ? 'app' : Number(group.dataset.stars), n = Number(star.dataset.star);
                picked[id] = n;
                group.querySelectorAll('[data-star]').forEach(function (b) {
                    const k = Number(b.dataset.star);
                    b.classList.toggle('is-on', k <= n);
                    b.setAttribute('aria-checked', String(k === n));
                });
                document.getElementById('rateError').hidden = true;
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !rateModal.hidden) closeRate();
        });

        document.getElementById('rateSend').addEventListener('click', function () {
            const ratings = {};
            Object.keys(picked).forEach(function (id) {
                if (id === 'app') return;
                const box = rateModal.querySelector('[data-comment="' + id + '"]');
                ratings[id] = { rating: picked[id], comment: box ? box.value : '' };
            });
            const app = picked.app
                ? { rating: picked.app, comment: rateModal.querySelector('[data-comment="app"]').value }
                : null;

            if (!Object.keys(ratings).length && !app) {
                document.getElementById('rateError').hidden = false;
                return;
            }

            const btn = this;
            btn.disabled = true;

            fetch(rateUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ ratings: ratings, app: app }),
            })
            .then(function (r) { return r.ok ? r.json() : Promise.reject(r); })
            .then(function () {
                Object.keys(ratings).forEach(function (id) { GIVEN[id] = ratings[id]; });
                document.getElementById('rateForm').hidden = true;
                document.getElementById('rateThanks').hidden = false;
                if (window.GiyaNotifications) window.GiyaNotifications.refresh();
            })
            .catch(function () { document.getElementById('rateError').hidden = false; })
            .finally(function () { btn.disabled = false; });
        });

        // Arriving from the bell's "Rate the churches".
        if (@json($rateNow)) setTimeout(openRate, 300);
    }

    render();

    return {
        getStops: function () { return stops.map(s => ({ ...s, visited: visited.has(s.id) })); },
        updateStops: function (updated) {
            stops.splice(0, stops.length, ...updated);
            visited.clear();
            stops.forEach(s => { if (s.visited) visited.add(s.id); });
            points.splice(0, points.length, ...updated.filter(s => s.lat != null && s.lng != null));
            liveMap.replaceStops(points);
            distFromHere = false;
            if (distEl) distEl.hidden = true;
            if (summaryEl) summaryEl.textContent = '';
            render();
            if (!current()) openRate();
        },
        mark: mark,
        unmark: unmark,
        markCurrent: function () {
            const cur = current();
            if (cur) mark(cur.id);
        },
    };


})();
</script>
@endpush
