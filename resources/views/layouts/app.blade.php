<!DOCTYPE html>
@php($giyaPrefs = auth()->check() ? auth()->user()->preferencesOrDefault() : null)
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      data-theme="{{ strtolower($giyaPrefs->theme_style ?? 'light') }}"
      data-font="{{ strtolower($giyaPrefs->font_size ?? 'medium') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth<meta name="giya-user" content="{{ auth()->id() }}">@endauth
    {{-- Before the other scripts: repeats a tap refused after a long pause (giya-session.js). --}}
    <script src="{{ asset('assets/js/giya-session.js') }}?v={{ filemtime(public_path('assets/js/giya-session.js')) }}"></script>
    @auth
        @if (\App\Support\WebPush::enabled())
    <meta name="giya-push-key" content="{{ \App\Support\WebPush::publicKey() }}">
        @endif
    @endauth
    <title>GIYA - @yield('title', 'Pilgrimage Companion')</title>
    <x-meta />

    {{-- The map's loading screen plays once per visit (giya-leaflet.js);
         marked here, before the page paints, so it never flashes again. --}}

    @guest
        {{-- A guest's light / dark choice lives on this device. Read before
             the page paints, so it does not flash light first. --}}
        <script>try { var t = localStorage.getItem('giya-theme'); if (t === 'dark' || t === 'light') document.documentElement.setAttribute('data-theme', t); } catch (e) {}</script>
    @endguest
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo/giya-logo.svg') }}?v=2">
    <link rel="stylesheet" href="{{ asset('assets/css/giya-icons.css') }}?v={{ filemtime(public_path('assets/css/giya-icons.css')) }}">
    <link rel="stylesheet" href="{{ asset('assets/css/giya.css') }}?v={{ filemtime(public_path('assets/css/giya.css')) }}">
    @stack('head')
</head>
<body @class(['app-body']) @yield('body-attr')>

<x-navbar />

@include('components.flash')

@if ($giyaAnnouncement = \App\Models\Announcement::current())
    {{-- A message from the team. Closing it is remembered on this device. --}}
    <div class="ann-banner" role="status" id="giyaAnnouncement" data-id="{{ $giyaAnnouncement->id }}">
        <i class="bi bi-bell-fill" aria-hidden="true"></i>
        <span class="ann-banner-text"><strong>{{ $giyaAnnouncement->title }}</strong> {{ $giyaAnnouncement->message }}</span>
        <button type="button" class="ann-banner-close" aria-label="{{ __('giya.common.dismiss') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <script>
    (function () {
        var bar = document.getElementById('giyaAnnouncement');
        if (!bar) return;
        var key = 'giya-announcement-' + bar.getAttribute('data-id');
        try { if (localStorage.getItem(key)) { bar.remove(); return; } } catch (e) {}
        bar.querySelector('.ann-banner-close').addEventListener('click', function () {
            try { localStorage.setItem(key, '1'); } catch (e) {}
            bar.remove();
        });
    })();
    </script>
@endif

@if (auth()->user()?->isAdmin() && \App\Support\Maintenance::on())
    {{-- An admin browsing the site sees it as normal; pilgrims do not. --}}
    <div class="verify-banner" role="status">
        <i class="bi bi-cone-striped"></i>
        <span>Maintenance mode is on. Only admins can see this page.</span>
        <a href="{{ route('admin.system') }}">Manage</a>
    </div>
@endif

@if (\App\Actions\Auth\EmailVerification::pending(auth()->user()) && ! request()->routeIs('verification.notice'))
    {{-- Unconfirmed email: a gentle reminder, not a wall. Browsing still works. --}}
    <div class="verify-banner" role="status">
        <i class="bi bi-envelope"></i>
        <span>{{ __('giya.verify.banner') }}</span>
        <a href="{{ route('verification.notice') }}">{{ __('giya.verify.banner_link') }}</a>
    </div>
@endif

<main>
    @yield('content')
</main>

@hasSection('no-footer')
@else
    <x-footer />
@endif
@auth
    @unless (request()->routeIs('chatbot', 'chatbot.show'))
        <button type="button" class="giya-fab" id="giyaFab"
                aria-label="{{ __('giya.home.card_ask') }}" aria-expanded="false" aria-controls="giyaPanel"
                data-send-url="{{ route('chatbot.send') }}"
                data-history-url="{{ route('chatbot.history') }}"
                data-ask-again="{{ __('giya.chat.ask_again') }}"
                data-ask-again-in="{{ __('giya.chat.ask_again_in', ['s' => ':s']) }}"
                data-open-route="{{ __('giya.route.open') }}"
                data-plan-picked="{{ __('giya.route.picked') }}"
                data-plan-picked-one="{{ __('giya.route.picked_one') }}"
                data-upgrade="{{ __('giya.chat.upgrade_btn') }}"
                data-left="{{ __('giya.chat.left') }}"
                {{-- The bubble above the robot speaks up on every page it is on: a
                     short line when the page opens, then every 30 seconds. The
                     first line fits the page; then it rotates through the rest. --}}
                data-nudges="{{ json_encode(\App\Support\GiyaNudges::lines()) }}">
            {{-- The assistant's own head, reused exactly: same classes, same
                 CSS, just scaled down. Restyling the guide restyles this too. --}}
            <span class="fab-head-wrap" aria-hidden="true">
                <span class="guide-face">
                    <span class="guide-ear guide-ear-l"></span>
                    <span class="guide-ear guide-ear-r"></span>

                    <span class="guide-screen">
                        <span class="guide-eye guide-eye-l"><i></i></span>
                        <span class="guide-eye guide-eye-r"><i></i></span>
                        <span class="guide-mouth"></span>
                        <span class="guide-blush guide-blush-l"></span>
                        <span class="guide-blush guide-blush-r"></span>
                    </span>

                    <span class="guide-lamp"></span>
                </span>
            </span>
            {{-- Appears on hover. The head alone is friendly but silent;
                 a line of greeting says what pressing it will do. --}}
            <span class="fab-say" id="fabSay" aria-hidden="true">
                <span class="fab-say-name">Giya</span>
                <span class="fab-say-text" id="fabSayText">{{ __('giya.chat.starter') }}</span>
            </span>
        </button>

        <x-ai-panel />
    @endunless
