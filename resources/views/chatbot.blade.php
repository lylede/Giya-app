@extends('layouts.app')
@section('title', __('giya.chat.title'))

@push('head')
<style>
/*
    Mobile: the page is one screen and only the conversation moves.

    The chat log had no height cap below 600px, so the whole document
    scrolled instead - and the guide, which is the assistant's status
    indicator, scrolled off the top exactly when it had something to say.
    It looks down while you type and up while it thinks; none of that is
    any use above the fold you are no longer looking at.

    The page becomes a fixed-height column: guide pinned, composer pinned,
    log taking what is left. 100dvh because a phone's URL bar changes the
    viewport height and 100vh does not follow it.
*/
@media (max-width: 767px) {
    body { overflow: hidden; }

    .chat-page {
        height: calc(100vh - 64px);      /* fallback */
        height: calc(100dvh - 64px);     /* follows the URL bar */
        display: flex; flex-direction: column;
        padding: 8px 12px 0;
        overflow: hidden;
        max-width: none;
    }

    .chat-page #guide { flex: 0 0 auto; margin-bottom: 4px; }

    .chat-page .chat-shell {
        flex: 1 1 auto; min-height: 0;
        display: flex; flex-direction: column;
        margin-bottom: 0;
    }

    /* min-height:0 is what actually lets this scroll - without it a flex
       item refuses to shrink below its content and the log grows the page
       instead of scrolling inside it. */
    .chat-page .chat-log {
        flex: 1 1 auto;
        min-height: 0;
        max-height: none;
        overscroll-behavior: contain;    /* no page bounce past the ends */
    }

    .chat-page .chat-bar,
    .chat-page .chat-starters,
    .chat-page .chat-composer { flex: 0 0 auto; }

    /* Both would push the composer off the screen, and neither is worth a
       thumb-reach. The disclaimer still shows on desktop. */
    .chat-page .chat-note { display: none; }
    .giya-footer { display: none; }
}

/*
    While the keyboard is up there is barely a third of the screen left, and
    the guide was taking a chunk of it - clipped in half, which looks broken
    rather than charming. It goes away for as long as someone is typing and
    the conversation takes the space. It comes straight back on blur.

    --vvh is the visual viewport height, set from JS below: the keyboard
    covers part of the window WITHOUT changing 100dvh, so dvh alone leaves
    the composer under the keys.
*/
@media (max-width: 767px) {
    .chat-page.is-typing { height: calc(var(--vvh, 100dvh) - 64px); }
    .chat-page.is-typing #guide { display: none; }
    .chat-page.is-typing .chat-bar { padding-top: 10px; padding-bottom: 10px; }
    /* The FAQ chips stay while typing: a tap still asks a question. */
}

/*
    A short screen - a phone turned sideways, mostly - cannot hold the guide,
    the starters and the composer at once. The composer is the one thing that
    must never be off screen, so everything optional goes before it does.
*/
@media (max-width: 767px) and (max-height: 620px) {
    .chat-page #guide .guide-bubble,
    .chat-page #guide .guide-hands,
    .chat-page .chat-starters { display: none; }

    .chat-page #guide .guide-face { width: 62px; height: 56px; }
    .chat-page #guide .guide-screen { width: 46px; height: 38px; }
    .chat-page #guide .guide-eye { width: 9px; height: 9px; top: 12px; }
    .chat-page #guide .guide-eye-l { left: 9px; }
    .chat-page #guide .guide-eye-r { right: 9px; }
    .chat-page #guide .guide-mouth { bottom: 9px; width: 12px; margin-left: -6px; }
    .chat-page #guide .guide-lamp { display: none; }

    .chat-page .chat-bar { padding-top: 8px; padding-bottom: 8px; }
    .chat-page .chat-log { padding: 10px 12px; }
    .chat-page .chat-composer { padding: 8px 10px; }
}

