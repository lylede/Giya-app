/* ============================================================================
   GIYA - Leaflet integration
   ----------------------------------------------------------------------------
   Leaflet is served from /assets/js/leaflet.js, so the library never needs the
   network. Tiles try the local folder first and fall back to OpenStreetMap when
   a tile is missing, which lets the map work before `php artisan giya:tiles`
   has been run.

   Two entry points:
     GiyaLeaflet.browse(config)   devotee map - locate me, plan a route
     GiyaLeaflet.picker(config)   admin map  - click to pin, click a pin to edit

   Church pins render as the church's own photo inside a teardrop frame.
   ============================================================================ */
window.GiyaLeaflet = (function () {
    'use strict';

    /* Every phrase this file puts in front of a devotee.
       It is a plain script, so it cannot call Laravel's translator: the page
       passes translated copy in as cfg.labels and these are the fallback. */
    var TEXT = {
        seeDetails:  'See details',
        directions:  'Directions',
        addToRoute:  'Add to route',
        youAreHere:  'You are here',
        finding:     'Finding your location\u2026',
        noGeo:       'This browser cannot share a location.',
        denied:      'Location permission was denied. Allow it in the address bar to use this.',
        /* Not the same thing as being denied, and the difference matters:
           there is no permission to grant, so a devotee sent to look for one
           will not find it. Browsers refuse geolocation outright on a plain
           http:// page that is not localhost, which is exactly what a phone
           testing against a laptop over the LAN is looking at. */
        insecure:    'Location needs a secure connection. This page is on http, so the browser will not share it - open the site over https, or on the computer running it.',
        noFix:       'Could not get a location fix. Try again outdoors or check GPS.',
        noTicking:   'Location is off, so stops will not tick themselves. Turn it on to check in automatically.',
        noFollow:    'Could not follow your location.',
        rough:       'Your location is only approximate, so the arrow cannot follow you street by street. On iPhone, turn on Precise Location for Safari in Settings, Privacy & Security, Location Services.',
        popupStop:   'Stop :order',
        popupVisited:'Visited',
        popupMark:   'Mark visited',
        kmToRoads:   ':km km to :name \u00b7 about :min min by car'
    };

    function say(cfg, key) {
        return (cfg && cfg.labels && cfg.labels[key]) || TEXT[key];
    }

    /**
     * Will the browser hand over a location at all on this origin?
     *
     * Geolocation is gated behind a secure context. https:// qualifies, and
     * so does localhost; a plain http:// address on the LAN does not, which
     * is the setup every phone testing against a laptop is in.
     *
     * isSecureContext is the browser's own answer and is supported
     * everywhere geolocation is, so the host checks below are only a
     * fallback for anything that predates it.
     */
    function secureEnough() {
        if (typeof window.isSecureContext === 'boolean') return window.isSecureContext;

        var host = window.location.hostname;

        return window.location.protocol === 'https:'
            || host === 'localhost'
            || host === '127.0.0.1'
            || host === '[::1]'
            || window.location.protocol === 'file:';
    }

    var CEBU = { lat: 10.3157, lng: 123.8854 };

    /* The map credit: no "Leaflet" link or flag, only the short
       OpenStreetMap credit their free map service requires. */
    if (window.L && L.Control && L.Control.Attribution) {
        L.Control.Attribution.prototype.options.prefix = false;
    }

    /* ---------------------------------------------------------------- tiles */

    function tileLayer(cfg) {
        var local = L.tileLayer(cfg.tileUrl || '/tiles/{z}/{x}/{y}.png', {
            minZoom: 9, maxZoom: 18, subdomains: [''],
            attribution: '&copy; OpenStreetMap',
            errorTileUrl: '/tiles/blank.png'
        });

        // Count misses; if the local cache clearly is not there, swap once.
        var misses = 0, swapped = false;
        local.on('tileerror', function (e) {
            if (swapped || ++misses < 4) return;
            swapped = true;
            e.target.setUrl('https://tile.openstreetmap.org/{z}/{x}/{y}.png');
            e.target.options.subdomains = [''];
            if (cfg.onFallback) cfg.onFallback();
        });

        return local;
    }

    /*
       Tell the page when the map is actually looking at something.

       Leaflet's `load` fires when every tile in view has arrived, which is
       the honest moment to take a loading panel away - a timer would either
       uncover a grey checkerboard on a slow connection or hold a finished
       map hostage on a fast one.

       Two things stop it hanging. A tile server that answers with errors
       fires `tileerror` and never `load`, so a run of those counts as
       arrived; and a hard ceiling gives up regardless, because a map with
       no tiles is still more use than a panel that never leaves.
    */
    function whenTilesArrive(layer, done) {
        var settled = false;
        var failures = 0;

        function finish() {
            if (settled) return;
            settled = true;
            done();
        }

        layer.on('load', finish);

        layer.on('tileerror', function () {
            // The layer swaps source after 4 misses; give that a chance to
            // work before deciding nothing is coming.
            if (++failures >= 12) finish();
        });

        setTimeout(finish, 8000);

        return finish;
    }

    /*
       Add the tiles, and let the page know when they are on screen.

       The class goes on the map's own wrapper - the element holding both
       the canvas and the loading panel - so a page gets the behaviour by
       putting <x-map-loading> beside its map and writing no JavaScript at
       all.
    */
    /* The loading screen (the GIYA pin dropping like water) stays for at
       least five seconds the first time a map opens in a visit, so the drop
       plays through, and at least three seconds on every map after it (back
       to the map, the trip screen, a church's map), when the tiles are
       already in the browser. Only the screen waits: the map itself, and
       anything waiting for its tiles, carry on at once. A slow connection
       keeps it up until the tiles are really there. A map can pass
       loaderMinMs (the admin map passes 0: admins open it many times a day
       and the wait read as lag).

       A visit is the tab or the home-screen app: closing it and opening GIYA
       again counts as a first view again. */
    var LOADING_FIRST_MS = 5000;
    var LOADING_AGAIN_MS = 3000;
    var INTRO_KEY = 'giya-map-intro';

    function introSeen() {
        try { return !!sessionStorage.getItem(INTRO_KEY); } catch (e) { return false; }
    }

    function markIntroSeen() {
        try { sessionStorage.setItem(INTRO_KEY, '1'); } catch (e) { /* private mode: every view counts as the first */ }
    }

    function markReadyWhenTilesArrive(map, cfg) {
        var layer = tileLayer(cfg).addTo(map);
        var started = Date.now();
        var atLeast = cfg.loaderMinMs != null ? cfg.loaderMinMs
            : (introSeen() ? LOADING_AGAIN_MS : LOADING_FIRST_MS);

        // Counted from the moment it starts: leaving the page mid-drop still means it was seen.
        markIntroSeen();

        whenTilesArrive(layer, function () {
            if (cfg.onTilesReady) cfg.onTilesReady();
            var shell = map.getContainer().parentNode;
            if (!shell || !shell.classList) return;
            setTimeout(function () {
                shell.classList.add('is-map-ready');
            }, Math.max(0, atLeast - (Date.now() - started)));
        });

        return layer;
    }

    /* ------------------------------------------------------------ routing */

    /**
     * Road geometry, asked for from the BROWSER.
     *
     * This used to go through the Laravel app, which meant the roads only
     * appeared if PHP itself could reach the routing service - and behind a
     * school or office network, or a PHP without a CA bundle, it could not.
     * The map then blamed the network and drew a straight line.
     *
     * The browser is already on the internet: it loaded this page. Asking it
     * directly removes PHP, .env, the config cache, CSRF and the session from
     * a request that only needs public coordinates. OSRM's public server sends
     * CORS headers precisely so browsers can call it.
     *
     * Answers are kept in localStorage, so a route drawn once redraws with no
     * network at all - which is the state a pilgrim is usually in.
     */
    // Override by setting window.GIYA_OSRM before this file loads - that is
    // the whole change needed to point at a local OSRM later.
    var OSRM = (window.GIYA_OSRM || 'https://router.project-osrm.org') +
               '/route/v1/driving/';

    function cacheGet(key) {
        try {
            var hit = JSON.parse(localStorage.getItem('giya_road_' + key) || 'null');
            // A month, same as the old server-side cache. Churches do not move.
            if (hit && Date.now() - hit.at < 2592000000) return hit.data;
        } catch (e) { /* private mode, full quota - not worth a message */ }
        return null;
    }

    function cachePut(key, data) {
        try {
            localStorage.setItem('giya_road_' + key,
                JSON.stringify({ at: Date.now(), data: data }));
        } catch (e) { /* nothing to do, and nothing the devotee can do */ }
    }

    /**
     * @param  points  [[lat, lng], ...] in the order they should be visited
     * @return Promise resolving the same shape the map already reads, or a
     *         { ok: false, reason } that leaves the straight line in place.
     */
    function roads(points) {
        if (!points || points.length < 2) {
            return Promise.resolve({ ok: false, reason: 'too_few' });
        }

        // OSRM wants lng,lat. Five places is about a metre - finer than a
        // phone fix, and it keeps the cache key stable between calls.
        var coords = points.map(function (p) {
            return p[1].toFixed(5) + ',' + p[0].toFixed(5);
        }).join(';');

        var hit = cacheGet(coords);
        if (hit) {
            hit.cached = true;
            return Promise.resolve(hit);
        }

        return fetch(OSRM + coords + '?overview=full&geometries=geojson&steps=false')
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.json();
            })
            .then(function (body) {
                if (body.code !== 'Ok' || !body.routes || !body.routes.length) {
                    return { ok: false, reason: 'no_route' };
                }

                var route = body.routes[0];
                var line  = (route.geometry.coordinates || []).map(function (c) {
                    // GeoJSON is [lng, lat]; Leaflet wants [lat, lng].
                    return [c[1], c[0]];
                });

                if (!line.length) return { ok: false, reason: 'no_route' };

                var data = {
                    ok: true,
                    geometry: line,
                    distance: Math.round(route.distance),
                    duration: Math.round(route.duration),
                    // The two names the map prints directly.
                    distance_km:  Math.round(route.distance / 100) / 10,
                    duration_min: Math.round(route.duration / 60)
                };

                cachePut(coords, data);
                return data;
            })
            .catch(function (e) {
                return { ok: false, reason: 'offline', detail: e.message };
            });
    }

    /* ---------------------------------------------------------------- pins */

    /**
     * A teardrop frame with the church photo inside. Falls back to a lettered
     * disc when the church has no image, so a pin always renders.
     */
    function churchIcon(church, opts) {
        opts = opts || {};
        var size = opts.size || 46;
        var ring = opts.selected ? 'var(--gold)' : '#fff';
        var glow = opts.selected ? '0 0 0 3px rgba(215,169,74,.55),' : '';

        var inner = church.image
            ? '<img src="' + escapeHtml(church.image) + '" alt="" ' +
              'style="width:100%;height:100%;object-fit:cover;display:block">'
            : '<span style="display:flex;width:100%;height:100%;align-items:center;' +
              'justify-content:center;background:' + escapeHtml(church.color || '#8E3B2F') +
              ';color:#fff;font-weight:700;font-size:' + Math.round(size * 0.42) + 'px">' +
              escapeHtml((church.name || '?').charAt(0)) + '</span>';

        var html =
            '<div class="giya-pin' + (opts.selected ? ' is-selected' : '') + '" ' +
                 'style="width:' + size + 'px;height:' + size + 'px">' +
              '<div class="giya-pin-frame" style="border-color:' + ring + ';' +
                   'box-shadow:' + glow + '0 3px 10px rgba(0,0,0,.4)">' + inner + '</div>' +
              '<span class="giya-pin-tail" style="border-top-color:' + ring + '"></span>' +
            '</div>';

        return L.divIcon({
            html: html,
            className: 'giya-pin-wrap',
            iconSize: [size, size * 1.3],
            iconAnchor: [size / 2, size * 1.3],
            popupAnchor: [0, -size * 1.15]
        });
    }

    /**
     * The small pin the devotee map uses: a church glyph in a round badge.
     *
     * The old photo pins were 46px teardrops, and a Cebu City district puts
     * dozens of churches within a few streets, so they piled into one heap.
     * The badge keeps the photo but is round and small (36px), and nearby
     * badges cluster. Churches with no photo yet show the glyph.
     */
    var CHURCH_GLYPH =
        '<svg viewBox="0 0 24 24" aria-hidden="true">' +
          '<path fill="currentColor" d="M11 1h2v2h2v2h-2v2.2l5.5 3.6V23h-5.5v-5.2a1.5 1.5 0 0 0-3 0V23H4.5V10.8L11 7.2V5H9V3h2z"/>' +
        '</svg>';

    /* Destinations without a photo of their own get the shared placeholder
       drawing, which is unreadable at badge size - they get the glyph. */
    function hasPhoto(church) {
        return !!church.image && church.image.indexOf('/placeholder.') === -1;
    }

    function churchDot(church, opts) {
        opts = opts || {};
        var photo = hasPhoto(church);
        var size = photo ? (opts.selected ? 42 : 36) : (opts.selected ? 32 : 26);

        /* The church's own photo in the round badge, so the devotee can tell
           the churches apart on the map. If it fails to load, the glyph
           takes its place rather than an empty circle. */
        var inner = photo
            ? '<img src="' + escapeHtml(church.image) + '" alt="" loading="lazy" ' +
              'onerror="this.parentNode.classList.remove(\'has-photo\');' +
              'this.parentNode.innerHTML=this.parentNode.getAttribute(\'data-glyph\')">'
            : CHURCH_GLYPH;

        return L.divIcon({
            html: '<span class="giya-dot' + (photo ? ' has-photo' : '') + (opts.selected ? ' is-selected' : '') + '"' +
                    (photo ? ' data-glyph="' + escapeHtml(CHURCH_GLYPH) + '"' : '') + '>' + inner + '</span>',
            className: 'giya-pin-wrap',
            iconSize: [size, size],
            iconAnchor: [size / 2, size / 2],
            popupAnchor: [0, -size / 2 - 2]
        });
    }

    /**
     * Nearby pins merge into one numbered bubble that splits apart as the
     * devotee zooms in. Falls back to a plain layer group if the cluster
     * script did not load, so the map still works - just busier.
     */
    function churchLayer(extra) {
        if (!L.markerClusterGroup) return L.layerGroup();

        return L.markerClusterGroup(L.extend({
            maxClusterRadius: 45,          // px; raise to group more, lower to group less
            showCoverageOnHover: false,
            /* Keep pins that slide off screen. The default drops them, and
               dropping the pin closes its popup - on a phone the popup pans
               the map to fit, its own pin slides off the bottom edge, and
               the details vanished the moment they opened. */
            removeOutsideVisibleBounds: false,
            spiderfyOnMaxZoom: true,       // fans out churches that share a spot
            disableClusteringAtZoom: 16,   // street level: every church on its own
            iconCreateFunction: function (cluster) {
                var n = cluster.getChildCount();
                var size = n < 10 ? 34 : n < 50 ? 40 : 46;
                return L.divIcon({
                    html: '<span>' + n + '</span>',
                    className: 'giya-cluster',
                    iconSize: [size, size]
                });
            }
        }, extra || {}));
    }

    function userIcon() {
        return L.divIcon({
            html: '<span class="giya-me"><span class="giya-me-dot"></span></span>',
            className: 'giya-pin-wrap',
            iconSize: [22, 22],
            iconAnchor: [11, 11]
        });
    }

    /* The devotee on a pilgrimage: an arrow pointing the way they are going. */
    function arrowIcon(deg) {
        return L.divIcon({
            html: '<span class="giya-me is-arrow"><svg class="giya-me-arrow" viewBox="0 0 24 24" ' +
                  'style="transform:rotate(' + Math.round(deg) + 'deg)" aria-hidden="true">' +
                  '<path d="M12 2.5 19.5 20.5 12 16.3 4.5 20.5Z"/></svg></span>',
            className: 'giya-pin-wrap',
            iconSize: [30, 30],
            iconAnchor: [15, 15]
        });
    }

    /* ------------------------------------------------------------- geometry */

    function km(a, b) {
        var R = 6371, dLat = rad(b.lat - a.lat), dLng = rad(b.lng - a.lng);
        var h = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) *
                Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return R * 2 * Math.atan2(Math.sqrt(h), Math.sqrt(1 - h));
    }

    function rad(d) { return d * Math.PI / 180; }

    /** Nearest-neighbour ordering from a start point. */
    function orderStops(start, stops) {
        var left = stops.slice(), here = start, out = [];
        while (left.length) {
            var best = 0, bestD = Infinity;
            for (var i = 0; i < left.length; i++) {
                var d = km(here, left[i]);
                if (d < bestD) { bestD = d; best = i; }
            }
            here = left[best];
            out.push(left.splice(best, 1)[0]);
        }
        return out;
    }

    function escapeHtml(v) {
        return String(v == null ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    /* =========================================================== DEVOTEE MAP */

    function browse(cfg) {
        var map = L.map(cfg.element, {
            center: [cfg.center ? cfg.center.lat : CEBU.lat, cfg.center ? cfg.center.lng : CEBU.lng],
            zoom: cfg.zoom || 12,
            zoomControl: false      // replaced by the .map-tools stack
        });

        markReadyWhenTilesArrive(map, cfg);

        var markers = {};
        var churches = (cfg.churches || []).filter(function (c) { return c.lat && c.lng; });
        var group = churchLayer().addTo(map);
        var routeLine = null;
        var meMarker = null;
        var me = null;
        var selected = [];

        /* On a phone the page shows a church in its bottom sheet instead of a
           popup (cfg.sheet() says when). The popup is bound on demand so
           a tap in sheet mode never opens one. */
        function sheetMode() {
            return typeof cfg.sheet === 'function' && cfg.sheet();
        }

        function openPopupFor(m, c) {
            if (!m.getPopup()) {
                m.bindPopup(popupHtml(c), {
                    autoPanPadding: [10, 10],
                    maxWidth: 260,
                    className: compactPopups() ? 'giya-popup-compact' : ''
                });
            }
            m.openPopup();
        }

        churches.forEach(function (c) {
            var m = L.marker([c.lat, c.lng], { icon: churchDot(c), title: c.name })
                .addTo(group);

            m.on('click', function () {
                if (!sheetMode()) openPopupFor(m, c);
                if (cfg.onSelect) cfg.onSelect(c.id);
            });
            m._giyaChurch = c;
            markers[c.id] = m;
        });

        function frameAll() {
            if (!churches.length) return;
            map.fitBounds(L.latLngBounds(churches.map(function (c) {
                return [c.lat, c.lng];
            })).pad(0.18));
        }

        /* A short map (a phone) gets the compact popup: photo beside the
           name and the actions in one row, so the whole popup fits inside
           the map instead of being taller than it. */
        function compactPopups() {
            return map.getContainer().clientHeight < 420;
        }

        function popupHtml(c) {
            return '<div class="giya-popup">' +
                (c.image ? '<img src="' + escapeHtml(c.image) + '" alt="">' : '') +
                '<strong>' + escapeHtml(c.name) + '</strong>' +
                '<span>' + escapeHtml(c.category || '') + ' &middot; ' + escapeHtml(c.location || '') + '</span>' +
                (c.hours ? '<span>' + escapeHtml(c.hours) + '</span>' : '') +
                '<div class="giya-popup-row">' +
                (c.details
                    ? '<a class="giya-popup-btn is-secondary" href="' + escapeHtml(c.details) + '"' +
                          ' data-details="' + escapeHtml(c.details) + '"' +
                          ' data-church="' + escapeHtml(c.name) + '">' + escapeHtml(say(cfg, 'seeDetails')) + '</a>'
                    : '') +
                '<button type="button" class="giya-popup-btn"' +
                        ' onclick="GiyaLeaflet.directionsTo(' + c.id + ')">' + escapeHtml(say(cfg, 'directions')) + '</button>' +
                '<button type="button" class="giya-popup-btn is-secondary"' +
                        ' onclick="GiyaLeaflet.addStop(' + c.id + ')">' + escapeHtml(say(cfg, 'addToRoute')) + '</button>' +
                '</div>' +
                '</div>';
        }

        /* ---- locate me ---- */
        function locate(onDone) {
            /* Checked before the call, not after it. On an insecure origin
               getCurrentPosition does not reject with its own reason: it
               invokes the error callback with code 1, the same code a real
               refusal carries, so the page told the devotee they had denied
               a permission they were never asked for. */
            if (!secureEnough()) {
                if (cfg.onStatus) cfg.onStatus(say(cfg, 'insecure'), 'error');
                if (onDone) onDone();
                return;
            }

            if (!navigator.geolocation) {
                if (cfg.onStatus) cfg.onStatus(say(cfg, 'noGeo'), 'error');
                return;
            }

            if (cfg.onStatus) cfg.onStatus(say(cfg, 'finding'), 'info');

            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    me = { lat: pos.coords.latitude, lng: pos.coords.longitude };

                    if (meMarker) map.removeLayer(meMarker);
                    meMarker = L.marker([me.lat, me.lng], { icon: userIcon(), zIndexOffset: 900 })
                        .bindPopup(say(cfg, 'youAreHere'))
                        .addTo(map);

                    if (!keepView) map.setView([me.lat, me.lng], 14);

                    if (cfg.onLocated) cfg.onLocated(me, nearest(me));
                    if (cfg.onStatus) cfg.onStatus('', 'clear');
                    if (onDone) onDone();
                },
                function (err) {
                    var msg = err.code === 1 ? say(cfg, 'denied') : say(cfg, 'noFix');
                    if (cfg.onStatus) cfg.onStatus(msg, 'error');
                    if (onDone) onDone();
                },
                { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
            );
        }

        function nearest(from) {
            return churches
                .map(function (c) {
                    return { church: c, km: km(from, { lat: c.lat, lng: c.lng }) };
                })
                .sort(function (a, b) { return a.km - b.km; })
                .slice(0, 12);
        }

        /* ---- route ----
           Two passes. The straight line appears immediately so the map never
           looks frozen, then the road-following geometry replaces it when the
           routing service answers. If that call fails for any reason - no key,
           quota spent, no connection - the straight line simply stays. */
        function drawRoute() {
            if (routeLine) { map.removeLayer(routeLine); routeLine = null; }

            var stops = selected.map(function (id) {
                var c = churches.filter(function (x) { return x.id === id; })[0];
                return c ? { id: c.id, name: c.name, lat: c.lat, lng: c.lng } : null;
            }).filter(Boolean);

            if (!stops.length) {
                lastPath = [];
                if (cfg.onRoute) cfg.onRoute([], 0, { mode: 'none' });
                return;
            }

            var start = me || { lat: stops[0].lat, lng: stops[0].lng };
            var ordered = orderStops(start, stops);
            var path = (me ? [[me.lat, me.lng]] : []).concat(
                ordered.map(function (s) { return [s.lat, s.lng]; })
            );

            paint(path, true);

            var direct = 0;
            for (var i = 1; i < path.length; i++) {
                direct += km({ lat: path[i - 1][0], lng: path[i - 1][1] },
                             { lat: path[i][0],     lng: path[i][1] });
            }

            if (cfg.onRoute) cfg.onRoute(ordered, direct, { mode: 'direct', pending: true });

            fetchRoads(path, ordered, direct);
        }

        /**
         * Draw the line. `dashed` marks it as an approximation.
         *
         * `fit` frames the whole route. Only asked for when the person asks
         * (the Show whole route button) or a saved trip opens. Adding or
         * removing a church never moves the map: the person is looking at the
         * church they just tapped, and a pilgrimage across Cebu is always
         * partly off a phone's screen, so "fit when off-screen" meant every
         * Add to route zoomed out and away, and again when the roads arrived.
         */
        var lastPath = [];

        function paint(path, dashed, fit) {
            if (routeLine) { map.removeLayer(routeLine); }

            routeLine = L.layerGroup().addTo(map);
            lastPath = path;

            L.polyline(path, {
                color: '#8E3B2F', weight: dashed ? 4 : 6, opacity: .85,
                dashArray: dashed ? '1 8' : null, lineCap: 'round', lineJoin: 'round'
            }).addTo(routeLine);

            L.polyline(path, {
                color: '#D7A94A', weight: dashed ? 1.5 : 2, opacity: .9
            }).addTo(routeLine);

            if (fit) fitRoute();
        }

        /** Frame the whole route. A single point has no bounds worth fitting. */
        function fitRoute() {
            if (lastPath.length < 2 || !routeLine) return;
            map.fitBounds(L.polyline(lastPath).getBounds().pad(0.15), { animate: true });
        }

        /** Ask for road geometry; leave the straight line alone on failure. */
        function fetchRoads(path, ordered, directKm) {
            if (path.length < 2) return;

            roads(path).then(function (data) {
                if (!data.ok) {
                    if (cfg.onRoute) {
                        cfg.onRoute(ordered, directKm, { mode: 'direct', reason: data.reason });
                    }
                    return;
                }

                paint(data.geometry, false);

                if (cfg.onRoute) {
                    cfg.onRoute(ordered, data.distance_km, {
                        mode: 'road',
                        minutes: data.duration_min,
                        cached: !!data.cached
                    });
                }
            });
        }

        function addStop(id) {
            if (selected.indexOf(id) === -1) selected.push(id);
            highlight();
            drawRoute();
        }

        /** Add if absent, remove if present - what a tick control should do. */
        function toggleStop(id) {
            if (selected.indexOf(id) === -1) {
                selected.push(id);
            } else {
                selected = selected.filter(function (x) { return x !== id; });
            }
            highlight();
            drawRoute();
        }

        function removeStop(id) {
            selected = selected.filter(function (x) { return x !== id; });
            highlight();
            drawRoute();
        }

        function clearRoute() {
            selected = [];
            highlight();
            drawRoute();
        }

        function highlight() {
            churches.forEach(function (c) {
                var m = markers[c.id];
                if (m) m.setIcon(churchDot(c, { selected: selected.indexOf(c.id) !== -1 }));
            });
        }

        /**
         * Show only the churches whose ids are given, and frame them.
         *
         * The map should answer the same question the list is answering. With
         * every pin left on screen, searching "san" narrows the list to three
         * while the map still shows nine - so the map contradicts the list.
         */
        /* While true the map stays where it was put (a church opened from
           its own page): filtering and a location fix no longer reframe it. */
        var keepView = false;

        /* Which churches the map last framed. The list redraws for many
           reasons (a church added to the route, a tick, a removal), and each
           redraw calls showOnly with the same churches: framing them again
           pulled the map back out over Cebu after every Add to route. Now the
           map only moves when the set shown changes (a search, a filter). */
        var framedKey = null;

        function showOnly(ids) {
            var shown = [];
            var key = ids.slice().sort(function (x, y) { return x - y; }).join(',');
            var sameSet = key === framedKey;
            framedKey = key;

            churches.forEach(function (c) {
                var m = markers[c.id];
                if (!m) return;

                // Ask the group, not the map: a pin folded into a cluster
                // bubble is in the group but not on the map.
                if (ids.indexOf(c.id) !== -1) {
                    if (!group.hasLayer(m)) group.addLayer(m);
                    shown.push([c.lat, c.lng]);
                } else if (group.hasLayer(m)) {
                    group.removeLayer(m);
                }
            });

            if (!shown.length || keepView || sameSet) return;

            // One match reads better centred than filling the screen.
            if (shown.length === 1) {
                map.setView(shown[0], 15, { animate: true });
            } else {
                map.fitBounds(L.latLngBounds(shown).pad(0.22), { animate: true });
            }
        }

        function focus(id) {
            var m = markers[id];
            if (!m) return;

            var c = m._giyaChurch;

            // In sheet mode the sheet shows the church; the map only centres it.
            if (sheetMode()) {
                map.setView(m.getLatLng(), Math.max(map.getZoom(), 16), { animate: true });
                return;
            }

            // A clustered pin has no popup to open until it is split out.
            if (group.zoomToShowLayer && group.hasLayer(m)) {
                map.setView(m.getLatLng(), 16, { animate: false });
                group.zoomToShowLayer(m, function () { openPopupFor(m, c); });
                return;
            }

            map.setView(m.getLatLng(), 16, { animate: true });
            openPopupFor(m, c);
        }

        /** Hand the ordered stops to Google Maps for turn-by-turn (needs data). */
        function externalDirections() {
            var stops = selected.map(function (id) {
                return churches.filter(function (c) { return c.id === id; })[0];
            }).filter(Boolean);

            if (!stops.length) return null;

            var ordered = orderStops(me || { lat: stops[0].lat, lng: stops[0].lng }, stops);
            var pts = ordered.map(function (s) { return s.lat + ',' + s.lng; });
            var origin = me ? me.lat + ',' + me.lng : pts.shift();
            var dest = pts.pop();

            return 'https://www.google.com/maps/dir/?api=1' +
                   '&origin=' + origin + '&destination=' + dest +
                   (pts.length ? '&waypoints=' + pts.join('|') : '') +
                   '&travelmode=driving';
        }

        // Size first, then frame - fitBounds against a stale size picks the
        // wrong centre and zoom.
        setTimeout(function () { map.invalidateSize(); frameAll(); }, 200);
        window.addEventListener('resize', function () { map.invalidateSize(); });

        /**
         * The way from where the devotee is to one church.
         *
         * Needs a position, so it asks for one first if there is none yet -
         * a devotee who taps Directions has already said what they want, and
         * making them find the locate button first would be a second ask.
         */
        function directionsTo(id) {
            var church = churches.filter(function (c) { return c.id === id; })[0];
            if (!church) return;

            function draw() {
                var from = [me.lat, me.lng];
                var to   = [church.lat, church.lng];

                paint([from, to], true, true);    // straight away, so nothing stalls

                roads([from, to]).then(function (d) {
                    if (!d.ok) {
                        if (cfg.onStatus) {
                            cfg.onStatus(d.reason === 'offline'
                                ? 'Could not reach the routing service, so the line is direct.'
                                : 'No road route to ' + church.name + '.', 'error');
                        }
                        return;
                    }

                    paint(d.geometry, false, true);

                    if (cfg.onStatus) {
                        cfg.onStatus(say(cfg, 'kmToRoads')
                            .split(':km').join(d.distance_km)
                            .split(':name').join(church.name)
                            .split(':min').join(d.duration_min), 'info');
                    }
                });
            }

            if (me) { draw(); return; }

            if (cfg.onStatus) cfg.onStatus(say(cfg, 'finding'), 'info');
            locate(function () { if (me) draw(); });
        }

        return {
            map: map, locate: locate, focus: focus, frameAll: frameAll,
            keepView: function (on) { keepView = !!on; },
            showOnly: showOnly,
            addStop: addStop, toggleStop: toggleStop, fitRoute: fitRoute,
            removeStop: removeStop, clearRoute: clearRoute,
            externalDirections: externalDirections,
            directionsTo: directionsTo,
            selected: function () { return selected.slice(); },
            distanceTo: function (c) { return me ? km(me, c) : null; }
        };
    }

    /* ============================================================= ADMIN MAP */

    function picker(cfg) {
        var map = L.map(cfg.element, {
            center: [CEBU.lat, CEBU.lng],
            zoom: cfg.zoom || 12
        });

        markReadyWhenTilesArrive(map, cfg);

        var existing = L.layerGroup().addTo(map);
        var pin = null;

        // how: 'click' (a click on empty map) or 'drag' (the pin was dragged).
        function report(latlng, how) {
            var lat = Math.round(latlng.lat * 1e8) / 1e8;
            var lng = Math.round(latlng.lng * 1e8) / 1e8;
            if (cfg.latInput) document.querySelector(cfg.latInput).value = lat.toFixed(8);
            if (cfg.lngInput) document.querySelector(cfg.lngInput).value = lng.toFixed(8);
            if (cfg.onPin) cfg.onPin(lat, lng, how || 'click');
        }

        function place(lat, lng, silent) {
            var ll = L.latLng(lat, lng);
            if (!pin) {
                pin = L.marker(ll, {
                    icon: churchIcon({ name: 'New', color: '#D7A94A' }, { selected: true, size: 44 }),
                    draggable: true, zIndexOffset: 1000
                }).addTo(map);
                pin.on('dragend', function (e) { report(e.target.getLatLng(), 'drag'); });
            } else {
                pin.setLatLng(ll);
            }
            if (!silent) report(ll, 'click');
        }

        map.on('click', function (e) { place(e.latlng.lat, e.latlng.lng); });

        /*
         * The admin map: nearby pins group into one numbered bubble (about
         * 166 pins become about 15 at the start, which is what made it lag),
         * and every pin is made once. Filtering shows and hides pins that
         * already exist instead of deleting and remaking all of them.
         */
        if (cfg.cluster && L.markerClusterGroup) {
            map.removeLayer(existing);
            existing = churchLayer({
                chunkedLoading: true,              // add pins in batches; the page stays responsive
                removeOutsideVisibleBounds: true,  // admin: no popups to keep open, so drop off-screen pins
                iconCreateFunction: function (cluster) {
                    var kids = cluster.getAllChildMarkers();
                    var n = kids.length, need = 0;
                    kids.forEach(function (k) { if (k.options.giyaIssues) need++; });
                    var size = n < 10 ? 34 : n < 50 ? 40 : 46;
                    return L.divIcon({
                        html: '<span>' + n + '</span>' + (cfg.showIssues && need ? '<i class="giya-cluster-need" title="' + need + ' need attention">' + need + '</i>' : ''),
                        className: 'giya-cluster',
                        iconSize: [size, size]
                    });
                }
            }).addTo(map);
        }

        var byId = {}, pickedId = null;

        function make(c) {
            var issues = cfg.showIssues && c.issues ? c.issues.length : 0;
            var m = L.marker([c.lat, c.lng], {
                icon: churchIcon(c, { size: 42 }),
                opacity: c.active ? 1 : 0.55,
                title: c.name,
                giyaIssues: issues,
                // Admin: drag a pin that is in the wrong place to fix it.
                draggable: !!cfg.onChurchMove
            })
                .on('click', function () { if (cfg.onChurchClick) cfg.onChurchClick(c); })
                .bindTooltip(escapeHtml(c.name), { direction: 'top', offset: [0, -50] });

            if (cfg.onChurchMove) {
                var from = L.latLng(c.lat, c.lng);
                m.on('dragend', function (e) {
                    var to = e.target.getLatLng();
                    cfg.onChurchMove(c, to.lat, to.lng, function undo() { m.setLatLng(from); }, function keep() {
                        from = to; c.lat = to.lat; c.lng = to.lng;
                    });
                });
            }

            // A grouped pin has no element until it is shown, so the badge
            // and the ring go on each time it appears.
            m.on('add', function () {
                var el = m.getElement();
                if (!el) return;
                if (issues) { el.classList.add('has-issues'); el.setAttribute('data-issues', issues); }
                el.classList.toggle('is-picked', c.id === pickedId);
            });
            return m;
        }

        function draw(churches) {
            existing.clearLayers();
            byId = {};
            var list = [];
            (churches || []).forEach(function (c) {
                if (!c.lat || !c.lng) return;
                byId[c.id] = make(c);
                list.push(byId[c.id]);
            });
            if (existing.addLayers) existing.addLayers(list);
            else list.forEach(function (m) { existing.addLayer(m); });
        }

        // Show only the churches for which keep(c) is true. Pins are not remade.
        function filter(churches, keep) {
            var show = [], hide = [];
            (churches || []).forEach(function (c) {
                var m = byId[c.id];
                if (!m) return;
                var on = existing.hasLayer(m);
                if (keep(c) && !on) show.push(m);
                else if (!keep(c) && on) hide.push(m);
            });
            if (existing.removeLayers) { existing.removeLayers(hide); existing.addLayers(show); }
            else { hide.forEach(function (m) { existing.removeLayer(m); }); show.forEach(function (m) { existing.addLayer(m); }); }
        }

        draw(cfg.churches);

        setTimeout(function () { map.invalidateSize(); }, 200);
        window.addEventListener('resize', function () { map.invalidateSize(); });

        return {
            map: map, place: place, draw: draw, filter: filter,
            // Put a church's pin somewhere else (used by Undo after a move).
            moveTo: function (id, lat, lng) { if (byId[id]) byId[id].setLatLng([lat, lng]); },
            // Zoom until a grouped pin is on its own, then run done().
            reveal: function (id, done) {
                var m = byId[id];
                if (m && existing.zoomToShowLayer) existing.zoomToShowLayer(m, done || function () {});
                else if (done) done();
            },
            clear: function () { if (pin) { map.removeLayer(pin); pin = null; } },
            focus: function (lat, lng) { map.setView([lat, lng], 16); },
            // Ring the pin of the church whose panel is open.
            select: function (id) {
                pickedId = id;
                Object.keys(byId).forEach(function (k) {
                    var el = byId[k].getElement();
                    if (el) el.classList.toggle('is-picked', Number(k) === id);
                });
            }
        };
    }

    /* =========================================================== PILGRIMAGE
       A numbered, ordered route. Pins carry their stop number and recolour as
       stops are marked visited. Same road-following logic as browse().
       --------------------------------------------------------------------- */
    function pilgrimage(cfg) {
        var map = L.map(cfg.element, { center: [CEBU.lat, CEBU.lng], zoom: 12 });
        markReadyWhenTilesArrive(map, cfg);

        var pins = {};
        var line = null;
        var stops = (cfg.stops || []).filter(function (s) { return s.lat && s.lng; });

        function numberedIcon(stop, state) {
            var fill = state === 'visited' ? '#6B9B5A'
                     : state === 'current' ? '#D7A94A' : '#8E3B2F';
            var text = state === 'visited' ? '&#10003;' : stop.order;

            return L.divIcon({
                // giya-upright keeps the pin standing when the map is turned.
                html: '<div class="giya-upright"><div class="giya-numpin' + (state === 'current' ? ' is-current' : '') + '">' +
                        '<span class="giya-numpin-body" style="background:' + fill + '">' + text + '</span>' +
                        '<span class="giya-numpin-tail" style="border-top-color:' + fill + '"></span>' +
                      '</div></div>',
                className: 'giya-pin-wrap',
                iconSize: [34, 44],
                iconAnchor: [17, 44],
                popupAnchor: [0, -40]
            });
        }

        /* The popup is where a stop is marked visited: the devotee is looking
           at the pin for the church they are standing outside, so the action
           belongs there rather than on a button in the corner. */
        function popupFor(s) {
            return '<div class="giya-popup">' +
                (s.image ? '<img src="' + escapeHtml(s.image) + '" alt="">' : '') +
                '<strong>' + escapeHtml(s.name) + '</strong>' +
                '<span>' + say(cfg, 'popupStop').split(':order').join(s.order) +
                    ' &middot; ' + escapeHtml(s.location || '') + '</span>' +
                (s.visited
                    ? '<span class="giya-popup-done">' + escapeHtml(say(cfg, 'popupVisited')) + '</span>'
                    : '<button type="button" class="giya-popup-btn" ' +
                          'onclick="GiyaActive.mark(' + s.id + ')">' +
                          escapeHtml(say(cfg, 'popupMark')) + '</button>') +
                '</div>';
        }

        /* On a phone the stop's card is the compact one (photo beside the
           name), and it opens clear of the trip card and the bottom panel. */
        function popupOptions() {
            var phone = window.innerWidth <= 1024;
            var pad = cfg.viewPadding ? cfg.viewPadding() : null;
            var o = { className: phone ? 'giya-popup-compact giya-popup-stop' : 'giya-popup-stop' };
            if (pad) {
                o.autoPanPaddingTopLeft = [12, pad[0] + 8];
                o.autoPanPaddingBottomRight = [12, pad[1] + 8];
            }
            return o;
        }

        function refreshPopup(id) {
            var s = stops.filter(function (x) { return x.id === id; })[0];
            if (s && pins[id]) pins[id].setPopupContent(popupFor(s));
        }

        function stateOf(stop, currentId) {
            if (stop.visited) return 'visited';
            return stop.id === currentId ? 'current' : 'pending';
        }

        function draw(currentId) {
            stops.forEach(function (s) {
                var state = stateOf(s, currentId);

                if (pins[s.id]) {
                    pins[s.id].setLatLng([s.lat, s.lng]);
                    pins[s.id].setZIndexOffset(state === 'current' ? 800 : 0);
                    pins[s.id].setIcon(numberedIcon(s, state));
                    return;
                }

                pins[s.id] = L.marker([s.lat, s.lng], {
                    icon: numberedIcon(s, state),
                    zIndexOffset: state === 'current' ? 800 : 0
                })
                    .bindPopup(popupFor(s), popupOptions())
                    .addTo(map);
            });
        }

        /*
           The route, in three states rather than one line.

           A pilgrimage in progress is three different things at once: what has
           been walked, what is being walked now, and what is still to come.
           Drawn as a single line they were indistinguishable, and the leg that
           actually matters - the devotee's own position to the church they are
           heading for - was not drawn at all, so the map showed a route
           between churches while saying nothing about how to reach the first
           one.

           Blue is the way to go now, and it is the same blue as the location
           dot, so the rule to learn is "the blue line is mine". Green behind,
           faint brown ahead. Three states rather than a colour per leg,
           because seven bright lines over Cebu City say which legs exist but
           not which one you are on.
        */
        var LEG = {
            done:     { color: '#6B9B5A', weight: 4, opacity: .55 },
            live:     { color: '#2563EB', weight: 6, opacity: .95 },
            upcoming: { color: '#8E3B2F', weight: 3, opacity: .6, dashArray: '2 9' }
        };

        /* Named for what it is rather than `here`: locate() and track() each
           declare their own `here` for the fix they just received, and two
           variables one letter apart in the same file is a bug waiting to be
           written. */
        var myPosition = null;   // last known position, once there is one
        var liveGeometry = null; // the roads of the live leg, once they arrive
        var liveFrom   = null;   // where the live leg was last drawn from

        /* How far the devotee moves before the live leg is asked for again.
           Every fix would be a routing request every few seconds; 150 m is
           about two blocks, far enough that the drawn line has visibly stopped
           matching where they are. */
        var LIVE_REDRAW_M = 150;

        function nextIndex() {
            for (var i = 0; i < stops.length; i++) {
                if (!stops[i].visited) return i;
            }
            return -1;
        }

        /*
           The legs to draw, in order.

           The leg arriving at the next unvisited stop is the live one, drawn
           from the devotee rather than from the previous church - which is
           also what makes this work after an arrival: tick the first stop and
           the live leg becomes their position to the second, without anything
           having to ask for it.
        */
        function legs() {
            var out  = [];
            var next = nextIndex();

            for (var j = 0; j + 1 < stops.length; j++) {
                var a = stops[j], b = stops[j + 1];

                // Replaced by the live leg below, when we know where they are.
                if (myPosition && next === j + 1) continue;

                out.push({
                    path:  [[a.lat, a.lng], [b.lat, b.lng]],
                    state: (a.visited && b.visited) ? 'done' : 'upcoming'
                });
            }

            if (myPosition && next !== -1) {
                var n = stops[next];
                out.push({
                    path:  [[myPosition.lat, myPosition.lng], [n.lat, n.lng]],
                    state: 'live',
                    live:  true
                });
            }

            return out;
        }

        /*
           Room to leave at the edges when framing the route.

           On a phone the sheet covers the bottom of the map, so a route
           framed to the whole element can be centred underneath it - the
           devotee sees an empty map and their own churches are behind the
           panel. The page knows how tall its sheet is; this asks.
        */
        function fitPadding() {
            var pad = cfg.viewPadding ? cfg.viewPadding() : null;
            if (!pad) return {};

            return {
                paddingTopLeft:     [14, pad[0]],
                paddingBottomRight: [14, pad[1]]
            };
        }

        function route(fit) {
            if (line) map.removeLayer(line);
            line = L.layerGroup().addTo(map);

            var all    = legs();
            var corners = [];

            if (!all.length) {
                if (fit && stops.length === 1) map.setView([stops[0].lat, stops[0].lng], 15);
                return;
            }

            all.forEach(function (leg) {
                var style = LEG[leg.state];
                var poly  = L.polyline(leg.path, {
                    color:     style.color,
                    weight:    style.weight,
                    opacity:   style.opacity,
                    dashArray: style.dashArray || null,
                    lineCap:   'round',
                    lineJoin:  'round'
                }).addTo(line);

                corners = corners.concat(leg.path);

                /* Straight first, roads when they arrive - the same two passes
                   the browsing map uses, so a leg is never invisible while a
                   request is in flight. Answers are cached, so walking a route
                   twice costs one round trip. */
                var drawnInto = line;
                roads(leg.path).then(function (d) {
                    if (!d.ok || !d.geometry.length) {
                        if (leg.live && cfg.onRoadsFailed) cfg.onRoadsFailed(d.reason);
                        return;
                    }
                    // Repainted while we waited: this polyline is off the map.
                    if (drawnInto !== line) return;

                    poly.setLatLngs(d.geometry);
                    if (leg.live) liveGeometry = d.geometry;
                    if (leg.live && cfg.onRoads) cfg.onRoads(d);
                });
            });

            if (fit) map.fitBounds(L.polyline(corners).getBounds().pad(0.12), fitPadding());
        }

        /* A new position only redraws when it has moved the route somewhere
           the old one no longer describes. */
        function positionChanged(pos) {
            myPosition = pos;

            var moved = !liveFrom || km(myPosition, liveFrom) * 1000 > LIVE_REDRAW_M;
            if (!moved) return;

            liveFrom = myPosition;
            route(false);
        }

        draw(cfg.currentId);
        route(true);

        setTimeout(function () { map.invalidateSize(); }, 200);
        window.addEventListener('resize', function () { map.invalidateSize(); });

        /* Show where the devotee is, and how far the next stop is. */
        var meMarker = null, meRing = null;

        function showMe(here, accuracy) {
            if (meMarker) map.removeLayer(meMarker);
            if (meRing) map.removeLayer(meRing);

            meRing = L.circle([here.lat, here.lng], {
                radius: accuracy || 30,
                color: '#2563EB', weight: 1,
                fillColor: '#2563EB', fillOpacity: .08
            }).addTo(map);

            meMarker = L.marker([here.lat, here.lng], {
                icon: arrowIcon(arrowDeg(here)), zIndexOffset: 900
            }).bindPopup(say(cfg, 'youAreHere')).addTo(map);
        }

        /*
           The arrow, and the map that turns with it.

           Once a pilgrimage has started, the blue dot is an arrow pointing the
           way the devotee is going. The direction comes from moving: the
           phone's own heading when it reports one while moving, otherwise
           the line between two fixes at least 8 m apart. Before they have
           moved, it points along the blue line to the next church.

           The map itself always stays north-up: only the arrow turns, the
           way the devotee is facing or going (turning the whole map was
           confusing). The location button keeps the devotee in view as they
           go; the first touch or drag on the map stops following.
           (Older note:) The location button turned the map so the arrow points up and kept
           the devotee in view as they go, like Google Maps. Leaflet cannot
           turn a map, so the map's box is made as big as the screen's
           diagonal (no bare corners at any angle) and turned with CSS; the
           church pins are turned back so they stand upright. A turned map
           cannot be dragged or tapped accurately, so the first touch, click
           or wheel turns it back to north and stops following, and that
           touch is used up doing so. Tap the button again to turn it back.
        */
        var heading  = null;     // degrees clockwise from north, from moving
        var lastStep = null;     // the fix the last step is measured from
        var STEP_M   = 8;        // smaller steps are GPS wobble, not walking
        var turned   = false;
        var turnShown = 0;       // the angle on screen, unwrapped so 359 to 1 is a nudge
        var box      = map.getContainer();
        var boxHome  = box.getAttribute('style') || '';
        var holder   = box.parentNode;
        var credit   = null;
        var swallowClick = false;

        function bearing(a, b) {
            var p1 = rad(a.lat), p2 = rad(b.lat), dl = rad(b.lng - a.lng);
            var y = Math.sin(dl) * Math.cos(p2);
            var x = Math.cos(p1) * Math.sin(p2) - Math.sin(p1) * Math.cos(p2) * Math.cos(dl);
            return (Math.atan2(y, x) * 180 / Math.PI + 360) % 360;
        }

        function toPoint(p) {
            return Array.isArray(p) ? { lat: p[0], lng: p[1] } : { lat: p.lat, lng: p.lng };
        }

        /* Along the blue line: a point about 30 m ahead of the nearest one. */
        function routeBearing(here) {
            if (!here) return null;
            var path = (liveGeometry || []).map(toPoint);
            if (path.length > 1) {
                var best = 0, bestKm = Infinity;
                path.forEach(function (p, i) {
                    var d = km(here, p);
                    if (d < bestKm) { bestKm = d; best = i; }
                });
                for (var i = best; i < path.length; i++) {
                    if (km(here, path[i]) * 1000 >= 30) return bearing(here, path[i]);
                }
            }
            var n = stops[nextIndex()];
            return n && km(here, n) * 1000 > 5 ? bearing(here, n) : null;
        }

        function arrowDeg(here) {
            if (heading !== null) return heading;
            var r = routeBearing(here || myPosition);
            return r === null ? 0 : r;
        }

        function stepped(pos, here) {
            var c = pos.coords;
            var moved = lastStep && km(lastStep, here) * 1000 >= STEP_M;
            if (c.heading !== null && c.heading !== undefined && !isNaN(c.heading) && c.speed > 0.5) {
                heading = c.heading;
            } else if (moved) {
                heading = bearing(lastStep, here);
            }
            if (!lastStep || moved) lastStep = here;
        }

        /* The visible part of the map, as the page sees it: under the trip
           card and above the bottom panel on a phone. */
        function visible() {
            var pad = cfg.viewPadding ? cfg.viewPadding() : null;
            return { w: holder.clientWidth, h: holder.clientHeight, top: pad ? pad[0] : 0, bottom: pad ? pad[1] : 0 };
        }

        function sizeTurned() {
            return; // the map no longer turns, so its box keeps its own size
            var v = visible();
            var d = Math.ceil(Math.sqrt(v.w * v.w + v.h * v.h)) + 2;
            box.style.position = 'absolute';
            box.style.width  = d + 'px';
            box.style.height = d + 'px';
            box.style.left = Math.round((v.w - d) / 2) + 'px';
            box.style.top  = Math.round((v.h - d) / 2) + 'px';
            map.invalidateSize({ pan: false });
        }

        function setTurn(deg) {
            return; // north stays up; the arrow shows the direction instead
            var delta = ((deg - turnShown) % 360 + 540) % 360 - 180;
            turnShown += delta;
            box.style.transform = 'rotate(' + (-turnShown) + 'deg)';
            box.style.setProperty('--giya-turn-back', turnShown + 'deg');
        }

        /* The devotee two-thirds of the way down the visible part, so more
           of the way ahead is on screen. */
        function follow(animate) {
            if (!myPosition) return;
            var v = visible();
            var ty = v.top + (v.h - v.top - v.bottom) * 0.68;
            var vy = ty - v.h / 2;
            var a = rad(turnShown);
            var u = L.point(-vy * Math.sin(a), vy * Math.cos(a));
            var z = Math.max(map.getZoom(), 16);
            var centre = map.project([myPosition.lat, myPosition.lng], z).subtract(u);
            map.setView(map.unproject(centre, z), z, { animate: animate !== false });
        }

        function turnOn() {
            if (turned) return;
            turned = true;
            map.closePopup();
            setTurn(arrowDeg());
            follow(false);
            if (cfg.onTurn) cfg.onTurn(true);
        }

        function turnOff() {
            if (!turned) return;
            turned = false;
            var mid = map.containerPointToLatLng(map.getSize().divideBy(2));
            var z = map.getZoom();
            box.style.transition = 'none';
            box.setAttribute('style', boxHome);
            box.classList.remove('is-turned');
            holder.classList.remove('is-map-turned');
            turnShown = 0;
            map.invalidateSize({ pan: false });
            map.setView(mid, z, { animate: false });
            if (cfg.onTurn) cfg.onTurn(false);
        }

        /* While turned, each new fix turns the map and keeps them in view. */
        function keepUp() {
            if (!turned) return;
            setTurn(arrowDeg());
            follow(true);
        }

        /* The first touch on a turned map turns it back and is used up. */
        ['pointerdown', 'mousedown', 'touchstart', 'wheel', 'dblclick'].forEach(function (type) {
            holder.addEventListener(type, function (e) {
                if (box.contains(e.target)) touchedMap = true;
                if (!turned || !box.contains(e.target)) return;
                // The map is not turned, so the touch works as normal; it only stops following.
                turned = false;
                if (cfg.onTurn) cfg.onTurn(false);
            }, { capture: true, passive: false });
        });
        holder.addEventListener('click', function (e) {
            if (swallowClick && box.contains(e.target)) { e.stopPropagation(); e.preventDefault(); swallowClick = false; }
        }, true);

        window.addEventListener('resize', function () { if (turned) { sizeTurned(); follow(false); } });
        if (window.ResizeObserver) {
            new ResizeObserver(function () { if (turned) requestAnimationFrame(function () { sizeTurned(); follow(false); }); }).observe(holder);
        }

        /* The location button: turn and follow, or turn back. Without a fix
           yet, it finds one first. */
        function toggleTurn(done) {
            if (turned) { turnOff(); if (done) done(); return; }
            if (myPosition) { turnOn(); if (done) done(); return; }
            locate(function () {
                if (myPosition) turnOn();
                if (done) done();
            }, true);
        }

        function locate(done, quiet) {
            if (!secureEnough()) {
                if (cfg.onStatus) cfg.onStatus(say(cfg, 'insecure'), 'error');
                if (done) done();
                return;
            }

            if (!navigator.geolocation) {
                if (cfg.onStatus) cfg.onStatus(say(cfg, 'noGeo'), 'error');
                if (done) done();
                return;
            }

            navigator.geolocation.getCurrentPosition(
                function (pos) {
                    var here = { lat: pos.coords.latitude, lng: pos.coords.longitude };

                    stepped(pos, here);
                    // The way from here to the next church, which is the only
                    // leg the devotee can act on right now.
                    positionChanged(here);
                    showMe(here, pos.coords.accuracy);
                    if (!quiet) map.setView([here.lat, here.lng], 15);

                    // Distance to the first stop still to be visited.
                    var next = stops.filter(function (st) { return !st.visited; })[0];
                    if (next && cfg.onLocated) {
                        cfg.onLocated(here, next, km(here, { lat: next.lat, lng: next.lng }));
                    }
                    if (done) done();
                },
                function (err) {
                    if (cfg.onStatus) {
                        cfg.onStatus(say(cfg, err.code === 1 ? 'denied' : 'noFix'), 'error');
                    }
                    if (done) done();
                },
                { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 }
            );
        }

        /*
           Arrival detection.

           A pilgrim standing outside a church should not have to tell the app
           they are there. watchPosition runs for the length of the pilgrimage,
           and when the devotee comes within ARRIVE_M of an unvisited stop the
           page is told so it can record the visit.

           75 m is chosen deliberately: phone GPS in a built-up area is good to
           roughly 20-40 m, and a church occupies a fair footprint, so a tighter
           radius would miss arrivals at the door. Wider would fire while
           walking past on the far side of the street.
        */
        var ARRIVE_M = 75;
        var watchId = null;
        var announced = {};

        /* Within ARRIVE_M for about a minute, not just for a moment: a stop
           passed on the road (in a jeepney, on the way to the one before it)
           is not a visit. Standing still sends no new positions, so a timer
           counts the minute as well. */
        var STAY_MS = 60 * 1000;
        var nearSince = {};
        var lastHere = null;
        var arriveTicker = null;

        function checkArrivals() {
            if (!lastHere) return;
            var now = Date.now();

            stops.forEach(function (st) {
                if (st.visited || announced[st.id]) return;

                var metres = km(lastHere, { lat: st.lat, lng: st.lng }) * 1000;

                if (metres > ARRIVE_M) { delete nearSince[st.id]; return; }
                if (!nearSince[st.id]) nearSince[st.id] = now;

                if (now - nearSince[st.id] >= STAY_MS) {
                    announced[st.id] = true;      // announce once per session
                    if (cfg.onArrive) cfg.onArrive(st, Math.round(metres));
                }
            });
        }

        function track() {
            /* Same gate as locate(). Without it the watch is started on an
               insecure origin, fires its error callback once with code 1 and
               then never again, so arrival detection is silently off for the
               whole pilgrimage with nothing on screen to say so. */
            if (!secureEnough()) {
                if (cfg.onStatus) cfg.onStatus(say(cfg, 'insecure'), 'error');
                return;
            }

            if (!navigator.geolocation || watchId !== null) return;

            arriveTicker = arriveTicker || setInterval(checkArrivals, 10000);
            tracking = true;
            startWatch();

            /* iPhone Safari stops a watch when the screen locks or another
               app opens, and does not start it again: the arrow froze where
               the phone was put away. Coming back starts a fresh watch. */
            if (!wakeHooked) {
                wakeHooked = true;
                document.addEventListener('visibilitychange', function () {
                    if (tracking && document.visibilityState === 'visible') restartWatch();
                });
                window.addEventListener('pageshow', function (e) { if (tracking && e.persisted) restartWatch(); });
                window.addEventListener('focus', function () { if (tracking && Date.now() - lastFixAt > STALE_MS) restartWatch(); });
            }

            /* And if no position has come in for a while with the page on
               screen, the watch has gone quiet (iPhone after a GPS timeout),
               so it is started again. */
            watchdog = watchdog || setInterval(function () {
                if (tracking && document.visibilityState === 'visible' && Date.now() - lastFixAt > STALE_MS) restartWatch();
            }, 15000);
        }

        var tracking = false, wakeHooked = false, watchdog = null, retryTimer = null;
        var lastFixAt = Date.now(), STALE_MS = 30000;
        var firstFix = true, touchedMap = false, toldRough = false;

        function startWatch() {
            if (watchId !== null) return;
            lastFixAt = Date.now();

            watchId = navigator.geolocation.watchPosition(
                function (pos) {
                    lastFixAt = Date.now();
                    var here = { lat: pos.coords.latitude, lng: pos.coords.longitude };
                    stepped(pos, here);
                    positionChanged(here);
                    showMe(here, pos.coords.accuracy);

                    /* Follow the pilgrim from the first fix, as a maps app
                       does, unless they have already moved the map
                       themselves. The location button turns it back on. */
                    if (firstFix) {
                        firstFix = false;
                        if (!touchedMap) turnOn();
                    }
                    keepUp();

                    /* A ring kilometres wide means the phone only gives a
                       rough location (iPhone with Precise Location off),
                       so the arrow cannot move street by street. */
                    if (!toldRough && pos.coords.accuracy > 1000 && cfg.onStatus) {
                        toldRough = true;
                        cfg.onStatus(say(cfg, 'rough'), 'error');
                    }

                    var next = stops.filter(function (st) { return !st.visited; })[0];
                    if (next && cfg.onLocated && !(pos.coords.accuracy > 1000)) {
                        cfg.onLocated(here, next, km(here, { lat: next.lat, lng: next.lng }));
                    }

                    lastHere = here;
                    checkArrivals();
                },
                function (err) {
                    if (err.code === 1) {
                        /* Refused: asking again would only fail again. */
                        tracking = false;
                        if (cfg.onStatus) cfg.onStatus(say(cfg, 'noTicking'), 'error');
                        return;
                    }
                    /* No fix or a timeout. iPhone stops the watch after one,
                       so it is started again in a moment instead of being
                       left silent for the rest of the pilgrimage. */
                    if (cfg.onStatus && Date.now() - lastFixAt > STALE_MS) cfg.onStatus(say(cfg, 'noFollow'), 'error');
                    clearTimeout(retryTimer);
                    retryTimer = setTimeout(restartWatch, 4000);
                },
                { enableHighAccuracy: true, timeout: 20000, maximumAge: 3000 }
            );
        }

        function restartWatch() {
            clearTimeout(retryTimer);
            if (watchId !== null) navigator.geolocation.clearWatch(watchId);
            watchId = null;
            if (tracking) startWatch();
        }

        function untrack() {
            tracking = false;
            clearTimeout(retryTimer);
            clearInterval(watchdog);
            watchdog = null;
            if (watchId !== null) navigator.geolocation.clearWatch(watchId);
            watchId = null;
            clearInterval(arriveTicker);
            arriveTicker = null;
        }

        return {
            map: map,
            locate: locate,
            toggleTurn: toggleTurn,
            isTurned: function () { return turned; },
            track: track,
            untrack: untrack,
            refreshPopup: refreshPopup,
            frameAll: function () { turnOff(); route(true); },
            replaceStops: function (updated) {
                stops = updated.filter(function (s) { return s.lat != null && s.lng != null; });
                Object.keys(pins).forEach(function (id) {
                    if (!stops.some(function (s) { return String(s.id) === id; })) {
                        map.removeLayer(pins[id]); delete pins[id];
                    }
                });
                liveFrom = null;
                liveGeometry = null;
            },
            refresh: function (visitedIds, currentId) {
                stops.forEach(function (s) {
                    s.visited = visitedIds.indexOf(s.id) !== -1;
                    refreshPopup(s.id);
                });
                draw(currentId);

                /* An arrival changes which leg is live, so the route is
                   redrawn now rather than at the next 150 m: the devotee is
                   standing still at a church door, and the whole point of the
                   moment is being shown where to go next. */
                liveFrom = null;
                liveGeometry = null;   // the next church has its own roads
                route(false);
            },

            /** For a page that wants the leg colours in a legend. */
            legColours: function () {
                return { done: LEG.done.color, live: LEG.live.color, upcoming: LEG.upcoming.color };
            },
            focus: function (id) {
                var m = pins[id];
                if (m) { turnOff(); map.setView(m.getLatLng(), 16); m.openPopup(); }
            }
        };
    }

    /* Popup buttons call through this; the page assigns the live instance. */
    var current = null;

    /*
       An optional gate the host page installs with requireAccess().
       It is asked before an action that needs an account and returns false to
       stop it, having explained itself to the devotee. The engine knows
       nothing about sessions or sign-in; it only knows to ask.
    */
    var access = null;

    function allowed(action, id) {
        return !access || access(action, id) !== false;
    }

    return {
        browse: function (cfg) { current = browse(cfg); return current; },
        picker: picker,
        pilgrimage: pilgrimage,
        requireAccess: function (fn) { access = fn; },
        addStop: function (id) {
            if (!allowed('add', id)) return;
            if (current) current.addStop(id);
        },
        directionsTo: function (id) {
            if (!allowed('directions', id)) return;
            if (current) current.directionsTo(id);
        },
        churchIcon: churchIcon,
        km: km
    };
})();