@endauth

<script src="{{ asset('assets/js/giya.js') }}?v={{ filemtime(public_path('assets/js/giya.js')) }}"></script>
<script src="{{ asset('assets/js/giya-tab-scroll.js') }}?v={{ filemtime(public_path('assets/js/giya-tab-scroll.js')) }}" defer></script>
<script src="{{ asset('assets/js/giya-confirm.js') }}?v={{ filemtime(public_path('assets/js/giya-confirm.js')) }}"></script>
@auth
{{-- Photos and quests on slow church signal: shrunk, kept on the phone, sent later. --}}
<script>window.GiyaUploadText = @json(__('giya.upload'));</script>
<script src="{{ asset('assets/js/giya-upload.js') }}?v={{ filemtime(public_path('assets/js/giya-upload.js')) }}"></script>
@endauth
<script src="{{ asset('assets/js/giya-datepicker.js') }}?v={{ filemtime(public_path('assets/js/giya-datepicker.js')) }}"></script>
<script src="{{ asset('assets/js/giya-notifications.js') }}?v={{ filemtime(public_path('assets/js/giya-notifications.js')) }}"></script>
@auth<script>window.GIYA_OFFLINE_PACK_URL = @json(route('chatbot.offline', [], false));
window.GIYA_OFFLINE_SYNC_URL = @json(route('chatbot.offline.sync', [], false));
window.GIYA_USER_ID = @json(auth()->id());</script>@endauth
<script src="{{ asset('assets/js/giya-offline-ai.js') }}?v={{ filemtime(public_path('assets/js/giya-offline-ai.js')) }}"></script>
<script src="{{ asset('assets/js/giya-ai-panel.js') }}?v={{ filemtime(public_path('assets/js/giya-ai-panel.js')) }}"></script>
<script src="{{ asset('assets/js/giya-fab-drag.js') }}?v={{ filemtime(public_path('assets/js/giya-fab-drag.js')) }}"></script>
<script src="{{ asset('assets/js/giya-tour.js') }}?v={{ filemtime(public_path('assets/js/giya-tour.js')) }}" defer></script>
{{-- Before the page scripts, because the plan screens call GiyaCandles as
     part of their own first render. --}}
<script src="{{ asset('assets/js/giya-candles.js') }}?v={{ filemtime(public_path('assets/js/giya-candles.js')) }}"></script>
<script src="{{ asset('assets/js/giya-reveal.js') }}?v={{ filemtime(public_path('assets/js/giya-reveal.js')) }}"></script>
{{-- After the reveal, which it re-arms once the pictures have landed. --}}
<script src="{{ asset('assets/js/giya-page-loading.js') }}?v={{ filemtime(public_path('assets/js/giya-page-loading.js')) }}"></script>
<script src="{{ asset('assets/js/giya-navsearch.js') }}?v={{ filemtime(public_path('assets/js/giya-navsearch.js')) }}"></script>
@stack('scripts')
<script src="{{ asset('assets/js/giya-offline.js') }}?v={{ filemtime(public_path('assets/js/giya-offline.js')) }}" defer></script>
@auth<script>window.GiyaPushText = @json(__('giya.push'));</script>
<script src="{{ asset('assets/js/giya-push.js') }}?v={{ filemtime(public_path('assets/js/giya-push.js')) }}" defer></script>@endauth

@include('passport.earned-modal')

{{-- Add to Home Screen steps, for phones where the browser cannot be asked directly (giya-install.js). --}}
<div class="modal" id="installModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content install-modal">
            <img src="{{ asset('images/brand/icon-192.png') }}?v=2" alt="" class="install-modal-icon" width="64" height="64">
            <div class="modal-title">{{ __('giya.install.title') }}</div>
            <p class="install-modal-lead">{{ __('giya.install.lead') }}</p>
            @foreach (['ios', 'android'] as $os)
                <ol class="install-steps" data-install-steps="{{ $os }}" hidden>
                    @foreach ([1, 2, 3] as $n)
                        <li>{{ __("giya.install.{$os}_{$n}") }}</li>
                    @endforeach
                </ol>
            @endforeach
            <button type="button" class="btn btn-primary btn-w-full" data-modal-close>{{ __('giya.install.done') }}</button>
        </div>
    </div>
</div>
<script src="{{ asset('assets/js/giya-install.js') }}?v={{ filemtime(public_path('assets/js/giya-install.js')) }}" defer></script>
</body>
</html>
