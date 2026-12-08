/*
 * "Before you start" on the welcome slides: location and notifications,
 * asked up front like an app does. A website may only show the browser's
 * prompt from a tap, so each has its own Allow button, and the row shows
 * what was decided. Photos need no permission on the web: the pilgrim picks
 * each photo, so that row only says so.
 *
 * Notifications are only allowed here. The phone is subscribed to GIYA's
 * pushes after signing in (giya-push.js), because that needs an account.
 */
(function (window, document, navigator) {
    'use strict';

    var list = document.getElementById('onbPerms');
    if (!list) return;
    var T = list.dataset;

    var isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) ||
        (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

    function row(key) { return list.querySelector('[data-perm="' + key + '"]'); }

    /* 'ask' | 'asking' | 'ok' | 'blocked' | 'later', with a note under the text. */
    function show(key, state, note) {
        var r = row(key);
        if (!r) return;
        var btn = r.querySelector('[data-ask]');
        var n = r.querySelector('[data-note]');
        r.dataset.state = state;
        if (btn) {
            btn.disabled = state !== 'ask';
            btn.className = 'onb-perm-btn' + (state === 'ok' ? ' is-ok' : state === 'blocked' ? ' is-blocked' : state === 'later' ? ' is-later' : '');
            btn.innerHTML = state === 'ok' ? '<i class="bi bi-check-lg" aria-hidden="true"></i> ' + T.allowed
                : state === 'asking' ? T.asking
                : state === 'blocked' ? T.blocked
                : state === 'later' ? T.later
                : T.allow;
        }
        if (n) { n.textContent = note || ''; n.hidden = !note; }
    }

    /* ------------------------------------------------------------ Location */

    function locationStart() {
        if (!window.isSecureContext) return show('location', 'later', T.insecure);
        if (!navigator.geolocation) return show('location', 'later', T.notHere);
        if (navigator.permissions && navigator.permissions.query) {
            navigator.permissions.query({ name: 'geolocation' }).then(function (p) {
                if (p.state === 'granted') show('location', 'ok');
                else if (p.state === 'denied') show('location', 'blocked', isIOS ? T.locBlockedIos : T.locBlocked);
            }).catch(function () { /* Safari before 16: just offer the button */ });
        }
    }

    function askLocation() {
        show('location', 'asking');
        navigator.geolocation.getCurrentPosition(
            function () { show('location', 'ok'); },
            function (err) {
                // Allowed but no fix yet (indoors) still counts as allowed.
                if (err.code === 1) show('location', 'blocked', isIOS ? T.locBlockedIos : T.locBlocked);
                else show('location', 'ok');
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 600000 }
        );
    }

    /* ------------------------------------------------------- Notifications */

    function notifyStart() {
        if (!('Notification' in window) || !('serviceWorker' in navigator)) {
            // iPhone: notifications exist only in GIYA added to the Home Screen.
            return show('notify', 'later', isIOS && !standalone ? T.notifIos : T.notHere);
        }
        if (Notification.permission === 'granted') show('notify', 'ok');
        else if (Notification.permission === 'denied') show('notify', 'blocked', T.notifBlocked);
    }

    function askNotify() {
        show('notify', 'asking');
        var done = function (perm) {
            if (perm === 'granted') {
                show('notify', 'ok');
                // Subscribe this phone after sign-in (giya-push.js).
                try { localStorage.setItem('giya-push-wanted', '1'); } catch (e) { /* private mode */ }
            } else if (perm === 'denied') {
                show('notify', 'blocked', T.notifBlocked);
            } else {
                show('notify', 'ask');
            }
        };
        try {
            var r = Notification.requestPermission(done);
            if (r && r.then) r.then(done);
        } catch (e) { show('notify', 'ask'); }
    }

    list.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-ask]');
        if (!btn || btn.disabled) return;
        var key = btn.closest('[data-perm]').dataset.perm;
        var state = btn.closest('[data-perm]').dataset.state;
        // Once refused, the browser will not ask again: the note says where to change it.
        if (state === 'blocked') return;
        if (key === 'location') askLocation();
        if (key === 'notify') askNotify();
    });

    locationStart();
    notifyStart();
})(window, document, navigator);
