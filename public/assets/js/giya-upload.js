/*
 * Photos and quests on slow church signal.
 *
 * A form marked data-upload (visit quests, event tasks, Mass check-in):
 *
 *   1. Its photo is shrunk on the phone first (longest side MAX_SIDE, JPEG):
 *      a 5 MB camera photo becomes about 300 KB, looks the same on screen,
 *      and sends ten times faster.
 *   2. It is sent in the background with the button showing how far along it
 *      is, so the screen never looks stuck.
 *   3. If the signal fails, or takes longer than WAIT_MS, it is kept on the
 *      phone (IndexedDB): the photo, the position taken at the tap, and when.
 *      The pilgrim can go on to the next church.
 *   4. On every GIYA page, what is kept is sent by itself when the phone is
 *      back online (and every RETRY_MS), with a small "waiting to send" chip.
 *      Refused on arrival (not at the church, say): it says why and drops it.
 *
 * The server answers these forms in JSON (App\Http\Middleware\FormAsJson).
 * The position and time sent are those of the tap, so a photo sent later on
 * the road still counts for the church where it was taken.
 */
(function (window, document) {
    'use strict';

    var DB = 'giya-outbox', STORE = 'items';
    var MAX_SIDE = 1600, QUALITY = 0.82, SHRINK_OVER = 400 * 1024;
    var WAIT_MS = 40000, LATER_MS = 120000, RETRY_MS = 30000;
    var T = window.GiyaUploadText || {};
    var me = (document.querySelector('meta[name="giya-user"]') || {}).content || '';

    function t(key, vars) {
        var s = T[key] || key;
        Object.keys(vars || {}).forEach(function (k) { s = s.split(':' + k).join(vars[k]); });
        return s;
    }
    function kb(bytes) { return bytes > 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB'; }
    function toast(msg) { if (msg && window.GiyaToast) window.GiyaToast.show(msg); }

    /* ---------------------------------------------------------- shrink */

    function shrink(file) {
        return new Promise(function (resolve) {
            if (!file || !/^image\/(jpeg|png|webp)$/i.test(file.type) || file.size < SHRINK_OVER) return resolve(file);
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () {
                var k = Math.min(1, MAX_SIDE / Math.max(img.naturalWidth, img.naturalHeight));
                var c = document.createElement('canvas');
                c.width = Math.round(img.naturalWidth * k);
                c.height = Math.round(img.naturalHeight * k);
                var g = c.getContext('2d');
                g.fillStyle = '#fff';   // a see-through PNG: white, not black
                g.fillRect(0, 0, c.width, c.height);
                g.drawImage(img, 0, 0, c.width, c.height);
                URL.revokeObjectURL(url);
                c.toBlob(function (b) { resolve(b && b.size < file.size ? b : file); }, 'image/jpeg', QUALITY);
            };
            img.onerror = function () { URL.revokeObjectURL(url); resolve(file); };
            img.src = url;
        });
    }

    /* --------------------------------------------------- kept on the phone */

    function open() {
        return new Promise(function (resolve, reject) {
            if (!window.indexedDB) return reject(new Error('no storage'));
            var r = indexedDB.open(DB, 1);
            r.onupgradeneeded = function () { r.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true }); };
            r.onsuccess = function () { resolve(r.result); };
            r.onerror = function () { reject(r.error); };
        });
    }
    function run(mode, fn) {
        return open().then(function (db) {
            return new Promise(function (resolve, reject) {
                var x = db.transaction(STORE, mode);
                var req = fn(x.objectStore(STORE));
                x.oncomplete = function () { resolve(req && 'result' in req ? req.result : undefined); };
                x.onerror = x.onabort = function () { reject(x.error); };
            });
        });
    }
    var keep = function (item) { return run('readwrite', function (s) { return s.add(item); }); };
    var kept = function () { return run('readonly', function (s) { return s.getAll(); }).catch(function () { return []; }); };
    var drop = function (id) { return run('readwrite', function (s) { return s.delete(id); }); };

    /* ------------------------------------------------------------- send */

    function token() { var m = document.querySelector('meta[name="csrf-token"]'); return m ? m.content : ''; }

    function refreshToken() {
        return new Promise(function (resolve) {
            var x = new XMLHttpRequest();
            x.open('GET', '/session/refresh?back=' + encodeURIComponent(location.href));
            x.setRequestHeader('Accept', 'application/json');
            x.onload = function () {
                try {
                    var s = JSON.parse(x.responseText);
                    if (s.signed_in && s.token) {
                        var m = document.querySelector('meta[name="csrf-token"]');
                        if (m) m.content = s.token;
                    }
                    resolve(s);
                } catch (e) { resolve({}); }
            };
            x.onerror = function () { resolve({}); };
            x.send();
        });
    }

    /* One try. Resolves {status, data}; status 0 for no signal or too slow. */
    function post(item, later, onProgress) {
        return new Promise(function (resolve) {
            var fd = new FormData();
            item.fields.forEach(function (f) { if (f[0] !== '_token') fd.append(f[0], f[1]); });
            (item.files || []).forEach(function (f) { fd.append(f[0], f[1], f[2]); });
            fd.append('_token', token());

            var x = new XMLHttpRequest();
            x.open('POST', item.url);
            x.timeout = later ? LATER_MS : WAIT_MS;
            x.setRequestHeader('Accept', 'application/json');
            x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            if (later) x.setRequestHeader('X-Giya-Later', '1');
            if (onProgress && x.upload) {
                x.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(e.loaded / e.total); };
            }
            x.onload = function () {
                var data = {};
                try { data = JSON.parse(x.responseText || '{}'); } catch (e) { /* not JSON */ }
                resolve({ status: x.status, data: data });
            };
            x.onerror = x.ontimeout = x.onabort = function () { resolve({ status: 0, data: {} }); };
            x.send(fd);
        });
    }

    /* A try, and once more with a fresh token if the page's had expired. */
    function deliver(item, later, onProgress) {
        return post(item, later, onProgress).then(function (r) {
            if (r.status !== 419) return r;
            return refreshToken().then(function (s) {
                if (!s.signed_in) return { status: 401, data: {} };
                return post(item, later, onProgress);
            });
        });
    }

    /* Kept, to send later: no signal, too slow, the server busy. */
    function shouldKeep(status) { return status === 0 || status === 408 || status === 429 || status >= 500; }

    /* ------------------------------------------------------- the form */

    function readForm(form) {
        var fields = [], files = [], pending = [];
        new FormData(form).forEach(function (value, name) {
            if (value instanceof File) {
                if (!value.size) return;
                pending.push(shrink(value).then(function (b) { files.push([name, b, 'photo.jpg']); }));
            } else {
                fields.push([name, String(value)]);
            }
        });
        // When it was done, for a send that arrives later.
        fields.push(['taken_at', new Date().toISOString()]);

        return Promise.all(pending).then(function () {
            return {
                url: form.action, fields: fields, files: files, user: me,
                label: form.dataset.uploadLabel || '', back: form.dataset.uploadBack || '',
                created: Date.now(),
            };
        });
    }

    function busy(form, on, text) {
        var btn = form.querySelector('[type="submit"]');
        if (!btn) return;
        if (on) {
            if (!btn.dataset.label) btn.dataset.label = btn.innerHTML;
            btn.disabled = true;
            btn.classList.add('is-sending');
            btn.textContent = text;
        } else {
            btn.disabled = false;
            btn.classList.remove('is-sending');
            if (btn.dataset.label) btn.innerHTML = btn.dataset.label;
        }
    }

    function say(form, text, kind) {
        var box = form.querySelector('[data-upload-note]');
        if (!box) {
            box = document.createElement('p');
            box.setAttribute('data-upload-note', '');
            box.setAttribute('role', 'status');
            form.appendChild(box);
        }
        box.className = 'up-note is-' + kind;
        box.textContent = text;
        box.hidden = !text;
    }

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.matches || !form.matches('form[data-upload]') || e.defaultPrevented) return;
        // Waiting for the phone's position first (giya-place.js, giya-passport.js).
        if (form.matches('[data-place="1"]') && form.querySelector('[data-lat]') && !form.querySelector('[data-lat]').value) return;
        if (!window.FormData || !window.XMLHttpRequest) return;   // a very old browser: the ordinary form

        e.preventDefault();
        say(form, '', 'info');
        busy(form, true, t('preparing'));

        readForm(form).then(function (item) {
            var size = (item.files || []).reduce(function (n, f) { return n + (f[1].size || 0); }, 0);
            var sending = size ? t('sending_size', { size: kb(size) }) : t('sending');
            busy(form, true, sending);

            return deliver(item, false, function (p) {
                busy(form, true, sending + ' ' + Math.round(p * 100) + '%');
            }).then(function (r) {
                if (r.status >= 200 && r.status < 300) {
                    location.href = r.data.redirect || item.back || location.href;
                    return;
                }
                if (r.status === 422) {
                    busy(form, false);
                    say(form, r.data.message || t('refused'), 'error');
                    return;
                }
                if (r.status === 401) {
                    busy(form, false);
                    say(form, t('signed_out'), 'error');
                    return;
                }
                // No signal, too slow, or the server busy: keep it on the phone.
                return keep(item).then(function () {
                    busy(form, false);
                    var btn = form.querySelector('[type="submit"]');
                    if (btn) btn.disabled = true;
                    say(form, t('kept'), 'kept');
                    if (item.back) {
                        var a = document.createElement('a');
                        a.href = item.back;
                        a.className = 'btn btn-outline up-continue';
                        a.textContent = t('continue');
                        form.appendChild(a);
                    }
                    chip();
                }, function () {
                    busy(form, false);
                    say(form, t('not_kept'), 'error');
                });
            });
        });
    });

    /* ------------------------------------- the waiting list, on every page */

    var sendingNow = false, chipEl = null;

    function chip() {
        kept().then(function (items) {
            var mine = items.filter(function (i) { return !i.user || i.user === me; });
            if (!mine.length) { if (chipEl) chipEl.hidden = true; return; }
            if (!chipEl) {
                chipEl = document.createElement('div');
                chipEl.className = 'up-chip';
                chipEl.setAttribute('role', 'status');
                chipEl.innerHTML = '<i class="bi bi-arrow-repeat" aria-hidden="true"></i><span></span><button type="button"></button>';
                chipEl.querySelector('button').addEventListener('click', function () { flush(true); });
                document.body.appendChild(chipEl);
            }
            chipEl.hidden = false;
            chipEl.querySelector('span').textContent = sendingNow ? t('chip_sending') : t(mine.length === 1 ? 'chip_one' : 'chip_many', { n: mine.length });
            var b = chipEl.querySelector('button');
            b.textContent = t('send_now');
            b.hidden = sendingNow;
        });
    }

    function flush(asked) {
        if (sendingNow || !me) return;
        if (navigator.onLine === false && !asked) { chip(); return; }
        sendingNow = true;
        chip();
        kept().then(function (items) {
            var mine = items.filter(function (i) { return !i.user || i.user === me; });
            var chain = Promise.resolve(false);
            mine.forEach(function (item) {
                chain = chain.then(function (stop) {
                    if (stop) return true;
                    return deliver(item, true).then(function (r) {
                        if (r.status >= 200 && r.status < 300) {
                            toast(item.label ? t('sent_label', { label: item.label }) : t('sent'));
                            // Still on the page where it was kept: say it went.
                            document.querySelectorAll('.up-note.is-kept').forEach(function (n) {
                                n.className = 'up-note is-done';
                                n.textContent = t('sent_here');
                            });
                            return drop(item.id).then(function () { return false; });
                        }
                        if (r.status === 422 || r.status === 403 || r.status === 404) {
                            toast(t('dropped', { label: item.label || t('photo'), why: r.data.message || t('refused') }));
                            return drop(item.id).then(function () { return false; });
                        }
                        if (r.status === 401) { toast(t('signed_out')); return true; }
                        return true;   // still no signal: try again later
                    });
                });
            });
            return chain;
        }).then(function () { sendingNow = false; chip(); }, function () { sendingNow = false; chip(); });
    }

    window.addEventListener('online', function () { flush(); });
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') flush(); });
    setInterval(flush, RETRY_MS);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { flush(); }); else flush();

    window.GiyaUpload = { flush: flush, kept: kept, shrink: shrink };
})(window, document);
