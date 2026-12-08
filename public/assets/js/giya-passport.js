/* Passport badge and event task screens: photo preview, and the phone's
   position sent with the form when the pilgrim is not checked in yet. */
(function () {
    const form = document.getElementById('pbForm');
    const input = document.getElementById('vqPhoto');
    const submit = document.getElementById('pbSubmit');
    if (!form) return;

    if (input) {
        input.addEventListener('change', function () {
            const f = input.files && input.files[0];
            const img = document.getElementById('vqPreview');
            if (!f) return;
            img.src = URL.createObjectURL(f);
            img.hidden = false;
            document.getElementById('vqPickText').hidden = true;
            submit.disabled = false;
        });
    }

    /* At the church? Send the phone's position with the badge. A pilgrim
       already checked in here today does not need it. */
    let located = form.dataset.located === '1';
    form.addEventListener('submit', function (e) {
        if (located || !navigator.geolocation) return;
        e.preventDefault();
        submit.disabled = true;
        navigator.geolocation.getCurrentPosition(function (pos) {
            document.getElementById('pbLat').value = pos.coords.latitude;
            document.getElementById('pbLng').value = pos.coords.longitude;
            located = true;
            // requestSubmit: a data-upload form then goes through giya-upload.js.
            if (form.requestSubmit) form.requestSubmit(); else form.submit();
        }, function () {
            document.getElementById('pbGeoError').hidden = false;
            submit.disabled = false;
        }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
    });
})();
