/*
 * Tab rows that do not fit (admin, and a church's tabs on a phone) scroll sideways on one line: swipe on a
 * phone, drag with the mouse, or use the wheel. The fades at the edges show
 * there are more tabs, and the selected tab is kept in view.
 */
(function (window, document) {
    'use strict';

    var SELECTOR = '.dm-side-tabs, .sm-tabs, .adm-tabs, .church-tabs';
    var ACTIVE = '.is-on, .active, [aria-selected="true"], [aria-current="page"]';

    function setup(row) {
        if (row.dataset.tabScroll) return;
        row.dataset.tabScroll = '1';

        function update() {
            var max = row.scrollWidth - row.clientWidth;
            var can = max > 2;
            row.classList.toggle('is-tab-scroll', can);
            row.classList.toggle('more-l', can && row.scrollLeft > 2);
            row.classList.toggle('more-r', can && row.scrollLeft < max - 2);
        }

        function show(tab, smooth) {
            if (!tab || row.scrollWidth <= row.clientWidth) return;
            var r = row.getBoundingClientRect(), t = tab.getBoundingClientRect();
            var left = t.left - r.left + row.scrollLeft - (row.clientWidth - t.width) / 2;
            row.scrollTo({ left: Math.max(0, left), behavior: smooth ? 'smooth' : 'auto' });
        }

        // Mouse drag. Touch and pens already scroll natively.
        var down = null, moved = false;
        row.addEventListener('pointerdown', function (e) {
            if (e.pointerType !== 'mouse' || e.button !== 0 || !row.classList.contains('is-tab-scroll')) return;
            down = { x: e.clientX, left: row.scrollLeft, id: e.pointerId };
            moved = false;
        });
        row.addEventListener('pointermove', function (e) {
            if (!down || e.pointerId !== down.id) return;
            var dx = e.clientX - down.x;
            if (!moved && Math.abs(dx) < 6) return;
            if (!moved) {
                moved = true;
                row.classList.add('is-dragging');
                try { row.setPointerCapture(e.pointerId); } catch (err) { /* already released */ }
            }
            row.scrollLeft = down.left - dx;
        });
        function end() {
            if (!down) return;
            down = null;
            row.classList.remove('is-dragging');
        }
        row.addEventListener('pointerup', end);
        row.addEventListener('pointercancel', end);
        row.addEventListener('lostpointercapture', end);
        // A drag is not a click on the tab under the mouse.
        row.addEventListener('click', function (e) {
            if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; return; }
            var tab = e.target.closest('a, button');
            if (tab && row.contains(tab)) show(tab, true);
        }, true);

        // A mouse wheel scrolls the row while the pointer is on it.
        row.addEventListener('wheel', function (e) {
            if (!row.classList.contains('is-tab-scroll') || Math.abs(e.deltaX) > Math.abs(e.deltaY)) return;
            var max = row.scrollWidth - row.clientWidth;
            var next = Math.min(max, Math.max(0, row.scrollLeft + e.deltaY));
            if (next === row.scrollLeft) return;
            e.preventDefault();
            row.scrollLeft = next;
        }, { passive: false });

        // Keyboard: the focused tab comes into view.
        row.addEventListener('focusin', function (e) { show(e.target.closest('a, button'), true); });

        row.addEventListener('scroll', update, { passive: true });
        if ('ResizeObserver' in window) new ResizeObserver(function () { update(); }).observe(row);
        window.addEventListener('resize', update);

        // Tabs switched by code (the church panel) stay in view too.
        // Only the tabs' own changes count: the row's fade classes change on scroll.
        new MutationObserver(function (list) {
            for (var i = 0; i < list.length; i++) {
                var el = list[i].target;
                if (el !== row && el.matches && el.matches(ACTIVE)) { show(el, true); return; }
            }
        }).observe(row, { subtree: true, attributes: true, attributeFilter: ['class', 'aria-selected'] });

        update();
        show(row.querySelector(ACTIVE), false);
    }

    function init() { document.querySelectorAll(SELECTOR).forEach(setup); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})(window, document);
