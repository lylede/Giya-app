/*
 * "Be at the church": a form marked data-place="1" sends the phone's
 * position with it, and the server checks it is near the church
 * (App\Support\Presence). Off (an admin's switch, for a demo), the form
 * is sent as it is.
 */
(function (document, navigator) {
    'use strict';

    var errorBox = document.querySelector('[data-place-error]');

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form.matches || !form.matches('form[data-place="1"]')) return;
        var lat = form.querySelector('[data-lat]');
        var lng = form.querySelector('[data-lng]');
        if (!lat || !lng || lat.value || !navigator.geolocation) return;

        e.preventDefault();
        var btn = form.querySelector('[type="submit"]');
        if (btn) { btn.disabled = true; btn.classList.add('is-busy'); }
        if (errorBox) errorBox.hidden = true;

        navigator.geolocation.getCurrentPosition(function (pos) {
            lat.value = pos.coords.latitude;
            lng.value = pos.coords.longitude;
            var acc = form.querySelector('[data-acc]');
            if (acc) acc.value = Math.round(pos.coords.accuracy || 0);
            // requestSubmit: a data-upload form then goes through giya-upload.js.
            if (form.requestSubmit) form.requestSubmit(); else form.submit();
        }, function () {
            // No position: say so, and let them try again.
            if (errorBox) { errorBox.hidden = false; errorBox.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
            if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
        }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
    }, true);
})(document, navigator);
