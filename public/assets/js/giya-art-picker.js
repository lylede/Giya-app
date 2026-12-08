/*
 * Icon picker for quests and event tasks (admin). Each .art-field holds a
 * hidden input and a button showing the drawn icon. Empty is the default:
 * a camera when the quest needs a photo, otherwise the field's
 * data-otherwise (a pennant for quests, a star for event tasks).
 * GiyaArt.refresh(root) after setting values from code.
 */
(function () {
    'use strict';
    const tpl = document.getElementById('artChoices');
    if (!tpl) return;

    function svgOf(key) {
        const b = tpl.content.querySelector('[data-art="' + key + '"] svg');
        return b ? b.cloneNode(true) : document.createElement('span');
    }
    function labelOf(key) {
        const b = tpl.content.querySelector('[data-art="' + key + '"]');
        return b ? b.getAttribute('title') : key;
    }
    // The photo box that goes with this picker: in the same task row, or the same form.
    function photoBox(field) {
        const scope = field.closest('.pe-task') || field.closest('form');
        return scope && scope.querySelector('[name$="needs_photo"], [data-f="needs_photo"]');
    }
    function fallback(field) {
        const box = photoBox(field);
        return box && box.checked ? 'photo' : (field.dataset.otherwise || 'flag');
    }
    function show(field) {
        const input = field.querySelector('input[type=hidden]');
        const key = input.value || fallback(field);
        const face = field.querySelector('.art-pick-face');
        face.replaceChildren(svgOf(key));
        const said = input.value ? labelOf(key) : 'Default (' + labelOf(key).toLowerCase() + ')';
        field.querySelector('.art-pick-text small').textContent = said;
        field.querySelector('.art-pick').setAttribute('aria-label', 'Icon: ' + said);
    }
    function refresh(root) {
        (root || document).querySelectorAll('.art-field').forEach(show);
    }

    function close(field) {
        const pop = field.querySelector('.art-pop');
        if (pop) pop.remove();
        field.querySelector('.art-pick').setAttribute('aria-expanded', 'false');
    }
    function closeAll(except) {
        document.querySelectorAll('.art-field').forEach(function (f) { if (f !== except) close(f); });
    }
    function open(field) {
        closeAll(field);
        const pop = tpl.content.firstElementChild.cloneNode(true);
        const input = field.querySelector('input[type=hidden]');
        pop.querySelector('[data-art-default]').replaceChildren(svgOf(fallback(field)));
        pop.querySelectorAll('.art-choice').forEach(function (b) {
            const on = b.dataset.art === (input.value || '');
            b.classList.toggle('is-on', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        field.appendChild(pop);
        field.querySelector('.art-pick').setAttribute('aria-expanded', 'true');
        (pop.querySelector('.is-on') || pop.querySelector('.art-choice')).focus({ preventScroll: true });
        // Inside a modal the list can open past its edge: bring it into view.
        pop.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }

    document.addEventListener('click', function (e) {
        const choice = e.target.closest('.art-choice');
        if (choice) {
            const field = choice.closest('.art-field');
            field.querySelector('input[type=hidden]').value = choice.dataset.art;
            show(field);
            close(field);
            field.querySelector('.art-pick').focus();
            return;
        }
        const pick = e.target.closest('.art-pick');
        if (pick) {
            const field = pick.closest('.art-field');
            if (field.querySelector('.art-pop')) close(field); else open(field);
            return;
        }
        if (!e.target.closest('.art-pop')) closeAll();
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        const field = e.target.closest && e.target.closest('.art-field');
        if (field && field.querySelector('.art-pop')) {
            e.stopPropagation();
            close(field);
            field.querySelector('.art-pick').focus();
        }
    }, true);
    // The default follows the photo box.
    document.addEventListener('change', function (e) {
        if (!e.target.matches('[name$="needs_photo"], [data-f="needs_photo"]')) return;
        const scope = e.target.closest('.pe-task') || e.target.closest('form');
        if (scope) refresh(scope);
    });

    window.GiyaArt = { refresh: refresh };
    refresh();
})();
