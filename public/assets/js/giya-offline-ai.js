/*
 * Giya AI with no internet.
 *
 * Many churches have weak or no signal. While the phone is online this saves
 * GIYA's churches and FAQs (from /chatbot/offline-pack). When the chat cannot
 * reach the server, Giya answers from that saved copy instead of an error.
 */
(function (window) {
    'use strict';
    var KEY = 'giya-offline-pack';
    var pack = null;

    try { pack = JSON.parse(localStorage.getItem(KEY) || 'null'); } catch (e) { pack = null; }

    function refresh() {
        var url = window.GIYA_OFFLINE_PACK_URL;
        if (!url || navigator.onLine === false) return;
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d || !d.churches) return;
                pack = d;
                try { localStorage.setItem(KEY, JSON.stringify(d)); } catch (e) {}
            })
            .catch(function () {});
    }

    function norm(t) {
        return ' ' + String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9 ]+/g, ' ').replace(/\s+/g, ' ').trim() + ' ';
    }

    var STOP = ' the of in and a an to is what when where how church churches simbahan sa ang ng mga san santa sta sto st parish shrine cebu city ';

    function churchScore(c, q) {
        var score = 0;
        var name = norm(c.name);
        if (q.indexOf(name) !== -1) score += 10;
        (c.keywords || []).forEach(function (k) {
            k = norm(k);
            if (k.length > 3 && q.indexOf(k) !== -1) score += 4;
        });
        name.trim().split(' ').forEach(function (w) {
            if (w.length > 3 && STOP.indexOf(' ' + w + ' ') === -1 && q.indexOf(' ' + w + ' ') !== -1) score += 2;
        });
        var town = norm(c.town).trim();
        if (town.length > 3 && q.indexOf(' ' + town + ' ') !== -1) score += 1;
        return score;
    }

    var NOTE = '_No internet right now, so this comes from GIYA\'s saved information._';

    function answer(text) {
        if (!pack) {
            return 'There is no internet right now, and GIYA has not saved its church information on this phone yet. ' +
                'Open GIYA once with signal, then I can answer here even offline.';
        }
        var q = norm(text);
        var wantsHistory = /\b(history|kasaysayan|built|founded|old|origin|story)\b/.test(q);
        var wantsMass = /\b(mass|misa|schedule|time|oras)\b/.test(q);

        var hits = pack.churches
            .map(function (c) { return { c: c, s: churchScore(c, q) }; })
            .filter(function (h) { return h.s >= 2; })
            .sort(function (a, b) { return b.s - a.s; });
        if (hits.length) hits = hits.filter(function (h) { return h.s >= hits[0].s - 1; }).slice(0, 3);

        if (hits.length) {
            return hits.map(function (h) {
                var c = h.c, out = c.line;
                if (c.masses && (wantsMass || hits.length === 1)) out += '\nMasses: ' + c.masses;
                if (c.history && (wantsHistory || hits.length === 1)) out += '\n\n' + c.history;
                return out;
            }).join('\n\n') + '\n\n' + NOTE;
        }

        var best = null, bestScore = 0;
        (pack.faqs || []).forEach(function (f) {
            var s = 0;
            f.k.forEach(function (k) { if (q.indexOf(norm(k)) !== -1) s += norm(k).split(' ').length; });
            if (s > bestScore) { bestScore = s; best = f; }
        });
        if (best) return best.a + '\n\n' + NOTE;

        var regions = { south: 'south', north: 'north', habagatan: 'south', amihanan: 'north' };
        for (var w in regions) {
            if (q.indexOf(' ' + w + ' ') !== -1) {
                var list = pack.churches.filter(function (c) { return (c.region || '').indexOf(regions[w]) !== -1; }).slice(0, 12);
                if (list.length) {
                    return 'Churches GIYA has in the ' + regions[w] + ' of Cebu:\n\n' +
                        list.map(function (c) { return '- **' + c.name + '** (' + c.town + ')'; }).join('\n') + '\n\n' + NOTE;
                }
            }
        }

        if (/\b(visit|churches|list|recommend|suggest)\b/.test(q)) {
            return 'Some churches you can visit in Cebu:\n\n' +
                pack.churches.slice(0, 10).map(function (c) { return '- **' + c.name + '** (' + c.town + ')'; }).join('\n') +
                '\n\nAsk me about one by name for more.\n\n' + NOTE;
        }

        return 'There is no internet right now, so I can only answer from GIYA\'s saved information. ' +
            'Try asking about a church by name, Mass times, Visita Iglesia, or what to know before visiting a church.';
    }

    /* ---- the offline conversation ----
       Questions answered with no internet are kept on the phone (per account),
       so they stay in the chat after a refresh or a move to another page.
       When the signal is back they are sent to the server and join the saved
       conversation and History; only then are they removed from the phone. */
    var USER = String(window.GIYA_USER_ID || 'guest');
    var CHAT_KEY = 'giya-offline-chat:' + USER;
    var HIST_KEY = 'giya-chat-history:' + USER;

    function read(key, fallback) {
        try { return JSON.parse(localStorage.getItem(key) || 'null') || fallback; } catch (e) { return fallback; }
    }
    function write(key, value) {
        try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) {}
    }

    function turns() { return read(CHAT_KEY, []); }

    function saveTurn(q, a) {
        var t = turns();
        t.push({ q: String(q), a: String(a), at: new Date().toISOString() });
        write(CHAT_KEY, t.slice(-50));
    }

    // The last conversation the server showed, for the pop-up with no signal.
    function cacheHistory(d) { if (d && d.messages) write(HIST_KEY, d); }
    function cachedHistory() { return read(HIST_KEY, null); }

    var syncing = false;
    function sync() {
        var url = window.GIYA_OFFLINE_SYNC_URL;
        var t = turns();
        if (!url || !t.length || syncing || navigator.onLine === false) return;
        var meta = document.querySelector('meta[name="csrf-token"]');
        syncing = true;
        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': meta ? meta.content : '' },
            body: JSON.stringify({ turns: t })
        })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (!d || !d.ok) return;
                // Keep anything asked while this was being sent.
                write(CHAT_KEY, turns().slice(t.length));
                window.dispatchEvent(new CustomEvent('giya:offline-synced'));
            })
            .catch(function () {})
            .finally(function () { syncing = false; });
    }

    // Signing out: the next person on a shared phone must not see this conversation.
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (f && f.action && /\/logout(\?|$)/.test(f.action)) {
            try { localStorage.removeItem(HIST_KEY); } catch (err) {}
        }
    }, true);

    window.GiyaOfflineAI = {
        answer: answer, refresh: refresh, ready: function () { return !!pack; },
        turns: turns, saveTurn: saveTurn, sync: sync,
        cacheHistory: cacheHistory, cachedHistory: cachedHistory
    };

    refresh();
    sync();
    window.addEventListener('online', function () { refresh(); sync(); });
})(window);