/*
    Messenger-style on a phone.

    While a conversation is open, the chat takes the whole screen: the site's
    top bar, footer and floating robot step aside, and a slim chat header
    with a back arrow takes their place. The conversation gets every pixel
    the header and the text box do not need.

    The keyboard covers part of the screen without changing 100dvh, so the
    chat is sized to the visual viewport (--chat-h) and pinned to its top
    (--chat-top), both kept up to date from JS. The text box therefore sits
    right on top of the keys, with the conversation filling the rest.
*/
@media (max-width: 767px) {
    body:has(.chat-page.is-chatting) .giya-nav,
    body:has(.chat-page.is-chatting) .giya-footer,
    body:has(.chat-page.is-chatting) .giya-fab,
    body:has(.chat-page.is-chatting) .fab-say,
    body:has(.chat-page.is-chatting) .ann-banner,
    body:has(.chat-page.is-chatting) .verify-banner { display: none !important; }

    .chat-page.is-chatting,
    .chat-page.is-chatting.is-typing {
        position: fixed; left: 0; right: 0;
        top: var(--chat-top, 0px);
        height: var(--chat-h, 100dvh);
        margin: 0; padding: 0;
        z-index: 900;
        background: var(--bg);
    }
    .chat-page.is-chatting .chat-shell {
        border: 0; border-radius: 0; box-shadow: none; margin: 0;
    }

    /* Header: back, the small robot, the title, then history and new chat. */
    .chat-page.is-chatting .chat-bar {
        gap: 8px;
        padding: calc(8px + env(safe-area-inset-top)) 10px 8px 4px;
        border-bottom: 1px solid var(--border);
    }
    .chat-back {
        display: inline-flex; align-items: center; justify-content: center;
        width: 40px; height: 40px; flex-shrink: 0;
        border-radius: 50%; color: var(--text); text-decoration: none; font-size: 1.125rem;
    }
    .chat-back:hover, .chat-back:focus-visible { background: var(--bg-secondary); }
    .chat-page.is-chatting .chat-history-label { display: none; }
    /* One line each, so the header stays slim; long status text is cut with "...". */
    .chat-page.is-chatting .chat-bar-title { min-width: 0; flex: 1; }
    .chat-page.is-chatting .chat-bar-h1 { font-size: 1rem; line-height: 1.2; margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .chat-page.is-chatting .chat-bar-title > span {
        display: flex; align-items: center; gap: 5px; font-size: .75rem; line-height: 1.3;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .chat-page.is-chatting .chat-bar .btn { padding: 6px 10px; font-size: .8125rem; }
    .chat-page.is-chatting .chat-bar-guide { flex-shrink: 0; }

    /* Phones: "Giya AI Assistant" and its status line sit beside the robot, the
       back arrow and the history button, so they get a little smaller and may
       wrap onto a second line instead of being clipped. */
    @media (max-width: 480px) {
        .chat-page .chat-bar { gap: 6px; padding-left: 8px; padding-right: 10px; }
        .chat-page .chat-bar .chat-bar-guide.guide { margin-right: 4px; }
        .chat-page .chat-bar-title strong,
        .chat-page.is-chatting .chat-bar-h1 {
            font-size: .875rem; line-height: 1.2;
            white-space: normal; overflow: visible; text-overflow: clip; overflow-wrap: anywhere;
        }
        .chat-page .chat-bar-title > span,
        .chat-page.is-chatting .chat-bar-title > span {
            font-size: .6875rem; line-height: 1.25; margin-top: 2px;
            white-space: normal; overflow: visible; text-overflow: clip;
        }
        .chat-page .chat-bar .chat-dot { flex-shrink: 0; }
    }

    /* Like Messenger: no avatar beside your own messages, so they get the width. */
    .chat-page.is-chatting .chat-row.is-user .chat-user-icon { display: none; }

    /* The conversation: tighter edges, wider bubbles. */
    .chat-page.is-chatting .chat-log { padding: 12px 10px; gap: 10px; }
    .chat-page.is-chatting .chat-bubble { max-width: 82%; font-size: .9375rem; line-height: 1.55; padding: 10px 14px; }
    .chat-page.is-chatting .chat-row { gap: 8px; }

    /* The suggestion chips step aside while the keyboard is up. */
    .chat-page.is-chatting.is-typing .chat-starters { display: none; }
    .chat-page.is-chatting .chat-starters { padding: 8px 10px; }

    /* Text box: on top of the keys, clear of the home bar. 16px stops iPhone
       Safari from zooming the whole page in when the box is tapped. */
    .chat-page.is-chatting .chat-composer {
        padding: 8px 10px calc(8px + env(safe-area-inset-bottom));
        gap: 8px;
    }
    .chat-page.is-typing .chat-composer { padding-bottom: 8px; }
}
@media (min-width: 768px) {
    .chat-back { display: none; }
}
/* Any phone, any state: 16px so iPhone Safari does not zoom in on focus. */
@media (max-width: 767px) {
    .chat-composer input { font-size: 16px; }
}
</style>
@endpush

@section('content')
{{--
    Two states.
    is-intro (on arrival): only the guide and its message, the FAQ chips and
    the text box - a calm start, no wall of old messages.
    is-chatting (after tapping the text box or a chip, or sending): the chat
    opens - header with a small robot, the conversation, chips, text box -
    and the big guide steps aside. New chat starts again from the intro.
--}}
<div class="page-wrap chat-page {{ $viewing ? 'is-chatting' : 'is-intro' }}" id="chatPage" style="max-width:900px">
    @if ($past->isNotEmpty())
        {{-- On the welcome view the chat bar is hidden; History stays one tap away. --}}
        <button type="button" class="chat-intro-history" data-modal-open="chatHistoryModal">
            <i class="bi bi-clock-history"></i> {{ __('giya.chat.history') }}
        </button>
    @endif

    {{--
        The guide sits above the panel and reacts to what is happening: it looks
        down while you type, glances up while it thinks, and smiles when an
        answer arrives.

        A face is not decoration here. A chat window with no visible state is
        silent while it works, and silence reads as broken. The face is the
        status indicator, and it is legible at a glance.
    --}}
    <div class="guide" id="guide" data-online="{{ $online ? '1' : '0' }}">
        <div class="guide-bubble" id="guideBubble">
            <span id="guideSay">
                {{ $online ? __('giya.chat.guide_online', ['greet' => \App\Support\Greeting::word()]) : __('giya.chat.guide_offline') }}
            </span>
        </div>

        <div class="guide-face" aria-hidden="true">
            <span class="guide-ear guide-ear-l"></span>
            <span class="guide-ear guide-ear-r"></span>

            <div class="guide-screen">
                <span class="guide-eye guide-eye-l"><i></i></span>
                <span class="guide-eye guide-eye-r"><i></i></span>
                <span class="guide-mouth"></span>
                <span class="guide-blush guide-blush-l"></span>
                <span class="guide-blush guide-blush-r"></span>
            </div>

            {{-- A lantern rather than an antenna: giya means guide, and a
                 lantern is what a guide carries. --}}
            <span class="guide-lamp"></span>
        </div>

        <div class="guide-hands">
            <span class="guide-hand guide-hand-l"></span>
            <span class="guide-hand guide-hand-r"></span>
        </div>
    </div>

    <div class="card chat-shell">
                {{-- Inside the panel, so the assistant reads as one box rather than a
             heading floating above a separate card. --}}
        <div class="chat-bar">
            <a href="{{ route('home') }}" class="chat-back" aria-label="{{ __('giya.back.home') }}">
                <i class="bi bi-chevron-left" aria-hidden="true"></i>
            </a>
            {{-- The guide, small, beside its name. It mirrors the big guide's
                 expressions (classes copied by the script below). --}}
            <span class="chat-bot-icon chat-bar-guide guide" id="guideMini" aria-hidden="true">
                <span class="guide-face">
                    <span class="guide-ear guide-ear-l"></span>
                    <span class="guide-ear guide-ear-r"></span>
                    <span class="guide-screen">
                        <span class="guide-eye guide-eye-l"><i></i></span>
                        <span class="guide-eye guide-eye-r"><i></i></span>
                        <span class="guide-mouth"></span>
                    </span>
                    <span class="guide-lamp"></span>
                </span>
            </span>
            <div class="chat-bar-title">
                <h1 class="chat-bar-h1"><strong>{{ __('giya.chat.title') }}</strong></h1>
                <span>
                    <span @class(['chat-dot', 'is-off' => ! $online])></span>
                    {{ $online ? __('giya.chat.subtitle') : __('giya.chat.offline') }}
                </span>
            </div>

            @if ($past->isNotEmpty())
                <button type="button" class="btn btn-ghost btn-sm chat-history-btn" data-modal-open="chatHistoryModal"
                        aria-label="{{ __('giya.chat.history') }}">
                    <i class="bi bi-clock-history"></i> <span class="chat-history-label">{{ __('giya.chat.history') }}</span>
                </button>
            @endif
            @if ($messages->isNotEmpty() && ! $viewing)
                <form method="POST" action="{{ route('chatbot.reset') }}"
                      data-confirm-title="{{ __('giya.chat.new_q') }}"
                      data-confirm="This conversation is closed and cleared from view."
                      data-confirm-ok="Start new"
                      data-confirm-tone="primary">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm">{{ __('giya.chat.new_chat') }}</button>
                </form>
            @endif
        </div>
        <div class="chat-log" id="chatLog">
            @if ($messages->isEmpty())
                <div class="chat-row">
                    <span class="chat-bot-icon" aria-hidden="true">
                        <span class="guide-face">
                            <span class="guide-ear guide-ear-l"></span>
                            <span class="guide-ear guide-ear-r"></span>
                            <span class="guide-screen">
                                <span class="guide-eye guide-eye-l"></span>
                                <span class="guide-eye guide-eye-r"></span>
                                <span class="guide-mouth"></span>
                            </span>
                            <span class="guide-lamp"></span>
                        </span>
                    </span>
                    <div class="chat-bubble chat-bubble-bot">
                        {{ __('giya.chat.greeting_long', ['greet' => \App\Support\Greeting::word()]) }}
                    </div>
                </div>
            @else
                @foreach ($messages as $m)
                    @if ($m->sender_type === 'user')
                        <div class="chat-row is-user">
                            <span class="nav-avatar chat-user-icon">
                                @if (auth()->user()->avatarPath())
                                    <img src="{{ auth()->user()->avatarPath() }}" alt="">
                                @else
                                    {{ auth()->user()->initials() }}
                                @endif
                            </span>
                            <div class="chat-bubble chat-bubble-user">{{ $m->message }}</div>
                        </div>
                    @else
                        <div class="chat-row" @if ($m->mood) data-mood="{{ $m->mood }}" @endif>
                            <span class="chat-bot-icon" aria-hidden="true">
                                <span class="guide-face">
                                    <span class="guide-ear guide-ear-l"></span>
                                    <span class="guide-ear guide-ear-r"></span>
                                    <span class="guide-screen">
                                        <span class="guide-eye guide-eye-l"></span>
                                        <span class="guide-eye guide-eye-r"></span>
                                        <span class="guide-mouth"></span>
                                    </span>
                                    <span class="guide-lamp"></span>
                                </span>
                            </span>
                            <div class="chat-bubble chat-bubble-bot">{!! \App\Support\Text::chatHtml($m->message) !!}@if ($m->planLink())<a class="chat-plan-link" href="{{ $m->planLink() }}"><i class="bi {{ $m->isUpgradeLink() ? 'bi-gem' : 'bi-map' }}"></i> {{ $m->planLabel() }}</a>@endif</div>
                        </div>
                    @endif
                @endforeach
            @endif
        </div>

        @if ($viewing)
            {{-- A past chat: read it, continue it, or go back to the open one. --}}
            <div class="chat-past-bar">
                <span><i class="bi bi-clock-history"></i>
                    {{ __('giya.chat.viewing_past', ['date' => $session->started_at?->format('M j, Y')]) }}</span>
                <div class="chat-past-actions">
                    <form method="POST" action="{{ route('chatbot.resume', $session->id) }}">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('giya.chat.continue') }}</button>
                    </form>
                    <a href="{{ route('chatbot') }}" class="btn btn-outline btn-sm">{{ __('giya.chat.back_current') }}</a>
                </div>
            </div>
        @endif
        <div class="chat-starters" id="chatStarters" @if ($viewing) hidden @endif>
            @foreach ($starters as $starter)
                <button type="button" class="chat-starter" data-ask="{{ $starter }}">{{ $starter }}</button>
            @endforeach
        </div>

        <form class="chat-composer" id="chatForm" autocomplete="off" @if ($viewing) hidden @endif>
            @csrf
            <input type="text" id="chatInput" name="message" maxlength="1000"
                   placeholder="{{ __('giya.chat.placeholder') }}"
                   aria-label="{{ __('giya.chat.placeholder') }}" required>
            <button type="submit" class="chat-send" id="chatSend" aria-label="{{ __('giya.chat.send') }}">
                <i class="bi bi-arrow-right"></i>
            </button>
        </form>
    </div>

    {{-- Chat history --}}
    <div class="modal" id="chatHistoryModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content chat-history-modal">
                <div class="modal-title"><i class="bi bi-clock-history" style="color:var(--primary)"></i> {{ __('giya.chat.history_title') }}</div>
                <input type="search" class="giya-input chat-history-search" id="chatHistorySearch"
                       placeholder="{{ __('giya.chat.history_search') }}" aria-label="{{ __('giya.chat.history_search') }}">
                <ul class="chat-history-list" id="chatHistoryList">
                    @foreach ($past as $chat)
                        <li class="chat-history-item @if ($chat->id === $session->id) is-current @endif"
                            data-title="{{ mb_strtolower($chat->title ?? '') }}">
                            <a href="{{ $chat->status === 'Active' ? route('chatbot') : route('chatbot.show', $chat->id) }}" class="chat-history-link">
                                <span class="chat-history-name">{{ $chat->title ?: __('giya.chat.untitled') }}</span>
                                <span class="chat-history-meta">
                                    {{ $chat->started_at?->format('M j, Y · g:i A') }}
                                    · {{ trans_choice('giya.chat.messages_count', $chat->messages_count, ['n' => $chat->messages_count]) }}
                                    @if ($chat->status === 'Active') · <strong>{{ __('giya.chat.open_now') }}</strong> @endif
                                </span>
                            </a>
                            <form method="POST" action="{{ route('chatbot.destroy', $chat->id) }}"
                                  data-confirm-title="{{ __('giya.chat.delete_q') }}"
                                  data-confirm="{{ $chat->title }}"
                                  data-confirm-ok="{{ __('giya.common.delete') }}">
                                @csrf @method('DELETE')
                                <button type="submit" class="chat-history-del" aria-label="{{ __('giya.common.delete') }} {{ $chat->title }}" title="{{ __('giya.common.delete') }}">
                                    <i class="bi bi-trash3"></i>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
                <p class="chat-history-none" id="chatHistoryNone" hidden>{{ __('giya.chat.history_none') }}</p>
                <div class="modal-actions">
                    <form method="POST" action="{{ route('chatbot.clear') }}" style="flex:1"
                          data-confirm-title="{{ __('giya.chat.clear_q') }}"
                          data-confirm="{{ __('giya.chat.clear_note') }}"
                          data-confirm-ok="{{ __('giya.chat.clear_all') }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-outline btn-w-full chat-history-clear">{{ __('giya.chat.clear_all') }}</button>
                    </form>
                    <button type="button" class="btn btn-primary" style="flex:1" data-modal-close>{{ __('giya.common.close') }}</button>
                </div>
            </div>
        </div>
    </div>

    <p class="chat-note">
        {{ __('giya.chat.note') }}
    </p>
