@extends('layouts.app')
@section('title', __('giya.plan.visita'))

@section('content')
<div class="page-wrap vi-page">

    <div class="d-flex align-items-center gap-3 flex-wrap mb-2">
        <h1 class="vi-h1" style="font-family:var(--font-title);margin:0">{{ __('giya.plan.visita_title') }}</h1>
        <span class="badge badge-brown">{{ __('giya.plan.traditionally') }}</span>
    </div>
    <p class="vi-lead" style="color:var(--text-muted);font-size: 0.875rem">
        {{ __('giya.plan.visita_lead') }}
    </p>

    @if ($atLimit)
        <div class="alert alert-warning">
            <i class="bi bi-lock-fill"></i>
            <span>You have reached the free limit of {{ \App\Http\Controllers\ItineraryController::FREE_LIMIT }} saved itineraries.
                  <a href="{{ route('upgrade') }}" style="font-weight:700;color:inherit;text-decoration:underline">{{ __('giya.plan.go_premium') }}</a> {{ __('giya.plan.premium_short') }}</span>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <i class="bi bi-exclamation-circle-fill"></i>
            <span>{{ $errors->first() }}</span>
        </div>
    @endif

    <form id="visitaForm" method="POST" action="{{ route('plan.store') }}">
        @csrf
        <input type="hidden" name="type" value="Visita Iglesia">
        <div id="stopsInputs"></div>

        <div style="display:grid;grid-template-columns:1fr 1.6fr;gap:28px" class="visita-grid">

            {{-- Left. On a phone this is the top of the page: the trip's
                 details come first, then the churches. --}}
            <div class="vi-side">
                <div class="card card-body mb-3 vi-details">
                    <div class="card-title">{{ __('giya.plan.itin_details') }}</div>
                    <div class="vi-details-fields">
                        <div class="field">
                            <label class="form-label-sm" for="vi-name">{{ __('giya.plan.route_name') }}</label>
                            <input id="vi-name" type="text" name="name" class="giya-input"
                                   value="{{ old('name', __('giya.plan.card_visita_title')) }}" required maxlength="200">
                        </div>
                        <div class="field">
                            <label class="form-label-sm" for="vi-date">{{ __('giya.plan.date') }}</label>
                            <input id="vi-date" type="date" name="scheduled_date" class="giya-input"
                                   value="{{ old('scheduled_date') }}" min="{{ now()->toDateString() }}">
                        </div>
                    </div>
                </div>

                {{-- The church count. A column card on a computer; on a phone
                     a slide bar that rises from the bottom, like the one on
                     the Map page, opened from the count button beside the
                     route's title. One set of controls serves both. --}}
                <div class="modal vi-sheet vi-count" id="countSheet" tabindex="-1" role="dialog" aria-labelledby="countSheetTitle">
                    <div class="modal-dialog">
                        <div class="modal-content vi-sheet-body">
                            <span class="vi-sheet-grab" aria-hidden="true"></span>
                            <div class="vi-sheet-head">
                                <h2 class="vi-sheet-title" id="countSheetTitle">{{ __('giya.plan.adjust_count') }}</h2>
                                <button type="button" class="vi-sheet-x" data-modal-close aria-label="{{ __('giya.common.close') }}"><i class="bi bi-x-lg"></i></button>
                            </div>
                            <p class="vi-sheet-note vi-count-note">{{ __('giya.plan.picker_seven') }}</p>
                            <div class="vi-count-step">
                                <button type="button" class="vi-step is-minus" onclick="GiyaVisita.step(-1)" aria-label="-1">−</button>
                                <div class="text-center">
                                    <div id="countValue" class="vi-count-n">7</div>
                                    <div style="font-size: .75rem;color:var(--text-muted)">{{ __('giya.plan.churches_word') }}</div>
                                </div>
                                <button type="button" class="vi-step is-plus" onclick="GiyaVisita.step(1)" aria-label="+1">+</button>
                            </div>
                            <div class="vi-count-presets">
                                @foreach ([5, 7, 9, 12] as $n)
                                    <button type="button" @class(['preset-btn', 'active' => $n === 7]) data-n="{{ $n }}"
                                            onclick="GiyaVisita.preset({{ $n }})">{{ $n }}</button>
                                @endforeach
                            </div>
                            <button type="button" class="btn btn-primary btn-w-full vi-sheet-done" data-modal-close>{{ __('giya.plan.picker_done') }}</button>
                        </div>
                    </div>
                </div>

            </div>

            {{-- Right --}}
            <div>
                <div class="card card-body vi-route">
                    <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                        <div style="min-width:0">
                            <div class="card-title" style="margin:0">{{ __('giya.plan.your_visita') }}</div>
                            <span id="countLabel" style="font-size: 0.75rem;color:var(--text-muted)">{{ __('giya.plan.stops_count', ['count' => 7]) }}</span>
                        </div>
                        {{-- Phones only: opens the church count slide bar. --}}
                        <button type="button" class="vi-count-open" data-modal-open="countSheet"
                                aria-label="{{ __('giya.plan.adjust_count') }}">
                            <svg class="vi-count-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4"/></svg>
                            <span><span id="countOpenN">7</span> {{ __('giya.plan.churches_word') }}</span>
                        </button>
                    </div>

                    {{-- The suggestion: the main churches of the towns nearest
                         the devotee, in driving order. Says where it measured
                         from, and asks for a town when the phone will not say. --}}
                    <div class="vi-suggest" id="viSuggest">
                        <p class="vi-suggest-note" id="viNote" role="status" aria-live="polite"></p>
                        {{-- Always shown, so the starting point can be changed at
                             any time: the first choice is the phone's own
                             position, then every municipality. --}}
                        <div class="vi-town" id="viTownPick">
                            <label for="viTown" class="form-label-sm">{{ __('giya.plan.visita_start_from') }}</label>
                            <select id="viTown" class="giya-input">
                                <option value="">{{ __('giya.plan.visita_my_location') }}</option>
                                @foreach ($startTowns as $t)
                                    <option value="{{ $t['id'] }}">{{ $t['town'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="button" class="btn btn-outline btn-sm vi-again" id="viAgain">
                            <i class="bi bi-arrow-repeat" aria-hidden="true"></i> {{ __('giya.plan.visita_suggest_again') }}
                        </button>
                    </div>

                    {{-- Each church has a swap button: it opens the slide bar
                         with every church, to go to a different one instead. --}}
                    <div id="churchList" style="display:flex;flex-direction:column;gap:8px"></div>

                </div>

                {{-- The two actions, in their own box under the route: the
                     last thing on the page, after the route has been looked over. --}}
                <div class="card card-body vi-actions-box">
                    <div class="vi-bar">
                        <button type="button" class="btn btn-primary vi-bar-start"
                                onclick="GiyaVisita.submit()" @disabled($atLimit)>
                            <i class="bi bi-giya-on-route"></i> {{ __('giya.plan.start') }}
                        </button>

                        {{-- The same trip on the map, before committing to it.
                             Not disabled at the free limit: looking is not
                             saving. Words only: a lone map icon did not say
                             what the button was for. --}}
                        <button type="button" class="btn btn-outline vi-bar-map" onclick="GiyaVisita.viewOnMap()">
                            {{ __('giya.plan.view_on_map') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    {{-- Swap Church: a sheet that slides up over the page (a centred pop-up on
         a computer), opened by the swap button on a church. It lists every
         church; tapping one takes the place of the church being swapped. --}}
    <div class="modal vi-sheet" id="addPicker" tabindex="-1" aria-hidden="true" role="dialog" aria-labelledby="addPickerTitle">
        <div class="modal-dialog">
            <div class="modal-content vi-sheet-body" id="addPickerBody">
                {{-- The handle: drag it (or the title row) down to close. --}}
                <span class="vi-sheet-grab" aria-hidden="true"></span>
                <div class="vi-sheet-head">
                    <h2 class="vi-sheet-title" id="addPickerTitle">{{ __('giya.plan.edit_swap') }}</h2>
                    <button type="button" class="vi-sheet-x" data-modal-close aria-label="{{ __('giya.common.close') }}"><i class="bi bi-x-lg"></i></button>
                </div>
                {{-- The colours in the list: how far each church is from the
                     one being swapped, nearest third to farthest third. --}}
                <ul class="vi-legend" aria-label="{{ __('giya.plan.picker_legend') }}">
                    <li><span class="vi-dot is-near" aria-hidden="true"></span>{{ __('giya.plan.picker_near') }}</li>
                    <li><span class="vi-dot is-mid" aria-hidden="true"></span>{{ __('giya.plan.picker_mid') }}</li>
                    <li><span class="vi-dot is-far" aria-hidden="true"></span>{{ __('giya.plan.picker_far') }}</li>
                </ul>
                <div class="vi-sheet-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" id="pickerSearch" class="giya-input" autocomplete="off"
                           placeholder="{{ __('giya.plan.picker_search') }}" aria-label="{{ __('giya.plan.picker_search') }}">
                </div>
                <div id="pickerList" class="vi-pick-list"></div>
            </div>
        </div>
    </div>
</div>

@push('head')
<style>
    /* The swap button on each church: two arrows, beside the remove button. */
    .vi-swap { width:34px; height:34px; border-radius:10px; margin-right:6px; border:none; cursor:pointer;
               background:var(--gold-bg); color:var(--primary); display:inline-flex; align-items:center; justify-content:center; }
    .vi-swap svg { width:18px; height:18px; }
    .vi-swap:hover { background:rgba(215,169,74,.3); }
    .vi-swap:focus-visible { outline:2px solid var(--primary); outline-offset:2px; }
    .vi-row .vi-swap { width:38px; height:38px; }
    html[data-theme="dark"] .vi-swap { background:rgba(215,169,74,.14); color:var(--gold-light, #E9C77E); }
    /* In the swap sheet: the church being replaced, those already in the route
       (shown, but not pickable twice) and the ones that can take its place. */
    .vi-pick.is-current { border-color:var(--primary); background:rgba(142,59,47,.06); }
    .vi-pick.is-taken { opacity:.55; cursor:default; }
    .vi-pick.is-taken:hover { border-color:var(--border); }
    .vi-pick-stop { margin-left:auto; flex-shrink:0; padding:3px 10px; border-radius:999px; background:var(--gold-bg);
                    color:var(--primary); font-size:.75rem; font-weight:700; font-variant-numeric:tabular-nums; }
    .vi-pick-go { margin-left:auto; flex-shrink:0; width:32px; height:32px; border-radius:50%; display:inline-flex;
                  align-items:center; justify-content:center; background:var(--gold-bg); color:var(--primary); }
    .vi-pick-go svg { width:16px; height:16px; }
    html[data-theme="dark"] .vi-pick.is-current { border-color:var(--gold-light, #E9C77E); background:rgba(233,199,126,.08); }
    html[data-theme="dark"] .vi-pick-stop, html[data-theme="dark"] .vi-pick-go { background:rgba(215,169,74,.14); color:var(--gold-light, #E9C77E); }
    /* Distance colours: blue is nearest, yellow in the middle, red farthest. */
    .vi-legend { display:flex; flex-wrap:wrap; gap:6px 16px; margin:0; padding:0; list-style:none;
                 font-size:.8125rem; font-weight:600; color:var(--text-muted); }
    .vi-legend li { display:inline-flex; align-items:center; gap:7px; }
    .vi-dot { width:12px; height:12px; border-radius:50%; flex-shrink:0; background:#9AA0A6; }
    .vi-dot.is-near, .vi-pick.is-near .vi-pick-icon { --band:#2F7FD8; }
    .vi-dot.is-mid,  .vi-pick.is-mid  .vi-pick-icon { --band:#E0A100; }
    .vi-dot.is-far,  .vi-pick.is-far  .vi-pick-icon { --band:#D0342C; }
    .vi-dot.is-near, .vi-dot.is-mid, .vi-dot.is-far { background:var(--band); }
    .vi-pick.is-near .vi-pick-icon, .vi-pick.is-mid .vi-pick-icon, .vi-pick.is-far .vi-pick-icon { color:var(--band) !important; }
    .vi-pick.is-near .vi-pick-place b, .vi-pick.is-mid .vi-pick-place b, .vi-pick.is-far .vi-pick-place b { color:var(--band); }
    .vi-pick.is-near { --band:#2F7FD8; } .vi-pick.is-mid { --band:#E0A100; } .vi-pick.is-far { --band:#D0342C; }
    .preset-btn { padding:6px 14px; border-radius:999px; font-size: 0.75rem; border:1.5px solid var(--border);
                  color:var(--text-muted); background:var(--bg); cursor:pointer; transition:all .18s;
                  font-family:var(--font-body); }
    .preset-btn.active { background:var(--primary); color:#fff; border-color:var(--primary); }
    /* One line per church: handle, number, name, remove. Nothing is ticked
       off here - a church cannot be seen before the pilgrimage has started,
       and a tick made here was never saved. That belongs to the itinerary
       once it is under way. */
    .vi-row { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:15px;
              border:1.5px solid rgba(142,59,47,.1); background:var(--bg); transition:box-shadow .18s, border-color .18s; }
    .vi-num { width:38px; height:38px; border-radius:11px; display:flex; align-items:center; justify-content:center;
              flex-shrink:0; background:var(--gold-bg); color:var(--primary); font-size:.8125rem; font-weight:700;
              font-variant-numeric:tabular-nums; }
    .vi-drop { width:34px; height:34px; border-radius:10px; background:rgba(212,24,61,.08); color:#D4183D;
               border:none; cursor:pointer; font-size:1rem; line-height:1; }
    .vi-drop:hover { background:rgba(212,24,61,.16); }
    html[data-theme="dark"] .vi-row { background:var(--surface-2); }
    html[data-theme="dark"] .vi-num { background:rgba(215,169,74,.14); color:var(--gold-light, #E9C77E); }

    .vi-h1 { font-size:1.75rem; }
    .vi-lead { margin:0 0 28px; }
    .vi-details-fields .field:last-child { margin-bottom:0; }

    /* The church count: stepper and presets. */
    .vi-count-step { display:flex; align-items:center; gap:22px; }
    .vi-count-n { font-family:var(--font-display); font-size:1.875rem; font-weight:700; color:var(--primary); line-height:1;
                  min-width:2ch; font-variant-numeric:tabular-nums; }
    .vi-step { width:44px; height:44px; border-radius:12px; border:none; cursor:pointer; font-size:1.25rem; font-weight:700;
               font-family:var(--font-body); }
    .vi-step.is-minus { background:var(--gold-bg); color:var(--primary); }
    .vi-step.is-plus  { background:var(--primary); color:#fff; }
    .vi-count-presets { display:flex; gap:8px; flex-wrap:wrap; }
    /* A soft gold pill: the sliders icon, then "7 churches". */
    .vi-count-open { display:none; flex-shrink:0; align-items:center; gap:8px; height:40px; padding:0 16px; border-radius:999px;
                     border:0; background:var(--gold-bg); color:var(--primary); cursor:pointer;
                     font-family:var(--font-body); font-size:.875rem; font-weight:700; white-space:nowrap; }
    .vi-count-open:hover { background:rgba(215,169,74,.3); }
    .vi-count-open:focus-visible { outline:2px solid var(--primary); outline-offset:2px; }
    .vi-count-ico { width:16px; height:16px; flex-shrink:0; }
    html[data-theme="dark"] .vi-count-open { background:var(--surface-2); color:var(--text); }

    .vi-actions-box { margin-top:14px; }
    .vi-bar { display:flex; gap:8px; }
    .vi-bar-start { flex:1; min-width:0; }
    .vi-bar-map { flex-shrink:0; }

    /* A computer: the count is a card in the column, not a pop-up. */
    @media (min-width: 951px) {
        .modal.vi-count { position:static; display:block; padding:0; margin-bottom:1rem; background:none;
                          -webkit-backdrop-filter:none; backdrop-filter:none; z-index:auto; }
        .vi-count .modal-dialog { max-width:none; }
        .vi-count .vi-sheet-body { max-height:none; overflow:visible; animation:none; border-radius:var(--radius-xl);
                                   border:1px solid var(--border-light); box-shadow:var(--shadow-md); }
        .vi-count .vi-sheet-title { font-size:1rem; }
        .vi-count .vi-sheet-head { touch-action:auto; }
        .vi-count .vi-sheet-x, .vi-count .vi-sheet-done, .vi-count .vi-count-note, .vi-count .vi-sheet-grab { display:none; }
    }
    .route-btn { background:none; border:none; cursor:pointer; padding:2px; line-height:1; }
    /* minmax(0, 1fr), not 1fr: a grid column's default min-width is auto,
       so it refuses to shrink below the widest thing inside it. On a phone
       that pushed this column to 397px inside a 358px grid and scrolled the
       whole page sideways - in English, and 7px further in Cebuano, where
       the words are longer. */
    /* The drag handle: six dots, a finger's width wide. */
    .vi-grip { flex-shrink: 0; width: 28px; height: 42px; margin-left: -4px; display: inline-flex; align-items: center;
               justify-content: center; border: 0; border-radius: 8px; background: none; color: var(--text-muted);
               cursor: grab; touch-action: none; -webkit-user-select: none; user-select: none; }
    .vi-grip svg { width: 10px; height: 16px; fill: currentColor; }
    .vi-grip:hover { color: var(--primary); background: rgba(142,59,47,.06); }
    .vi-grip:focus-visible { outline: 2px solid var(--primary); outline-offset: 1px; }
    #churchList.is-sorting { -webkit-user-select: none; user-select: none; }
    #churchList.is-sorting .vi-grip { cursor: grabbing; }
    .vi-row.is-dragging { position: relative; z-index: 2; box-shadow: 0 14px 30px rgba(60, 25, 15, .22);
                          border-color: var(--primary); cursor: grabbing; }
    html[data-theme="dark"] .vi-row.is-dragging { box-shadow: 0 10px 24px rgba(0, 0, 0, .5); }

    /* Add a Church: the church icon, and type sized to be read on a phone. */
    .vi-pick-list { display: flex; flex-direction: column; gap: 8px; max-height: min(360px, 55vh); overflow-y: auto; padding-right: 2px; }
    .vi-pick { display: flex; align-items: center; gap: 12px; width: 100%; padding: 11px 12px; border-radius: 12px;
               background: var(--bg); border: 1px solid var(--border); cursor: pointer; text-align: left; font-family: var(--font-body); }
    .vi-pick:hover { border-color: var(--primary); }
    .vi-pick:focus-visible { outline: 2px solid var(--primary); outline-offset: 2px; }
    .vi-pick-icon { width: 38px; height: 38px; flex-shrink: 0; border-radius: 10px; display: inline-flex; align-items: center;
                    justify-content: center; background: var(--gold-bg); font-size: 1.125rem; }
    .vi-pick-text { min-width: 0; }
    .vi-pick-name { display: block; font-size: .9375rem; font-weight: 600; line-height: 1.35; color: var(--text); }
    .vi-pick-place { display: block; margin-top: 2px; font-size: .8125rem; line-height: 1.4; color: var(--text-muted); }
    .vi-pick-empty { margin: 0; padding: 8px; font-size: .875rem; color: var(--text-muted); }
    html[data-theme="dark"] .vi-pick { background: var(--surface); }
    html[data-theme="dark"] .vi-pick-icon { background: rgba(215,169,74,.14); }
    .vi-suggest { display: flex; flex-direction: column; gap: 10px; margin: 0 0 14px; padding: 12px 14px;
                  border-radius: 13px; background: var(--gold-bg); }
    .vi-suggest-note { margin: 0; font-size: .8125rem; line-height: 1.5; color: var(--text); }
    .vi-suggest-note:empty { display: none; }
    .vi-town { display: flex; flex-direction: column; gap: 4px; }
    .vi-town .giya-input { opacity: 1; background: #fff; color: var(--text); border-color: rgba(142,59,47,.35);
                           font-size: .9375rem; height: 46px; }
    html[data-theme="dark"] .vi-town .giya-input { background: var(--surface); }
    .vi-again.is-busy i { animation: vi-spin .6s linear; }
    @keyframes vi-spin { to { transform: rotate(360deg); } }
    .vi-again { align-self: flex-start; }
    html[data-theme="dark"] .vi-suggest { background: var(--surface-2); }
    @media (max-width: 950px) {
        /* One column, in the page's own order: the trip's details, then the
           churches. The count is in its slide bar and the two actions are
           pinned to the bottom, so the churches get the rest of the screen. */
        .visita-grid { grid-template-columns: minmax(0, 1fr) !important; gap: 14px !important; }
        .vi-count-open { display: inline-flex; }
        /* The slide bar uses its whole width: wide − and + either side of
           a big number, and the four presets in one even row. */
        .vi-count .vi-count-step { gap: 12px; margin-bottom: 14px; }
        .vi-count .vi-step { flex: 1; width: auto; height: 64px; border-radius: 16px; font-size: 1.75rem; }
        .vi-count .vi-count-step > .text-center { flex: 0 0 auto; min-width: 96px; }
        .vi-count .vi-count-n { font-size: 3rem; }
        .vi-count .vi-count-presets { display: grid; grid-template-columns: repeat(4, 1fr); margin-bottom: 14px; }
        .vi-count .vi-count-note { text-align: center; }
        .vi-count .preset-btn { padding: 0; height: 48px; font-size: 1rem; }
        /* Phones and tablets alike: the count rises from the bottom edge,
           edge to edge, and never taller than the screen (a short phone, or
           one held sideways, scrolls inside it). */
        .modal.vi-count { align-items: flex-end; padding: 0; }
        .modal.vi-count .modal-dialog { width: 100%; max-width: 100vw; margin: 0; }
        .vi-count .vi-sheet-body {
            border-radius: 22px 22px 0 0; max-height: 92vh; max-height: 92dvh; overflow-y: auto;
            padding: 16px 16px calc(16px + env(safe-area-inset-bottom));
            animation: vi-sheet-up .22s cubic-bezier(.2, .8, .2, 1);
        }
        .vi-count .vi-sheet-body > *:not(.vi-sheet-grab) { width: 100%; max-width: 576px; align-self: center; }
        .vi-count .vi-sheet-grab {
            display: block; align-self: center; position: relative; width: 44px; height: 5px; min-height: 5px;
            flex-shrink: 0; margin: -4px 0 2px; border-radius: 3px; background: #D5C8BC; cursor: grab; touch-action: none;
        }
        .vi-count .vi-sheet-head { justify-content: center; }
        .vi-count .vi-sheet-x { display: none; }
        .vi-count .vi-count-step, .vi-count .vi-count-presets { margin-bottom: 0; }
        .vi-side .vi-details { margin-bottom: 0 !important; }
    }
    @media (max-width: 600px) {
        .page-wrap.vi-page { padding: 16px 12px 20px; }
        .vi-h1 { font-size: 1.5rem; }
        .vi-lead { margin: 0 0 14px; font-size: .8125rem !important; }
        .vi-page .card-body { padding: 14px; }
        .vi-page .vi-route.card-body { padding: 14px 10px; }
        /* Name and date side by side when there is room for the date. */
        .vi-details-fields { display: grid; grid-template-columns: minmax(0, 1fr) minmax(150px, .8fr); gap: 10px; }
        .vi-details-fields .field { margin-bottom: 0; }
        .vi-details .giya-input { padding: 11px 12px; }
    }
    @media (max-width: 370px) {
        .vi-details-fields { grid-template-columns: minmax(0, 1fr); }
    }
</style>
@endpush

@php
    // Built here, not inside @json(...): Blade matches the directive's
    // brackets textually and a closure in there defeats it.
    $visitaChurches = $churches->map(fn ($c) => [
        'id'       => $c->id,
        'name'     => $c->name,
        'location' => $c->location,
        'color'    => $c->color(),
        'lat'      => $c->latitude !== null ? (float) $c->latitude : null,
        'lng'      => $c->longitude !== null ? (float) $c->longitude : null,
        // The mother church of its municipality: what the suggestion is built from.
        'major'    => (bool) $c->is_major,
        'town'     => \App\Services\RoutePlanner::townName((string) ($c->municipality ?: $c->location)),
    ])->values();

@endphp
@push('scripts')
<script>
const GiyaVisita = (function () {
        const esc = window.giyaEsc;
        // Encoded with Blade's json directive rather than a raw toJson(): a
        // plain toJson() leaves a closing script tag in a church name intact,
        // which would end this script block early.
        const all = @json($visitaChurches);
    /* Seven churches is the tradition, and the starting point. A route
       coming back from the map replaces it - the devotee has already chosen
       there, and re-imposing seven would throw their choice away. */
    const returning = @json($preset);

    let list = returning.slice();

    /* ---- Suggesting the churches ----
       The main church (is_major) of each of the nearest towns, one per town,
       measured from the phone's position or a town the devotee picks. A
       main church more than NEAR_KM away does not count as near: the nearest
       other churches fill those places instead. Then the route is put in
       driving order, nearest first and each next one closest to the last. */
    const NEAR_KM = 40;
    const T = {
        locating:  @json(__('giya.plan.visita_locating')),
        nearYou:   @json(__('giya.plan.visita_near_you')),
        nearTown:  @json(__('giya.plan.visita_near_town')),
        plusYou:   @json(__('giya.plan.visita_near_you_plus')),
        plusTown:  @json(__('giya.plan.visita_near_town_plus')),
        noLoc:     @json(__('giya.plan.visita_no_location')),
        dragLabel: @json(__('giya.plan.drag_label')),
        dragHint:  @json(__('giya.plan.drag_hint')),
        swap:      @json(__('giya.plan.edit_swap')),
        swapFor:   @json(__('giya.plan.edit_swap_for')),
    };
    let origin = null;      // { lat, lng, town } once known
    let target = list.length || 7;

    function km(a, b) {
        const r = Math.PI / 180, dLat = (b.lat - a.lat) * r, dLng = (b.lng - a.lng) * r;
        const h = Math.sin(dLat / 2) ** 2 + Math.cos(a.lat * r) * Math.cos(b.lat * r) * Math.sin(dLng / 2) ** 2;
        return 12742 * Math.asin(Math.sqrt(h));
    }

    /** Every church in the order it should be suggested, and whether the top n needed filling. */
    function ranked(n, skip) {
        const placed = all.filter(c => c.lat != null && c.lng != null && !(skip || []).includes(c.id))
            .map(c => ({ c: c, d: km(origin, c) }))
            .sort((x, y) => x.d - y.d);
        const out = [], towns = new Set();
        placed.forEach(function (x) {
            if (!x.c.major || x.d > NEAR_KM) return;
            const town = (x.c.town || '').toLowerCase() || ('#' + x.c.id);
            if (towns.has(town)) return;
            towns.add(town);
            out.push(x.c);
        });
        placed.forEach(function (x) { if (!out.includes(x.c)) out.push(x.c); });
        return { churches: out };
    }

    /** Nearest-next order, beginning from a point (the start, or the first church). */
    function drivingOrder(churches, from) {
        const rest = churches.slice(), ordered = [];
        let here = from || origin;
        while (rest.length) {
            let best = 0, bestKm = Infinity;
            rest.forEach(function (c, i) { const d = km(here, c); if (d < bestKm) { bestKm = d; best = i; } });
            here = rest.splice(best, 1)[0];
            ordered.push(here);
        }
        return ordered;
    }

    function note(text) { document.getElementById('viNote').textContent = text; }

    // Say exactly what was picked: how many towns' main churches, and how
    // many other churches made up the number when there were not enough.
    function describe() {
        const mains = list.filter(c => c.major && km(origin, c) <= NEAR_KM).length;
        const extra = list.length - mains;
        const tpl = extra > 0
            ? (origin.town ? T.plusTown : T.plusYou)
            : (origin.town ? T.nearTown : T.nearYou);
        note(tpl.replace(':count', mains).replace(':total', list.length).replace(':town', origin.town || ''));
    }

    function suggest(n) {
        if (!origin) return false;
        target = n;
        const r = ranked(n);
        list = drivingOrder(r.churches.slice(0, n));
        describe();
        render();
        return true;
    }

    function shuffle(a) {
        a = a.slice();
        for (let i = a.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [a[i], a[j]] = [a[j], a[i]];
        }
        return a;
    }

    /* Suggest again: church 1 stays, and churches 2 to the last (the 7th, and
       any past it) are drawn afresh from the nearest ones, preferring churches
       that were not in the route a moment ago - so every tap changes them. The
       count stays the same. */
    function reshuffle(n) {
        if (!origin) return false;
        if (!list.length) return suggest(n);
        target = n;
        const first = list[0];
        const before = new Set(list.slice(1).map(c => c.id));
        const pool = ranked(n, [first.id]).churches.slice(0, Math.max(3 * (n - 1), n + 4));
        const fresh = shuffle(pool.filter(c => !before.has(c.id)));
        const again = shuffle(pool.filter(c => before.has(c.id)));
        list = [first].concat(drivingOrder(fresh.concat(again).slice(0, n - 1), first));
        describe();
        render();
        return true;
    }

    const townSel = document.getElementById('viTown');

    // The phone would not say where it is: ask for a town instead. The
    // dropdown is always on the page; this just says to use it.
    function askForTown() {
        origin = null;
        note(T.noLoc);
        townSel.value = '';
    }

    function locate(then) {
        if (!navigator.geolocation) { askForTown(); return; }
        note(T.locating);
        navigator.geolocation.getCurrentPosition(function (pos) {
            origin = { lat: pos.coords.latitude, lng: pos.coords.longitude, town: null };
            townSel.value = '';
            suggest(list.length || target);
            if (then) then();
        }, askForTown, { enableHighAccuracy: false, timeout: 9000, maximumAge: 600000 });
    }

    // The starting point as the dropdown has it: a town, or (empty) the phone.
    function fromDropdown() {
        const c = all.find(x => x.id === Number(townSel.value));
        if (c && c.lat != null && c.lng != null) origin = { lat: c.lat, lng: c.lng, town: c.town };
        return !!c;
    }

    // Show that the route was just rebuilt: every row glows for a moment.
    function flash() {
        document.querySelectorAll('#churchList .vi-row').forEach(function (row) {
            row.classList.remove('is-new'); void row.offsetWidth; row.classList.add('is-new');
            setTimeout(() => row.classList.remove('is-new'), 2200);
        });
        const first = document.querySelector('#churchList .vi-row');
        if (first) first.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    townSel.addEventListener('change', function () {
        if (fromDropdown()) suggest(list.length || target);
        else locate();          // the blank option = where I am now
    });
    document.getElementById('viAgain').addEventListener('click', function () {
        const btn = this;
        btn.classList.remove('is-busy'); void btn.offsetWidth; btn.classList.add('is-busy');
        // From whatever the dropdown says now: church 1 stays, the rest change.
        fromDropdown();
        if (origin) { reshuffle(list.length || target); flash(); }
        else locate(flash);
    });

    /* Two arrows, one each way: the swap button's icon. */
    const SWAP_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M4 8h15M15 4l4 4-4 4M20 16H5M9 12l-4 4 4 4"/></svg>';

    function render() {
        const total = list.length;

        document.getElementById('countValue').textContent = total;
        document.getElementById('countOpenN').textContent = total;
        document.getElementById('countLabel').textContent = @json(__('giya.plan.stops_count', ['count' => ':count'])).replace(':count', total);
        // The preset that matches the route is the lit one, however it got there.
        document.querySelectorAll('.preset-btn').forEach(b => b.classList.toggle('active', Number(b.dataset.n) === total));

        document.getElementById('churchList').innerHTML = list.map(function (c, i) {
            return '<div class="vi-row" data-i="' + i + '">' +
                '<button type="button" class="vi-grip" aria-label="' + esc(T.dragLabel.replace(':name', c.name)) + '" title="' + esc(T.dragHint) + '">' +
                  '<svg viewBox="0 0 10 16" aria-hidden="true" focusable="false"><circle cx="2.5" cy="2.5" r="1.5"/><circle cx="7.5" cy="2.5" r="1.5"/><circle cx="2.5" cy="8" r="1.5"/><circle cx="7.5" cy="8" r="1.5"/><circle cx="2.5" cy="13.5" r="1.5"/><circle cx="7.5" cy="13.5" r="1.5"/></svg>' +
                '</button>' +
                '<span class="vi-num">' + (i + 1) + '</span>' +
                '<span class="vi-info" style="flex:1;min-width:0">' +
                  '<span style="display:block;font-size: 0.875rem;font-weight:600;line-height:1.35;color:var(--text)">' + esc(c.name) + '</span>' +
                  '<span style="display:block;font-size: .75rem;color:var(--text-muted);margin-top:2px">' + esc(c.location) + '</span>' +
                '</span>' +
                '<span class="vi-actions" style="display:flex;align-items:center;flex-shrink:0">' +
                  '<button type="button" class="vi-swap" aria-label="' + esc(T.swap + ': ' + c.name) + '" title="' + esc(T.swap) + '" onclick="GiyaVisita.openSwap(' + i + ')">' + SWAP_ICON + '</button>' +
                  '<button type="button" class="vi-drop" aria-label="Remove" onclick="GiyaVisita.drop(' + i + ')">×</button>' +
                '</span></div>';
        }).join('');
    }

    /* ---- Dragging to reorder ----
       Pointer events, so one piece of code serves a mouse, a finger and a
       pen. The row moves in the page while it is dragged; the route is
       re-ordered from the rows when it is let go. The handle has
       touch-action: none so dragging it does not scroll the page; near the
       top or bottom of the screen the page scrolls along. On a keyboard the
       handle moves its church with the up and down arrow keys. */
    const listEl = document.getElementById('churchList');
    let drag = null;

    /* The whole box lifts and follows the finger; the boxes it passes slide
       up or down to make room, and on letting go it glides into its new
       place. Nothing is moved in the page until then, so the motion is
       smooth rather than jumping from slot to slot. */
    const SLIDE = 'transform .2s cubic-bezier(.2, .8, .2, 1)';
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    listEl.addEventListener('pointerdown', function (e) {
        const grip = e.target.closest('.vi-grip');
        if (!grip || (e.pointerType === 'mouse' && e.button !== 0)) return;
        e.preventDefault();
        const row = grip.closest('.vi-row');
        const rows = Array.from(listEl.querySelectorAll('.vi-row'));
        const rects = rows.map(r => r.getBoundingClientRect());
        const from = rows.indexOf(row);
        const gap = rows.length > 1 ? Math.max(0, rects[1].top - rects[0].bottom) : 10;
        drag = { row: row, grip: grip, pointer: e.pointerId, rows: rows, rects: rects, from: from, to: from,
                 gap: gap, y0: e.clientY, s0: window.scrollY, dy: 0 };
        grip.setPointerCapture(e.pointerId);
        rows.forEach(r => { r.style.transition = (r === row || still) ? 'none' : SLIDE; });
        row.classList.add('is-dragging');
        listEl.classList.add('is-sorting');
    });

    function moveTo(e) {
        const d = drag;
        d.dy = e.clientY - d.y0 + (window.scrollY - d.s0);
        d.row.style.transform = 'translateY(' + d.dy + 'px) scale(1.02)';

        // Where the box's middle is now, against where the others' middles were.
        const mid = d.rects[d.from].top + d.rects[d.from].height / 2 + d.dy;
        let to = 0;
        d.rows.forEach((r, i) => { if (i !== d.from && d.rects[i].top + d.rects[i].height / 2 < mid) to++; });
        d.to = to;

        const step = d.rects[d.from].height + d.gap;
        d.rows.forEach((r, i) => {
            if (i === d.from) return;
            let shift = 0;
            if (d.from < to && i > d.from && i <= to) shift = -step;
            if (d.from > to && i >= to && i < d.from) shift = step;
            r.style.transform = shift ? 'translateY(' + shift + 'px)' : '';
        });
    }

    listEl.addEventListener('pointermove', function (e) {
        if (!drag || e.pointerId !== drag.pointer) return;
        e.preventDefault();
        moveTo(e);
        const edge = 70;
        if (e.clientY < edge) window.scrollBy(0, -14);
        else if (e.clientY > window.innerHeight - edge) window.scrollBy(0, 14);
    });

    function finishDrag(e) {
        if (!drag || (e && e.pointerId !== drag.pointer)) return;
        const d = drag;
        drag = null;
        listEl.classList.remove('is-sorting');

        // Glide into the slot it was dropped on, then re-order for real.
        let land = 0;
        if (d.to > d.from) for (let i = d.from + 1; i <= d.to; i++) land += d.rects[i].height + d.gap;
        if (d.to < d.from) for (let i = d.to; i < d.from; i++) land -= d.rects[i].height + d.gap;
        d.row.style.transition = still ? 'none' : SLIDE;
        d.row.style.transform = 'translateY(' + land + 'px)';

        setTimeout(function () {
            d.row.classList.remove('is-dragging');
            d.rows.forEach(r => { r.style.transition = ''; r.style.transform = ''; });
            if (d.to !== d.from) {
                const moved = list.splice(d.from, 1)[0];
                list.splice(d.to, 0, moved);
            }
            render();
        }, still ? 0 : 200);
    }
    listEl.addEventListener('pointerup', finishDrag);
    listEl.addEventListener('pointercancel', finishDrag);

    listEl.addEventListener('keydown', function (e) {
        const grip = e.target.closest('.vi-grip');
        if (!grip || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
        e.preventDefault();
        const i = Number(grip.closest('.vi-row').dataset.i), t = i + (e.key === 'ArrowUp' ? -1 : 1);
        if (t < 0 || t >= list.length) return;
        [list[i], list[t]] = [list[t], list[i]];
        render();
        const again = listEl.querySelector('.vi-row[data-i="' + t + '"] .vi-grip');
        if (again) again.focus();
    });

    /* ---- Swap sheet ----
       Opened by the swap button on a church. It lists every church, nearest
       to the one being swapped first, and searchable by name or town. Tapping
       one takes the place of that church, keeping its stop number. Churches
       already in the route are listed too, with their stop number, but cannot
       be picked twice. */
    let swapAt = null;     // index in the route of the church being swapped
    const P = {
        added:   @json(__('giya.plan.picker_added')),
        add:     @json(__('giya.plan.picker_add')),
        none:    @json(__('giya.plan.picker_none')),
    };

    function refreshPicker() {
        const box = document.getElementById('pickerList');
        if (swapAt === null || !list[swapAt]) { box.innerHTML = ''; return; }
        const q = (document.getElementById('pickerSearch').value || '').trim().toLowerCase();
        const cur = list[swapAt];
        const hasPos = cur.lat != null && cur.lng != null;
        const dist = c => (hasPos && c.lat != null && c.lng != null) ? km(cur, c) : null;
        const stopOf = c => list.findIndex(x => x.id === c.id);

        // Near, middle or far: thirds of every church by distance from this one,
        // worked out before searching so a colour never changes as you type.
        const band = {};
        const byDist = all.filter(c => c.id !== cur.id && dist(c) !== null).sort((a, b) => dist(a) - dist(b));
        byDist.forEach((c, i) => { band[c.id] = i < byDist.length / 3 ? 'is-near' : i < byDist.length * 2 / 3 ? 'is-mid' : 'is-far'; });

        let shown = all.slice();
        if (q) shown = shown.filter(c => (c.name + ' ' + (c.town || '') + ' ' + (c.location || '')).toLowerCase().includes(q));
        shown.sort((a, b) => {
            // The church being swapped first, then the free ones nearest to it,
            // then the churches already in the route, in route order.
            if (a.id === cur.id) return -1;
            if (b.id === cur.id) return 1;
            const ta = stopOf(a), tb = stopOf(b);
            if (ta !== -1 || tb !== -1) return ta === -1 ? -1 : tb === -1 ? 1 : ta - tb;
            const da = dist(a), db = dist(b);
            if (da !== null && db !== null) return da - db;
            if (da !== null) return -1;
            if (db !== null) return 1;
            return a.name.localeCompare(b.name);
        });

        box.innerHTML = shown.length
            ? shown.map(c => {
                const isCur = c.id === cur.id, stop = stopOf(c), taken = !isCur && stop !== -1, d = isCur ? null : dist(c);
                const right = isCur
                    ? '<span class="vi-pick-tick is-on" aria-hidden="true"><i class="bi bi-check-lg"></i></span>'
                    : taken
                        ? '<span class="vi-pick-stop" aria-hidden="true">#' + (stop + 1) + '</span>'
                        : '<span class="vi-pick-go" aria-hidden="true">' + SWAP_ICON + '</span>';
                return '<button type="button" class="vi-pick' + (isCur ? ' is-current' : '') + (taken ? ' is-taken' : '') + (!isCur && band[c.id] ? ' ' + band[c.id] : '') + '"' +
                    (taken ? ' disabled' : '') +
                    ' onclick="GiyaVisita.pick(' + c.id + ')">' +
                    '<span class="vi-pick-icon" style="color:' + esc(c.color) + '"><i class="bi bi-giya-spires" aria-hidden="true"></i></span>' +
                    '<span class="vi-pick-text"><span class="vi-pick-name">' + esc(c.name) + '</span>' +
                    '<span class="vi-pick-place">' + esc(c.location || c.town || '') +
                    (d !== null ? ' · <b>' + (d < 10 ? d.toFixed(1) : Math.round(d)) + ' km</b>' : '') + '</span></span>' +
                    right +
                    (isCur || taken ? '<span class="visually-hidden">' + esc(P.added) + '</span>' : '') +
                    '</button>';
            }).join('')
            : '<p class="vi-pick-empty">' + esc(P.none) + '</p>';
    }

    (function () {
        document.getElementById('pickerSearch').addEventListener('input', refreshPicker);

        /* Swipe down to close, as on any phone sheet: drag the handle or the
           title row. It follows the finger; let go past 90px (or with a quick
           flick) and it closes, otherwise it springs back. */
        const body = document.getElementById('addPickerBody');
        let y0 = null, dy = 0, t0 = 0;
        function startDrag(e) {
            if (e.target.closest('button')) return;
            y0 = e.clientY; dy = 0; t0 = Date.now();
            body.style.transition = 'none';
            if (body.setPointerCapture) body.setPointerCapture(e.pointerId);
        }
        body.querySelector('.vi-sheet-grab').addEventListener('pointerdown', startDrag);
        body.querySelector('.vi-sheet-head').addEventListener('pointerdown', startDrag);
        body.addEventListener('pointermove', function (e) {
            if (y0 === null) return;
            dy = Math.max(0, e.clientY - y0);
            body.style.transform = 'translateY(' + dy + 'px)';
        });
        function endDrag() {
            if (y0 === null) return;
            const quick = dy > 30 && (dy / Math.max(1, Date.now() - t0)) > 0.6;
            y0 = null;
            body.style.transition = 'transform .2s ease';
            if (dy > 90 || quick) {
                body.style.transform = 'translateY(100%)';
                setTimeout(function () {
                    GiyaUI.Modal.close('addPicker');
                    body.style.transition = ''; body.style.transform = '';
                }, 180);
            } else {
                body.style.transform = '';
            }
        }
        body.addEventListener('pointerup', endDrag);
        body.addEventListener('pointercancel', endDrag);
    })();

    render();

    // A route coming back from the map is the devotee's own; leave it, and
    // offer Suggest again instead of replacing it.
    if (!returning.length) locate();

    return {
        move:   function (i, d) {
            const t = i + d;
            if (t < 0 || t >= list.length) return;
            [list[i], list[t]] = [list[t], list[i]];
            render();
        },
        drop: function (i) { if (list.length > 1) { list.splice(i, 1); render(); } },
        step: function (d) {
            if (d > 0) {
                // With a start point, the next church is the next nearest town's;
                // without one, the next church not already in the route.
                const next = origin
                    ? ranked(list.length + 1, list.map(c => c.id)).churches[0]
                    : all.find(c => !list.some(x => x.id === c.id));
                if (next) list.push(next);
            } else if (list.length > 1) {
                list.pop();
            }
            target = list.length;
            render();
        },
        preset: function (n) {
            if (!suggest(n)) {
                target = n;
                list = all.slice(0, Math.min(n, all.length));
                render();
            }
        },
        openSwap: function (i) {
            if (!list[i]) return;
            swapAt = i;
            document.getElementById('addPickerTitle').textContent = T.swapFor.replace(':name', list[i].name);
            document.getElementById('pickerSearch').value = '';
            refreshPicker();
            GiyaUI.Modal.open('addPicker');
            document.getElementById('pickerList').scrollTop = 0;
            // On a phone, do not throw the keyboard up over the list at once.
            if (window.matchMedia('(pointer: coarse)').matches) document.activeElement.blur();
        },

        /* Hand the route to the map by id. The map already knows how to read
           ?stops= - it ticks each one, opens the tray and draws the line - so
           this needs to do nothing more than name them, and the two screens
           cannot drift apart because only one of them implements it. */
        viewOnMap: function () {
            /* plan=visita, so the map plans THIS trip rather than a Custom
               one. It keeps the name, saves as a Visita Iglesia itinerary,
               and offers a way back here - which it could not do when all it
               received was a list of ids. */
            const base = @json(route('map', ['plan' => 'visita']));
            const ids  = list.map(c => c.id).filter(id => id != null);

            window.location.href = ids.length ? base + '&stops=' + ids.join(',') : base;
        },
        pick: function (id) {
            const c = all.find(x => x.id === id);
            if (!c || swapAt === null || !list[swapAt]) return;
            const at = swapAt;
            // Already in the route (and not the one being swapped): never twice.
            if (list.some((x, i) => x.id === id && i !== at)) return;
            if (list[at].id !== id) list[at] = c;
            swapAt = null;
            GiyaUI.Modal.close('addPicker');
            render();
            // Show where it landed: the row glows for a moment.
            const row = document.querySelector('#churchList .vi-row[data-i="' + at + '"]');
            if (row) {
                row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                row.classList.add('is-new');
                setTimeout(() => row.classList.remove('is-new'), 2200);
            }
        },
        submit: function () {
            if (!list.length) { GiyaConfirm.ask({ title: @json(__('giya.plan.no_churches_t')), message: @json(__('giya.plan.no_churches_b')), ok: @json(__('giya.common.got_it')), cancel: @json(__('giya.common.close')), tone: 'primary' }); return; }
            document.getElementById('stopsInputs').innerHTML = list
                .map(c => '<input type="hidden" name="stops[]" value="' + esc(c.name) + '">')
                .join('') +
                // Ids too, so two churches with the same name stay distinct.
                '<input type="hidden" name="stop_ids" value="' + esc(list.map(c => c.id).join(',')) + '">';
            document.getElementById('visitaForm').submit();
        },
    };
})();
</script>
@endpush
@endsection