</div>
@endsection

@push('scripts')
<script>
/*
    Keyboard handling.

    A phone keyboard covers part of the window without changing innerHeight or
    100dvh, so the page keeps its full height and the bottom of it - the
    composer - ends up under the keys. visualViewport is the only thing that
    reports the area actually left to draw in.

    Focus drives the class rather than the measurement alone: it fires the
    instant the field is tapped, before the keyboard has finished animating in,
    so the guide is gone by the time the keys arrive instead of jumping a
    moment later. The measurement then keeps it honest - dismissing the
    keyboard by swiping down leaves the field focused, and this notices.
*/
(function () {
    const page  = document.querySelector('.chat-page');
    const input = document.getElementById('chatInput');
    const log   = document.getElementById('chatLog');
    if (!page || !input) return;

    const vv = window.visualViewport;

    /*
        The keyboard animates in AFTER focus fires, so for a moment the
        measurement still says there is no keyboard. Without this window the
        class was added on focus and taken straight back off by the first
        sync, and the guide never actually went away.
    */
    let graceUntil = 0;
    let recheck = null;

    /*
        How tall the visible screen is with NO keyboard, measured while the
        field is not focused. The keyboard is "open" only when the screen is
        now much shorter than that.

        It used to compare window.innerHeight with the visual viewport. On
        newer iPhone Safari those two differ by well over 120px with no
        keyboard at all (the floating toolbar), so the page decided the
        keyboard was up, shrank the chat to keyboard size and hid the guide
        and suggestions - and stayed like that.
    */
    let baseline = vv ? vv.height : 0;
    function measureBaseline() {
        if (vv && document.activeElement !== input) baseline = vv.height;
    }
    window.addEventListener('orientationchange', function () { setTimeout(measureBaseline, 400); });

    function keyboardUp() {
        return !!vv && document.activeElement === input && baseline - vv.height > 150;
    }

    function sync() {
        if (!vv) return;                 // no measurement here; focus decides

        if (document.activeElement !== input) {
            measureBaseline();
            page.classList.remove('is-typing');
            page.style.removeProperty('--vvh');
            return;
        }

        page.style.setProperty('--vvh', vv.height + 'px');

        if (keyboardUp()) {
            const wasOpen = page.classList.contains('is-typing');
            page.classList.add('is-typing');

            /*
                The scroll on focus runs before the keyboard has finished
                resizing anything, so the newest message ends up half cut off
                once the space settles. Re-pin it on the transition - but only
                then, or every toolbar twitch would drag someone back down
                while they are reading further up.
            */
            if (!wasOpen) pinToBottom();
            return;
        }

        /*
            Still inside the grace window, so this may just be the keyboard
            not having arrived yet. Come back when the window closes - if the
            keyboard really was dismissed in that moment, no further resize is
            coming and nothing else would ever re-check.
        */
        if (Date.now() < graceUntil) {
            clearTimeout(recheck);
            recheck = setTimeout(sync, graceUntil - Date.now() + 50);
            return;
        }

        // No keyboard and the grace window has passed - including the case
        // where it was swiped away while the field kept focus.
        page.classList.remove('is-typing');
    }

    function pinToBottom() {
        if (log) log.scrollTop = log.scrollHeight;
    }

    /*
        Full-screen chat on a phone: the visible area, measured fresh on every
        resize and scroll of the visual viewport (keyboard in or out, URL bar
        showing or hiding). If the reader was at the newest message, they stay
        at it as the space changes; if they had scrolled up to read, they are
        left where they were.
    */
    function fitToScreen() {
        if (!vv) return;
        const nearBottom = log && log.scrollHeight - log.scrollTop - log.clientHeight < 80;
        page.style.setProperty('--chat-h', vv.height + 'px');
        page.style.setProperty('--chat-top', vv.offsetTop + 'px');
        if (nearBottom) requestAnimationFrame(pinToBottom);
    }
    if (vv) {
        vv.addEventListener('resize', fitToScreen);
        vv.addEventListener('scroll', fitToScreen);
        fitToScreen();
    }

    function open() {
        graceUntil = Date.now() + 700;
        page.classList.add('is-typing');
        if (vv) page.style.setProperty('--vvh', vv.height + 'px');

        /*
            Nothing else is guaranteed to call sync from here. If this was a
            tap that never became a focus - a scroll that started on the field,
            a mis-tap - no keyboard arrives, no resize fires, and the guide
            would stay hidden for nothing. Check once the grace window is up.
        */
        clearTimeout(recheck);
        recheck = setTimeout(sync, 750);

        // Keep the last message in view as the space changes under it.
        setTimeout(pinToBottom, 220);
    }

    function close() {
        graceUntil = 0;
        clearTimeout(recheck);
        page.classList.remove('is-typing');
        page.style.removeProperty('--vvh');
    }

    /*
        pointerdown, not focus alone.

        On a phone, focus lands well after the finger does - the browser
        settles the tap, sometimes scrolls the field into view, and only then
        focuses. Hanging the switch off focus meant the face sat there for a
        visible beat before going. pointerdown is the first thing that fires,
        so the guide is gone before the keyboard even starts moving.

        focus stays as the fallback for anything that gets here another way:
        a hardware keyboard, a tap on a label, autofocus.
    */
    input.addEventListener('pointerdown', open, { passive: true });
    input.addEventListener('touchstart', open, { passive: true });
    input.addEventListener('focus', open);
    input.addEventListener('blur', close);

    if (vv) {
        vv.addEventListener('resize', sync);
        vv.addEventListener('scroll', sync);
    }
})();
</script>
<script>
(function () {
    const form  = document.getElementById('chatForm');
    const input = document.getElementById('chatInput');
    const log   = document.getElementById('chatLog');
    const send  = document.getElementById('chatSend');
    if (!form) return;

    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const avatar = @json(auth()->user()->avatarPath());
    const initials = @json(auth()->user()->initials());

    function scroll() { log.scrollTop = log.scrollHeight; }

    // Reply text -> safe HTML: escape first, then **bold**, _italic_ and
    // line breaks. Escaping first means a reply can never inject markup.
    function fmt(text) {
        return esc(text)
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/(^|[\s(])_([^_\n]+?)_(?=[\s.,!?)]|$)/g, '$1<em>$2</em>')
            .replace(/\n/g, '<br>');
    }

    function esc(v) {
        return String(v == null ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function addUser(text) {
        const row = document.createElement('div');
        row.className = 'chat-row is-user';
        row.innerHTML =
            '<span class="nav-avatar chat-user-icon">' +
                (avatar ? '<img src="' + esc(avatar) + '" alt="">' : esc(initials)) +
            '</span>' +
            '<div class="chat-bubble chat-bubble-user">' + esc(text) + '</div>';
        log.appendChild(row);
        scroll();
    }

    /* A typing indicator, not a spinner: it says the assistant is composing. */
    function addTyping() {
        const row = document.createElement('div');
        row.className = 'chat-row';
        row.id = 'chatTyping';
        row.innerHTML =
            '<span class="chat-bot-icon" aria-hidden="true">' +
                '<span class="guide-face">' +
                    '<span class="guide-ear guide-ear-l"></span>' +
                    '<span class="guide-ear guide-ear-r"></span>' +
                    '<span class="guide-screen">' +
                        '<span class="guide-eye guide-eye-l"></span>' +
                        '<span class="guide-eye guide-eye-r"></span>' +
                        '<span class="guide-mouth"></span>' +
                    '</span>' +
                    '<span class="guide-lamp"></span>' +
                '</span>' +
            '</span>' +
            '<div class="chat-bubble chat-bubble-bot chat-typing">' +
                '<span></span><span></span><span></span>' +
            '</div>';
        log.appendChild(row);
        scroll();
    }

    /* mood: the face Giya AI chose for this reply (happy, excited,
       thinking, sorry, tired). The row carries it so its little face and
       the big guide above both show it. */
    /* The words on the button under an answer: one for a route GIYA
       planned, another when the answer named GIYA churches (picked=1),
       singular when it named just one. */
    function planLabel(url, labels) {
        if (url.indexOf('/upgrade') === 0) return labels.upgrade;
        if (url.indexOf('picked=1') === -1) return labels.route;
        var m = /[?&]stops=([^&]*)/.exec(url);
        var n = m ? decodeURIComponent(m[1]).split(',').length : 0;
        return n === 1 ? labels.one : labels.many;
    }

    function addBot(text, ok, mood, planUrl, note) {
        const typing = document.getElementById('chatTyping');
        if (typing) typing.remove();

        const row = document.createElement('div');
        row.className = 'chat-row';
        if (mood) row.dataset.mood = mood;
        row.innerHTML =
            '<span class="chat-bot-icon" aria-hidden="true">' +
                '<span class="guide-face">' +
                    '<span class="guide-ear guide-ear-l"></span>' +
                    '<span class="guide-ear guide-ear-r"></span>' +
                    '<span class="guide-screen">' +
                        '<span class="guide-eye guide-eye-l"></span>' +
                        '<span class="guide-eye guide-eye-r"></span>' +
                        '<span class="guide-mouth"></span>' +
                    '</span>' +
                    '<span class="guide-lamp"></span>' +
                '</span>' +
            '</span>' +
            '<div class="chat-bubble chat-bubble-bot' + (ok ? '' : ' is-offline') + '">' +
                fmt(text) +
                // A route Giya planned: one tap opens its stops on the planner map.
                (planUrl && planUrl.indexOf('/') === 0 && planUrl.indexOf('//') !== 0
                    ? '<a class="chat-plan-link" href="' + esc(planUrl) + '"><i class="bi ' + (planUrl.indexOf('/upgrade') === 0 ? 'bi-gem' : 'bi-map') + '"></i> ' +
                      esc(planLabel(planUrl, {
                          route:   @json(__('giya.route.open')),
                          many:    @json(__('giya.route.picked')),
                          one:     @json(__('giya.route.picked_one')),
                          upgrade: @json(__('giya.chat.upgrade_btn'))
                      })) + '</a>'
                    : '') +
                // Free devotees, near the day's limit: how many questions are left.
                (note ? '<p class="chat-left">' + esc(note) + '</p>' : '') +
            '</div>';
        log.appendChild(row);
        scroll();
    }

    /* "Giya is catching its breath": the message, and a button that counts
       down the wait Groq asked for and then asks the same question again. */
    function addBusy(text, seconds, question) {
        addBot(text, false, 'tired');
        log.lastElementChild.dataset.rest = Math.max(1, Number(seconds) || 20);
        const bubble = log.lastElementChild.querySelector('.chat-bubble');
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'chat-again';
        btn.disabled = true;
        bubble.appendChild(btn);

        let left = Math.max(1, Number(seconds) || 20);
        const tick = function () {
            if (left <= 0) {
                btn.disabled = false;
                btn.textContent = @json(__('giya.chat.ask_again'));
                return;
            }
            btn.textContent = @json(__('giya.chat.ask_again_in')).replace(':s', left);
            left--;
            setTimeout(tick, 1000);
        };
        tick();

        btn.addEventListener('click', function () {
            const row = btn.closest('.chat-row'); if (row) row.remove();
            ask(question, true);
        });
    }

    function ask(text, again) {
        if (!again) addUser(text);
        input.value = '';
        input.disabled = send.disabled = true;
        addTyping();

        if (window.GiyaOfflineAI && navigator.onLine === false) {
            const reply = window.GiyaOfflineAI.answer(text);
            window.GiyaOfflineAI.saveTurn(text, reply);
            addBot(reply, false, 'happy');
            input.disabled = send.disabled = false;
            return;
        }

        fetch('{{ route('chatbot.send') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
            },
            body: JSON.stringify({ message: text }),
        })
            .then(r => r.json())
            .then(d => d.reason === 'busy'
                ? addBusy(d.reply, d.retry_after, text)
                : addBot(d.reply || @json(__('giya.chat.error')), d.ok, d.mood, d.plan_url,
                    typeof d.left === 'number' && d.left <= 5 ? @json(__('giya.chat.left')).replace(':count', d.left) : null))
            .catch(() => {
                if (!window.GiyaOfflineAI) return addBot(@json(__('giya.chat.unreachable')), false);
                const reply = window.GiyaOfflineAI.answer(text);
                window.GiyaOfflineAI.saveTurn(text, reply);
                addBot(reply, false, 'happy');
            })
            .finally(() => {
                input.disabled = send.disabled = false;
                // On a computer, ready for the next question. On a phone a
                // focus without a tap does not bring up the keyboard; it only
                // confused the layout, so the person taps when ready.
                if (canAutoFocus) input.focus();
            });
    }

    // A mouse and a real keyboard: focusing the box for them is a help.
    const canAutoFocus = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

    /* Intro -> conversation: the first tap on the text box or a chip (or
       a key typed into the box) opens the chat. Not on focus alone, so a
       computer that focuses the box for you still lands on the intro. */
    const chatPage = document.getElementById('chatPage');
    function openChat() {
        if (!chatPage || !chatPage.classList.contains('is-intro')) return;
        chatPage.classList.remove('is-intro');
        chatPage.classList.add('is-chatting');
        requestAnimationFrame(scroll);
    }
    input.addEventListener('pointerdown', openChat);
    input.addEventListener('keydown', openChat);

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        const text = input.value.trim();
        if (text.length > 1) ask(text);
    });

    document.addEventListener('click', function (e) {
        const chip = e.target.closest('[data-ask]');
        if (chip) { openChat(); ask(chip.dataset.ask); }
    });

    /* Questions answered with no internet stay on the phone until the server
       has them: show them after the saved conversation, so a refresh or a
       trip to another page does not lose them. (The offline helper loads
       after this page's script, hence DOMContentLoaded.) */
    const viewingPast = @json((bool) $viewing);
    document.addEventListener('DOMContentLoaded', function () {
        if (viewingPast || !window.GiyaOfflineAI) return;
        const offline = window.GiyaOfflineAI.turns();
        if (!offline.length) return;
        // The empty-chat greeting is not needed once there is a conversation.
        if (@json($messages->isEmpty()) && log.children.length === 1) log.removeChild(log.firstElementChild);
        offline.forEach(t => { addUser(t.q); addBot(t.a, false, 'happy'); });
        const starters = document.getElementById('chatStarters');
        if (starters) starters.hidden = true;
        openChat();
        scroll();
    });

    scroll();
    if (canAutoFocus) input.focus();
})();
</script>
<script>
/**
 * The guide's expressions.
 *
 * Each state is a class on the wrapper; the CSS does the drawing. Keeping the
 * behaviour here and the appearance there means an expression can be redrawn
 * without touching the logic that decides when to use it.
 */
(function () {
    const guide  = document.getElementById('guide');
    if (!guide) return;

    const say    = document.getElementById('guideSay');
    const bubble = document.getElementById('guideBubble');
    const input  = document.getElementById('chatInput');
    const log    = document.getElementById('chatLog');

    const STATES = ['is-idle', 'is-typing', 'is-secret', 'is-thinking', 'is-happy', 'is-sorry', 'is-excited', 'is-tired'];

    /* The mood Giya AI picked for a reply -> the guide's face and what it says. */
    const MOODS = {
        happy:    ['is-happy',    @json(__('giya.chat.here_you_go'))],
        excited:  ['is-excited',  @json(__('giya.chat.mood_excited'))],
        thinking: ['is-thinking', @json(__('giya.chat.mood_thinking'))],
        sorry:    ['is-sorry',    @json(__('giya.chat.mood_sorry'))],
        tired:    ['is-tired',    @json(__('giya.chat.mood_tired'))],
    };

    let restTimer = null;

    const mini = document.getElementById('guideMini');

    function setState(state, line) {
        STATES.forEach(function (c) {
            guide.classList.toggle(c, c === state);
            if (mini) mini.classList.toggle(c, c === state);
        });

        if (line) {
            // Re-trigger the bubble's entrance so a repeat line still registers.
            bubble.classList.remove('is-in');
            void bubble.offsetWidth;
            say.textContent = line;
            bubble.classList.add('is-in');
        }
    }

    function rest(delay) {
        clearTimeout(restTimer);
        restTimer = setTimeout(function () {
            setState('is-idle', guide.dataset.online === '1'
                ? @json(__('giya.chat.ph_1'))
                : @json(__('giya.chat.ph_2')));
        }, delay || 4000);
    }

    /* ---- typing ---- */
    if (input) {
        input.addEventListener('input', function () {
            if (!input.value.trim()) { rest(1200); return; }

            clearTimeout(restTimer);
            setState('is-typing', @json(__('giya.chat.ph_3')));
        });

        input.addEventListener('focus', function () {
            if (!input.value.trim()) setState('is-typing', @json(__('giya.chat.ph_4')));
        });
    }

    /* ---- the conversation ---- */
    if (log) {
        /* Watching the log rather than hooking the fetch: the panel and the
           page both write here, so one observer covers both without either
           script knowing about the guide. */
        new MutationObserver(function (records) {
            records.forEach(function (r) {
                Array.from(r.addedNodes).forEach(function (node) {
                    if (!node.classList) return;

                    if (node.classList.contains('is-user')) {
                        setState('is-thinking', @json(__('giya.chat.thinking')));
                        return;
                    }

                    if (node.querySelector && node.querySelector('.chat-typing')) return;

                    const bot = node.querySelector && node.querySelector('.chat-bubble-bot');
                    if (!bot) return;

                    const mood = node.dataset && node.dataset.mood;

                    // Resting: sleepy until the wait is over, then back to normal.
                    if (node.dataset && node.dataset.rest) {
                        setState('is-tired', @json(__('giya.chat.mood_resting')));
                        rest(Number(node.dataset.rest) * 1000);
                        return;
                    }

                    if (bot.classList.contains('is-offline')) {
                        setState('is-sorry', @json(__('giya.chat.from_records')));
                    } else {
                        const m = MOODS[mood] || MOODS.happy;
                        setState(m[0], m[1]);
                    }
                    rest(mood === 'tired' ? 7000 : 5000);
                });
            });
        }).observe(log, { childList: true });
    }

    /* A blink now and then, so an idle face is not a staring one. */
    setInterval(function () {
        if (guide.classList.contains('is-thinking')) return;
        [guide, mini].forEach(function (g) { if (g) g.classList.add('is-blinking'); });
        setTimeout(function () {
            [guide, mini].forEach(function (g) { if (g) g.classList.remove('is-blinking'); });
        }, 160);
    }, 4200);

    setState('is-idle');
    bubble.classList.add('is-in');
})();
</script>
<script>
/* Chat history: filter the list as the devotee types. */
(function () {
    const search = document.getElementById('chatHistorySearch');
    if (!search) return;
    const items = Array.from(document.querySelectorAll('#chatHistoryList .chat-history-item'));
    const none = document.getElementById('chatHistoryNone');
    search.addEventListener('input', function () {
        const q = search.value.trim().toLowerCase();
        let shown = 0;
        items.forEach(function (li) {
            const hit = !q || li.dataset.title.indexOf(q) !== -1;
            li.hidden = !hit;
            if (hit) shown++;
        });
        none.hidden = shown !== 0;
    });
})();
</script>
@endpush
